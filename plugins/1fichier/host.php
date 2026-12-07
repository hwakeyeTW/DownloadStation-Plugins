<?php
/** 1fichier Guest 0.1.0; PHP 5.6. Native transfer, bounded resolver and retry state. */
class SynoFileHosting1Fichier
{
    const MAX_BODY = 524288;
    const PRODUCT_UA = 'DownloadStation-Plugins/0.1.0 (Synology Download Station; 1fichier)';
    const BUDGET = 86400;
    const CHUNK = 1800;
    const MAX_RETRIES = 6;
    const MAX_RECORDS = 128;
    const TOMBSTONE = 900;
    const SPACING = 60;
    private $url;
    private $hostInfo;
    private $curl = null;
    private $caFile = null;
    private $tlsMode = 'DEFAULT';
    private $fallbackAttempted = false;
    private $affiliateCookie = null;
    private $continuationPost = null;
    private $stateDir = null;
    private $state = null;
    private $recordKey = null;
    public function __construct($Url, $Username, $Password, $HostInfo) {
        $this->url=$Url; $this->hostInfo=$HostInfo;
    }

    private function key($k,$fallback) { return defined($k)?constant($k):$fallback; }

    public function Verify($ClearCookie=true) { return $this->key('USER_IS_FREE',5); }

    private function handoff($url,$name) {
        $r=array($this->key('DOWNLOAD_URL','downloadurl')=>$url,
            $this->key('DOWNLOAD_FILENAME','filename')=>$name,
            $this->key('DOWNLOAD_ISPARALLELDOWNLOAD','isparalleldownload')=>0);
        if (defined('INFO_NAME') && is_array($this->hostInfo) && isset($this->hostInfo[constant('INFO_NAME')]))
            $r[constant('INFO_NAME')]=$this->hostInfo[constant('INFO_NAME')];
        return $r;
    }

    private function share($url) {
        if (!is_string($url) || !preg_match('~\Ahttps://1fichier\.com/\?([a-zA-Z0-9]{6,64})(?:&af=([0-9]{1,20}))?\z~D',$url,$m)) return false;
        return array('id'=>$m[1],'af'=>isset($m[2])&&$m[2]!==''?$m[2]:null,'url'=>$url);
    }

    private function direct($url) {
        // Historical service host pattern, deliberately narrow. Unknown layouts stop.
        if (!is_string($url) || strlen($url)>2048 || !preg_match('~\Ahttps://[a-z0-9]{1,32}-[a-z0-9]{1,32}\.1fichier\.com/[a-zA-Z0-9]{1,256}\z~D',$url)) return false;
        return $url;
    }

    private function filename($name) {
        if (!is_string($name) || !preg_match('//u',$name) || strlen($name)>240 || $name==='' || $name==='.' || $name==='..' ||
            preg_match('~[\x00-\x1f\x7f/\\\\:\x{202a}-\x{202e}\x{2066}-\x{2069}]~u',$name) || preg_match('/[. ]\z/',$name)) return false;
        return $name;
    }

    private function decode($s) { return html_entity_decode($s,ENT_QUOTES|ENT_HTML5,'UTF-8'); }

    private function visible($s) { return trim(preg_replace('/\s+/u',' ',str_replace("\xc2\xa0",' ',$this->decode(strip_tags($s))))); }

    private function markup($s) { return preg_replace('~<!--.*?-->|<(script|style)\b[^>]*>.*?</\1\s*>~is','',$s); }

    private function attrs($s) {
        // A small strict parser for the observed form controls, not a browser.
        $a=array(); $s=trim($s); if (substr($s,-1)==='/') $s=rtrim(substr($s,0,-1));
        while ($s!=='') {
            if (!preg_match('~\A([a-zA-Z_:][a-zA-Z0-9_:.-]*)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'=<>`]+)))?(?=\s|\z)~',$s,$m)) return false;
            $k=strtolower($m[1]); if (array_key_exists($k,$a)) return false;
            $v=isset($m[4])?$m[4]:(isset($m[3])&&$m[3]!==''?$m[3]:(isset($m[2])?$m[2]:''));
            $a[$k]=$this->decode($v); $s=ltrim(substr($s,strlen($m[0])));
        }
        return $a;
    }

    private function actionKind($action,$url) {
        $share=$this->share($url);
        if ($share && $action==='https://1fichier.com/?'.$share['id']) return 'SAME';
        return 'OTHER';
    }

    private function affiliateInit($html,$share) {
        if (!$share || $share['af']===null) return false;
        if (!preg_match('~<head\b[^>]*>(.*?)</head\s*>~is',$html,$head)) return false;
        $head=preg_replace('~<!--.*?-->~s','',$head[1]);
        $n=preg_match_all('~<script\b([^>]*)>(.*?)</script\s*>~is',$head,$scripts,PREG_SET_ORDER);
        if (!$n) return false;
        $candidates=array();
        foreach ($scripts as $script) {
            if (strpos($script[2],'AF=')!==false && strpos($script[2],'document.cookie')!==false && strpos($script[2],'window.location.reload')!==false) $candidates[]=$script;
        }
        if (!count($candidates)) return false;
        // Initialization must be a welcome-only page, not a file, form or challenge page.
        $clean=$this->markup($html);
        if (count($candidates)!==1 || !is_string($clean) || preg_match('~<(?:form|input|iframe|frame|object|embed|meta\b[^>]*http-equiv\s*=\s*["\']?refresh)\b~i',$clean) ||
            !preg_match('~<div\s+class="bloc3"\s*>\s*Welcome\s*!\s*</div\s*>~i',$clean) ||
            preg_match('~(?:tier-name|tier-feat|g-recaptcha|h-captcha|cf-turnstile|cdn-cgi/challenge|access denied|forbidden|unusual usage|downloading blocked|vpn detected)~i',$html)) return 'AF_INIT_OTHER';
        $a=$this->attrs($candidates[0][1]);
        if ($a===false || isset($a['src']) || (isset($a['type'])&&strtolower($a['type'])!=='text/javascript')) return 'AF_INIT_OTHER';
        // The first branch is the site's frame/small-window handling, which we
        // never execute. The normal else branch must set exactly the requested
        // decimal affiliate ID, root path, and reload the same document.
        $pattern=<<<'AF_PATTERN'
~\A\s*if\s*\(\s*window\.top\s*!=\s*window\.self\s*\|\|\s*window\.innerWidth\s*<\s*300\s*\|\|\s*window\.innerHeight\s*<\s*300\s*\)\s*\{\s*document\.cookie\s*=\s*"AF=1;\s*expires=[^";\r\n]{1,80};\s*path=/"\s*;\s*window\.open\(\s*"https://1fichier\.com"\s*,[^;\r\n]{1,300}\)\s*;\s*if\s*\(\s*confirm\("[^"\r\n]{1,1000}"\)\s*==\s*true\s*\)\s*\{\s*top\.window\.location\.href\s*=\s*'https://1fichier\.com'\s*;\s*\}\s*\}\s*else\s*\{\s*document\.cookie\s*=\s*"AF=([0-9]{1,20});\s*expires=[^";\r\n]{1,80};\s*path=/"\s*;\s*window\.location\.reload\(\)\s*;\s*\}\s*\z~sD
AF_PATTERN;
        if (!preg_match($pattern,$candidates[0][2],$m) || $m[1]!==$share['af']) return 'AF_INIT_OTHER';
        return 'AF_INIT_MATCH';
    }

    private function countdown($html,$url) {
        $n=preg_match_all('~<script\b[^>]*>(.*?)</script\s*>~is',$html,$scripts,PREG_SET_ORDER);
        if (!$n) return false;
        $seen=false; $timer=false;
        foreach ($scripts as $script) {
            $js=$script[1];
            if (!preg_match('~\bvar\s+ct\s*=~',$js) || strpos($js,'#dlw')===false) continue;
            if ($seen) return array('code'=>'COUNTDOWN_LAYOUT_OTHER','meta'=>false);
            $seen=true;
            if (preg_match('~\bvar\s+ct\s*=\s*([0-9]{1,6})\s*;~',$js,$m) && (int)$m[1]>0 && (int)$m[1]<=86400 &&
                strpos($js,'#f1')!==false && strpos($js,'setTimeout')!==false && strpos($js,'removeAttr')!==false &&
                strpos($js,'disabled')!==false && strpos($js,'.submit(')!==false) $timer=(int)$m[1];
        }
        if (!$seen) return false;
        $other=array('code'=>'COUNTDOWN_LAYOUT_OTHER','meta'=>false);
        if ($timer===false) return $other;
        $clean=$this->markup($html);
        if (!is_string($clean) || preg_match_all('~<form\b([^>]*)>(.*?)</form\s*>~is',$clean,$forms,PREG_SET_ORDER)!==1) return $other;
        $a=$this->attrs($forms[0][1]); $inner=$forms[0][2];
        if ($a===false || !isset($a['id'],$a['method'],$a['action']) || $a['id']!=='f1' || strtolower($a['method'])!=='post' ||
            !in_array($this->actionKind($a['action'],$url),array('SAME'),true)) return $other;
        if (preg_match_all('~<button\b([^>]*)>(.*?)</button\s*>~is',$inner,$buttons,PREG_SET_ORDER)!==1) return $other;
        $button=$this->attrs($buttons[0][1]);
        if ($button===false || !isset($button['id'],$button['disabled']) || $button['id']!=='dlw' || strtolower($this->visible($buttons[0][2]))!=='free download') return $other;
        // Scope metadata to the recognized form; exact controls are checked separately.
        $meta=array('name'=>false,'size'=>false); $counts=array('tier-name'=>0,'tier-feat'=>0);
        if (preg_match_all('~<span\b([^>]*)>(.*?)</span\s*>~is',$inner,$spans,PREG_SET_ORDER)) foreach ($spans as $span) {
            $x=$this->attrs($span[1]);
            if ($x===false || !isset($x['class']) || !isset($counts[$x['class']])) continue;
            ++$counts[$x['class']];
            if ($x['class']==='tier-name') $meta['name']=$this->filename(trim($this->decode(strip_tags($span[2]))));
            elseif (preg_match('/\A[0-9][0-9., ]*\s*(?:bytes?|b|[kmgt]i?b)\z/iD',$this->visible($span[2]))) $meta['size']=$this->visible($span[2]);
        }
        if ($counts['tier-name']!==1) $meta['name']=false;
        if ($counts['tier-feat']!==1) $meta['size']=false;
        return array('code'=>'COUNTDOWN_S'.$timer,'meta'=>$meta);
    }

    private function exactCountdownForm($html,$share) {
        $clean=$this->markup($html);
        if (!is_string($clean) || preg_match_all('~<form\b([^>]*)>(.*?)</form\s*>~is',$clean,$forms,PREG_SET_ORDER)!==1 ||
            preg_match_all('~<form\b~i',$clean,$unused)!==1) return false;
        $a=$this->attrs($forms[0][1]); $inner=$forms[0][2];
        if (!$a || !isset($a['id'],$a['method'],$a['action']) || $a['id']!=='f1' || strtolower($a['method'])!=='post' ||
            $a['action']!=='https://1fichier.com/?'.$share['id'] || array_diff(array_keys($a),array('id','method','action','class','style','accept-charset','enctype')) ||
            (isset($a['accept-charset']) && strtolower($a['accept-charset'])!=='utf-8') ||
            (isset($a['enctype']) && strtolower($a['enctype'])!=='application/x-www-form-urlencoded')) return false;
        if (preg_match('~<(?:select|textarea|iframe|object|embed|fieldset|form)\b|\b(?:form|formaction|formmethod|formenctype|formtarget|formnovalidate|on[a-z]+)\s*=~i',$inner)) return false;
        // No extra controls, including external form-associated controls.
        if (preg_match('~\bform\s*=~i',$clean) || preg_match_all('~<input\b([^>]*)>~i',$clean,$allInputs)!==2 ||
            preg_match_all('~<input\b([^>]*)>~i',$inner,$inputs,PREG_SET_ORDER)!==2) return false;
        $names=array(); foreach ($inputs as $input) {
            $x=$this->attrs($input[1]);
            if (!$x || !isset($x['name'],$x['type']) || strtolower($x['type'])!=='checkbox' || array_diff(array_keys($x),array('name','type','value','class','style','id')) ||
                !in_array($x['name'],array('dl_no_ssl','dlinline'),true) || isset($names[$x['name']])) return false;
            $names[$x['name']]=true;
        }
        if (preg_match_all('~<button\b([^>]*)>(.*?)</button\s*>~is',$inner,$buttons,PREG_SET_ORDER)!==1) return false;
        $b=$this->attrs($buttons[0][1]);
        if (!$b || !isset($b['id'],$b['disabled']) || $b['id']!=='dlw' || $this->visible($buttons[0][2])!=='Free download' ||
            array_diff(array_keys($b),array('id','disabled','class','style','type')) || (isset($b['type']) && strtolower($b['type'])!=='submit')) return false;
        // The observed timer decrements once per 1000 ms and installs the
        // click handler only at completion. A different layout is read-only.
        if (!preg_match_all('~<script\b([^>]*)>(.*?)</script\s*>~is',$html,$scripts,PREG_SET_ORDER)) return false;
        $matches=0;
        $pattern=<<<'TIMER_PATTERN'
~\bvar\s+ct\s*=\s*[1-9][0-9]{0,4}\s*;\s*function\s+ctt\s*\(\s*\)\s*\{\s*if\s*\(\s*ct\s*>\s*0\s*\)\s*\{\s*ct--\s*;\s*\$\(['"]#dlw['"]\)\.html\(\s*['"][^'"\r\n]{1,100}['"]\s*\+\s*ct\s*\)\s*;\s*if\s*\(\s*ct\s*>\s*0\s*\)\s*\{\s*setTimeout\(\s*['"]ctt\(\)['"]\s*,\s*1000\s*\)\s*;\s*\}\s*else\s*\{\s*\$\(['"]#dlw['"]\)\.html\(\s*['"]Start download['"]\s*\)\s*;\s*\$\(['"]#dlw['"]\)\.removeAttr\(\s*['"]disabled['"]\s*\)\s*\.click\(\s*function\s*\(\s*\)\s*\{\s*\$\(['"]#f1['"]\)\.submit\(\)\s*;\s*\}\s*\)\s*;\s*\}\s*\}\s*\}\s*;~s
TIMER_PATTERN;
        foreach ($scripts as $script) {
            if (!preg_match($pattern,$script[2])) continue;
            $x=$this->attrs($script[1]);
            if ($x===false || isset($x['src'])) return false;
            ++$matches;
        }
        if ($matches!==1) return false;
        return true;
    }

    protected function inspectRequest($url,$post,$effective,$header,$ua,$uaSource) {
        $e=is_string($effective)&&$effective!==''?($effective===$url?'1':'0'):'X';
        $q='X'; $h='X'; $u='X'; $cookie='X'; $afProof='X';
        if (is_string($header) && $header!=='' && strlen($header)<=32768) {
            $lines=preg_split('/\r?\n/',$header);
            if (preg_match('~\A([A-Z]+) ([^\s]+) HTTP/[0-9.]+\z~D',$lines[0],$m)) {
                $target=substr($url,strlen('https://1fichier.com'));
                $q=$m[1]===($post?'POST':'GET')&&$m[2]===$target?'1':'0';
                $hosts=array(); $agents=array(); $cookie='0'; $afValues=array(); $cookieParts=0;
                foreach (array_slice($lines,1) as $line) {
                    if ($line==='') break;
                    if (preg_match('/\AHost:[ \t]*(.*)\z/iD',$line,$v)) $hosts[]=trim($v[1]);
                    elseif (preg_match('/\AUser-Agent:[ \t]*(.*)\z/iD',$line,$v)) $agents[]=trim($v[1]);
                    elseif (preg_match('/\ACookie:[ \t]*(.*)\z/iD',$line,$v)) {
                        $cookie='1';
                        if ($this->affiliateCookie!==null) foreach (explode(';',$v[1]) as $part) {
                            ++$cookieParts; if (preg_match('/\AAF=(.*)\z/D',trim($part),$cv)) $afValues[]=$cv[1];
                        }
                    }
                }
                if ($this->affiliateCookie!==null) $afProof=$cookieParts===1&&count($afValues)===1&&$afValues[0]===$this->affiliateCookie?'1':'0';
                if (count($hosts)) $h=count($hosts)===1&&in_array(strtolower($hosts[0]),array('1fichier.com','1fichier.com:443'),true)?'1':'0';
                if (count($agents)) $u=count($agents)===1&&$agents[0]===$ua?($uaSource==='PLUGIN'?'PLUGIN':($uaSource==='DS'?'DS':'FB')):'OTHER';
            }
        }
        return array('code'=>'E'.$e.'-Q'.$q.'-H'.$h.'-UA_'.$u.'-CK'.$cookie,
            'mismatch'=>$e==='0'||$q==='0'||$h==='0','affiliate_cookie_proof'=>$afProof);
    }
    // A share identifier or the language-menu link may establish a response
    // association. These are hints, not authentication or access decisions.

    private function publicIp($ip) {
        if (!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4|FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE)) return false;
        $p=array_map('intval',explode('.',$ip));
        return !($p[0]===0 || $p[0]>=224 || ($p[0]===100 && $p[1]>=64 && $p[1]<=127) ||
            ($p[0]===169 && $p[1]===254) || ($p[0]===192 && ($p[1]===0 || ($p[1]===88 && $p[2]===99))) ||
            ($p[0]===198 && ($p[1]===18 || $p[1]===19 || ($p[1]===51 && $p[2]===100))) || ($p[0]===203 && $p[1]===0 && $p[2]===113));
    }

    protected function resolve($host) {
        $ips=@gethostbynamel($host); if (!$ips) return false;
        foreach ($ips as $ip) if (!$this->publicIp($ip)) return false;
        return $ips[0];
    }
    // Public CA certificate, not a private key or a trust-all workaround. The DER
    // fingerprint was independently checked against Mozilla CCADB and GlobalSign.

    protected function rootPem() {
        return <<<'PEM'
-----BEGIN CERTIFICATE-----
MIIFWjCCA0KgAwIBAgISEdK7udcjGJ5AXwqdLdDfJWfRMA0GCSqGSIb3DQEBDAUA
MEYxCzAJBgNVBAYTAkJFMRkwFwYDVQQKExBHbG9iYWxTaWduIG52LXNhMRwwGgYD
VQQDExNHbG9iYWxTaWduIFJvb3QgUjQ2MB4XDTE5MDMyMDAwMDAwMFoXDTQ2MDMy
MDAwMDAwMFowRjELMAkGA1UEBhMCQkUxGTAXBgNVBAoTEEdsb2JhbFNpZ24gbnYt
c2ExHDAaBgNVBAMTE0dsb2JhbFNpZ24gUm9vdCBSNDYwggIiMA0GCSqGSIb3DQEB
AQUAA4ICDwAwggIKAoICAQCsrHQy6LNl5brtQyYdpokNRbopiLKkHWPd08EsCVeJ
OaFV6Wc0dwxu5FUdUiXSE2te4R2pt32JMl8Nnp8semNgQB+msLZ4j5lUlghYruQG
vGIFAha/r6gjA7aUD7xubMLL1aa7DOn2wQL7Id5m3RerdELv8HQvJfTqa1VbkNud
316HCkD7rRlr+/fKYIje2sGP1q7Vf9Q8g+7XFkyDRTNrJ9CG0Bwta/OrffGFqfUo
0q3v84RLHIf8E6M6cqJaESvWJ3En7YEtbWaBkoe0G1h6zD8K+kZPTXhc+CtI4wSE
y132tGqzZfxCnlEmIyDLPRT5ge1lFgBPGmSXZgjPjHvjK8Cd+RTyG/FWaha/LIWF
zXg4mutCagI0GIMXTpRW+LaCtfOW3T3zvn8gdz57GSNrLNRyc0NXfeD412lPFzYE
+cCQYDdF3uYM2HSNrpyibXRdQr4G9dlkbgIQrImwTDsHTUB+JMWKmIJ5jqSngiCN
I/onccnfxkF0oE32kRbcRoxfKWMxWXEM2G/CtjJ9++ZdU6Z+Ffy7dXxd7Pj2Fxzs
x2sZy/N78CsHpdlseVR2bJ0cpm4O6XkMqCNqo98bMDGfsVR7/mrLZqrcZdCinkqa
ByFrgY/bxFn63iLABJzjqls2k+g9vXqhnQt2sQvHnf3PmKgGwvgqo6GDoLclcqUC
4wIDAQABo0IwQDAOBgNVHQ8BAf8EBAMCAYYwDwYDVR0TAQH/BAUwAwEB/zAdBgNV
HQ4EFgQUA1yrc4GHqMywptWU4jaWSf8FmSwwDQYJKoZIhvcNAQEMBQADggIBAHx4
7PYCLLtbfpIrXTncvtgdokIzTfnvpCo7RGkerNlFo048p9gkUbJUHJNOxO97k4Vg
JuoJSOD1u8fpaNK7ajFxzHmuEajwmf3lH7wvqMxX63bEIaZHU1VNaL8FpO7XJqti
2kM3S+LGteWygxk6x9PbTZ4IevPuzz5i+6zoYMzRx6Fcg0XERczzF2sUyQQCPtIk
pnnpHs6i58FZFZ8d4kuaPp92CC1r2LpXFNqD6v6MVenQTqnMdzGxRBF6XLE+0xRF
FRhiJBPSy03OXIPBNvIQtQ6IbbjhVp+J3pZmOUdkLG5NrmJ7v2B0GbhWrJKsFjLt
rWhV/pi60zTe9Mlhww6G9kuEYO4Ne7UyWHmRVSyBQ7N0H3qqJZ4d16GLuc1CLgSk
ZoNNiTW2bKg2SnkheCLQQrzRQDGQob4Ez8pn7fXwgNNgyYMqIgXQBztSvwyeqiv5
u+YfjyW6hY0XHgL+XVAEV8/+LbzvXMAaq7afJMbfc2hIkCwU9D9SGuTSyxTDYWnP
4vkYxboznxSjBF25cfe1lNj2M8FawTSLfJvdkzrnE6JwYZ+vj+vYxXX4M2bUdGc6
N3ec592kD3ZDZopD8p/7DEJ4Y9HiD2971KE9dJeFt0g5QdYg/NA6s/rob8SKunE3
vouXsXgxT7PntgMTzlSdriVZzH81Xwj3QEUxeCp6
-----END CERTIFICATE-----
PEM;
    }

    protected function prepareRootCa() {
        // tempnam creates the file exclusively, with mode 0600. Keep it private
        // and local to this invocation; never change the NAS trust store.
        $dir=realpath('/tmp');
        if ($dir===false || !is_dir($dir) || !is_writable($dir)) return false;
        $path=@tempnam($dir,'fichier_r46_');
        if ($path===false) return false;
        $pem=$this->rootPem()."\n";
        if (dirname($path)!==$dir || is_link($path) || !is_file($path) ||
            !@chmod($path,0600) || @file_put_contents($path,$pem)!==strlen($pem) ||
            @hash_file('sha256',$path)!=='dcc1a6246e13880ca5b73ef547e082dd0401e4d8837b6d211be82f7be791ac65') {
            @unlink($path); return false;
        }
        return $path;
    }

    private function closeTransport() {
        if ($this->curl!==null) { curl_close($this->curl); $this->curl=null; }
    }

    protected function request($url,$post=null,$metadata=false) {
        $r=$this->requestOnce($url,$post,$metadata,$this->caFile);
        // A single alternate trust-anchor attempt, only for the first share
        // GET with certificate verification failure BEFORE any HTTP response.
        // No POST replay, no retry of a quota response, no unverified TLS.
        if ($this->fallbackAttempted || $this->caFile!==null || $post!==null || $metadata ||
            !isset($r['error'],$r['http']) || $r['error']!=='CURL_ERRNO_60' || $r['http']!==0 || !$this->share($url)) return $r;
        $this->fallbackAttempted=true;
        $this->stage('TLS_DEFAULT_ERR60');
        if (isset($r['verify']) && is_int($r['verify']) && $r['verify']>=0 && $r['verify']<=9999) $this->stage('TLS_VERIFY_'.$r['verify']);
        $this->closeTransport();
        $path=$this->prepareRootCa();
        if ($path===false) { $this->tlsMode='R46_UNAVAILABLE'; return array('error'=>'TLS_CA_FILE_FAILED'); }
        $this->caFile=$path;
        $this->tlsMode='R46_TRY';
        $r=$this->requestOnce($url,null,false,$this->caFile);
        if ((isset($r['code']) && $r['code']>=100) || (isset($r['http']) && $r['http']>=100)) {
            $this->tlsMode='R46'; $this->stage('TLS_R46_HTTP');
        } else {
            $this->tlsMode='R46_FAIL';
            if (isset($r['verify']) && is_int($r['verify']) && $r['verify']>=0 && $r['verify']<=9999) $this->stage('TLS_R46_VERIFY_'.$r['verify']);
        }
        return $r;
    }

    protected function affiliateRequestCookie($url,$post=null,$metadata=false) {
        if ($this->affiliateCookie===null) return null;
        $share=$this->share($url);
        if (!$metadata && $post===array() && $this->continuationPost!==null && $url===$this->continuationPost && $share && $share['af']===null) return 'AF='.$this->affiliateCookie;
        if ($post!==null || $metadata || $url!==$this->url || !$share || $share['af']!==$this->affiliateCookie) return false;
        return 'AF='.$this->affiliateCookie;
    }

    protected function requestOnce($url,$post=null,$metadata=false,$caFile=null) {
        if (!function_exists('curl_init') || !defined('CURLOPT_RESOLVE')) return array('error'=>'CURL_UNAVAILABLE');
        if ($metadata || !$this->share($url) || ($post!==null && ($post!==array() || $url!==$this->continuationPost)) || ($post===null && $url!==$this->url)) return array('error'=>'URL_REJECTED');
        $ip=$this->resolve('1fichier.com'); if (!$ip) return array('error'=>'DNS_OR_ADDRESS_REJECTED');
        if ($this->curl===null) { $this->curl=curl_init(); if (!$this->curl) { $this->curl=null; return array('error'=>'CURL_UNAVAILABLE'); } }
        $body=''; $headers=array(); $retryValues=array(); $retryOverflow=false; $lastHeader=''; $headerCode=0; $tooLarge=false; $notPage=false; $cookie=false;
        $opts=array(CURLOPT_URL=>$url,CURLOPT_RESOLVE=>array('1fichier.com:443:'.$ip),CURLOPT_PROXY=>'',
            CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_FOLLOWLOCATION=>false,
            CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>15,CURLOPT_USERAGENT=>$this->userAgent(),
            CURLOPT_HTTPHEADER=>array('Accept: text/html,application/xhtml+xml,text/plain','Accept-Language: en'),CURLOPT_COOKIEFILE=>'',CURLOPT_POST=>$post!==null,
            CURLOPT_HEADERFUNCTION=>function($ch,$line) use (&$headers,&$cookie,&$retryValues,&$retryOverflow,&$lastHeader,&$headerCode) {
                if (preg_match('~^HTTP/\S+\s+(\d{3})\b~i',$line,$m)) { $headerCode=(int)$m[1]; $headers=array(); $retryValues=array(); $retryOverflow=false; $lastHeader=''; }
                elseif (preg_match('/^[ \t]/',$line)) { if ($lastHeader==='retry-after') $retryOverflow=true; }
                elseif (strpos($line,':')!==false) { list($k,$v)=explode(':',$line,2); $k=strtolower(trim($k)); $lastHeader=$k; if (in_array($k,array('content-type','content-disposition','location'),true)) $headers[$k]=trim($v); if ($k==='set-cookie') $cookie=true; if ($k==='retry-after') { if (count($retryValues)>=8 || strlen(trim($v))>128) $retryOverflow=true; else $retryValues[]=trim($v); } }
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION=>function($ch,$chunk) use (&$body,&$headers,&$tooLarge,&$notPage,&$headerCode) {
                $ct=isset($headers['content-type'])?strtolower($headers['content-type']):'';
                if (isset($headers['content-disposition']) || ($ct!=='' && strpos($ct,'text/html')!==0 && strpos($ct,'application/xhtml+xml')!==0 && !(in_array($headerCode,array(401,403,404,410,429,503),true)&&strpos($ct,'text/plain')===0))) { $notPage=true; return 0; }
                if (strlen($body)+strlen($chunk)>self::MAX_BODY) { $tooLarge=true; return 0; }
                $body.=$chunk; return strlen($chunk);
            });
        // Ask for uncompressed HTML; enable libcurl's own decoding if the
        // server nevertheless uses a supported content encoding. No manual
        // decompression, no additional HTTP request, no TLS change.
        if (defined('CURLOPT_ENCODING')) $opts[CURLOPT_ENCODING]='identity';
        if ($caFile!==null) {
            if (!defined('CURLOPT_CAINFO') || !is_readable($caFile)) return array('error'=>'TLS_CA_FILE_FAILED');
            $opts[CURLOPT_CAINFO]=$caFile;
        }
        if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTPS')) $opts[CURLOPT_PROTOCOLS]=CURLPROTO_HTTPS;
        if ($post!==null) { $opts[CURLOPT_POSTFIELDS]=http_build_query($post,'','&'); $opts[CURLOPT_REFERER]=$this->url; }
        else { $opts[CURLOPT_HTTPGET]=true; }
        $affiliate=$this->affiliateRequestCookie($url,$post,$metadata);
        if ($affiliate===false) return array('error'=>'AF_COOKIE_SCOPE_REJECTED');
        if ($affiliate!==null) $opts[CURLOPT_COOKIE]=$affiliate;
        if (!curl_setopt_array($this->curl,$opts)) return array('error'=>'CURL_SETUP_ERROR');
        // No verbose output or raw header logging. Capture the initial GET
        // and the one authorized empty countdown POST; no raw logging.
        $checkWire=!$metadata && ($post===null || ($post===array() && $this->continuationPost===$url));
        $capture=$checkWire && defined('CURLINFO_HEADER_OUT') && @curl_setopt($this->curl,CURLINFO_HEADER_OUT,true);
        $ok=curl_exec($this->curl); $code=(int)curl_getinfo($this->curl,CURLINFO_HTTP_CODE); $errno=(int)curl_errno($this->curl);
        if ($tooLarge) return array('error'=>'PAGE_TOO_LARGE','http'=>$code,'retry_values'=>$retryValues,'retry_overflow'=>$retryOverflow);
        if ($notPage) return array('error'=>'NON_HTML_RESPONSE','http'=>$code,'retry_values'=>$retryValues,'retry_overflow'=>$retryOverflow);
        if ($ok===false) {
            $r=array('error'=>'CURL_ERRNO_'.$errno,'http'=>$code,'retry_values'=>$retryValues,'retry_overflow'=>$retryOverflow);
            if ($errno===60 && defined('CURLINFO_SSL_VERIFYRESULT')) {
                $v=curl_getinfo($this->curl,CURLINFO_SSL_VERIFYRESULT);
                if (is_int($v)) $r['verify']=$v;
            }
            return $r;
        }
        $r=array('code'=>$code,'body'=>$body,'location'=>isset($headers['location'])?$headers['location']:'','cookie'=>$cookie,'retry_values'=>$retryValues,'retry_overflow'=>$retryOverflow);
        if ($checkWire) {
            $e=defined('CURLINFO_EFFECTIVE_URL')?curl_getinfo($this->curl,CURLINFO_EFFECTIVE_URL):null;
            $header=$capture?curl_getinfo($this->curl,CURLINFO_HEADER_OUT):null;
            $proof=$this->inspectRequest($url,$post!==null,$e,$header,$this->userAgent(),'PLUGIN');
            $r['request_evidence']=$proof['code']; $r['request_mismatch']=$proof['mismatch']; $r['affiliate_cookie_proof']=$proof['affiliate_cookie_proof'];
        }
        // Do not retain header capture for subsequent POST requests.
        if ($capture) @curl_setopt($this->curl,CURLINFO_HEADER_OUT,false);
        return $r;
    }

    private function nativeWait($seconds) {
        $r=array($this->key('DOWNLOAD_COUNT','count')=>$seconds,$this->key('DOWNLOAD_ISQUERYAGAIN','isqueryagain')=>1,
            $this->key('DOWNLOAD_ISPARALLELDOWNLOAD','isparalleldownload')=>0);
        if (defined('INFO_NAME') && is_array($this->hostInfo) && isset($this->hostInfo[constant('INFO_NAME')])) $r[constant('INFO_NAME')]=$this->hostInfo[constant('INFO_NAME')];
        return $r;
    }
    protected function now() { return time(); }
    protected function waitDirectory() { return '/tmp/ds-1fichier'; }
    protected function userAgent() { return self::PRODUCT_UA; }
    protected function diagnostic($s) { @error_log('1fichier 0.1.0: '.$s); }
    private function stage($s) {
        if (is_string($s) && preg_match('/\A[A-Z0-9_]{1,64}\z/D',$s)) $this->diagnostic($s);
    }
    private function fail($reason) {
        $this->stage($reason);
        $code=$reason==='FILE_NOT_FOUND'?$this->key('ERR_FILE_NO_EXIST',114):
            ($reason==='PREMIUM_REQUIRED'?$this->key('ERR_REQUIRED_PREMIUM',115):$this->key('ERR_NOT_SUPPORT_TYPE',116));
        return array($this->key('DOWNLOAD_ERROR','error')=>$code);
    }
    private function positiveSize($s) {
        // Validate the displayed decimal string, never convert file bytes to a
        // platform-sized integer (DSM may use 32-bit PHP). It is a metadata hint,
        // not a guarantee of transfer length. No diagnostic size cap.
        return is_string($s) && preg_match('/\A([0-9]{1,18}(?:\.[0-9]{1,6})?)\s*(?:bytes?|b|[kmgt]i?b)\z/iD',$s,$m) && preg_match('/[1-9]/',$m[1]);
    }
    private function addTime($now,$delta) {
        if (!is_int($now) || !is_int($delta) || $now<1 || $delta<0 || $delta>PHP_INT_MAX-$now) return false;
        return $now+$delta;
    }
    private function decimal($s) {
        if (!is_string($s) || !preg_match('/\A[0-9]{1,19}\z/D',$s)) return false;
        $s=ltrim($s,'0'); if ($s==='') return 0;
        $max=(string)PHP_INT_MAX;
        if (strlen($s)>strlen($max) || (strlen($s)===strlen($max) && strcmp($s,$max)>0)) return false;
        return (int)$s;
    }
    private function headerDeadline($value,$now) {
        if (!is_string($value) || strlen($value)>128) return false;
        $value=trim($value);
        if (preg_match('/\A[0-9]+\z/D',$value)) {
            $n=$this->decimal($value);
            return $n===false || $n>=PHP_INT_MAX-$now?false:$this->addTime($now,$n+1);
        }
        // Only IMF-fixdate, strict calendar and weekday validation, UTC.
        if (!preg_match('/\A[A-Z][a-z]{2}, [0-9]{2} [A-Z][a-z]{2} [0-9]{4} [0-9]{2}:[0-9]{2}:[0-9]{2} GMT\z/D',$value)) return false;
        $d=DateTime::createFromFormat('!D, d M Y H:i:s \\G\\M\\T',$value,new DateTimeZone('UTC'));
        if (!$d || $d->format('D, d M Y H:i:s \\G\\M\\T')!==$value) return false;
        try { $stamp=$d->getTimestamp(); } catch (Exception $e) { return false; }
        if (!is_int($stamp)) return false;
        return max($this->addTime($now,1),$stamp);
    }
    private function deadline($r,$text,$now,&$known=null) {
        // Return 0 if no explicit wait, false if any supplied time is invalid.
        $end=0; $invalid=!empty($r['retry_overflow']);
        $values=isset($r['retry_values'])?$r['retry_values']:(isset($r['retry'])&&$r['retry']!==''?array($r['retry']):array());
        if (!is_array($values)) { $invalid=true; $values=array(); }
        if (count($values)>8) { $invalid=true; $values=array_slice($values,0,8); }
        foreach ($values as $v) {
            $x=$this->headerDeadline($v,$now); if ($x===false) { $invalid=true; continue; }
            $end=max($end,$x);
        }
        // Only explicit server text, not an unrelated JavaScript timer or a
        // plan comparison. Multiple indications must all be respected.
        $pattern='~(?:you (?:must|have to) wait(?:\s+(?:at least|up to|another))?|vous devez attendre(?:\s+encore)?)\s+(\d+)\s*(seconds?|secondes?|minutes?|hours?|heures?)\b(?!\s*(?:,|and\s+|et\s+)?\s*\d)~i';
        $count=preg_match_all($pattern,$text,$matches,PREG_SET_ORDER);
        if ($count===false) { $invalid=true; $matches=array(); }
        if ($count>16) { $invalid=true; $matches=array_slice($matches,0,16); }
        foreach ($matches as $m) {
            $n=$this->decimal($m[1]); $unit=strtolower($m[2]);
            $scale=strpos($unit,'min')===0?60:((strpos($unit,'hour')===0||strpos($unit,'heur')===0)?3600:1);
            if ($n===false || $n>floor((PHP_INT_MAX-$now-1)/$scale)) { $invalid=true; continue; }
            $delta=$n*$scale;
            if (!is_int($delta) || $delta>=PHP_INT_MAX-$now) { $invalid=true; continue; }
            $x=$this->addTime($now,max(1,$delta+1)); if ($x===false) { $invalid=true; continue; }
            $end=max($end,$x);
        }
        // A numeric wait in an unknown syntax/unit cannot be retried on a
        // guessed shorter interval, even if another header is valid.
        $numeric=preg_match_all('~(?:you (?:must|have to) wait(?:\s+(?:at least|up to|another))?|vous devez attendre(?:\s+encore)?)\s+\d~i',$text,$unused);
        if ($numeric===false || $numeric!==$count) $invalid=true;
        $known=$end; return $invalid?false:$end;
    }
    private function wireOK($r,$af) {
        return empty($r['request_mismatch']) && isset($r['request_evidence']) && $r['request_evidence']==='E1-Q1-H1-UA_PLUGIN-CK'.($af?'1':'0') &&
            (!$af || (isset($r['affiliate_cookie_proof']) && $r['affiliate_cookie_proof']==='1'));
    }
    private function classify($r,$post,$af,$now) {
        // Result: kind, reason, explicit absolute deadline (0 if absent),
        // whether a fresh GET is safe. Only complete validated responses are
        // eligible for a retry after a rejected POST.
        if (!is_array($r)) return array('STOP','INVALID_RESPONSE',0);
        if (isset($r['error'])) {
            if (isset($r['http']) && in_array($r['http'],array(429,503),true)) {
                $end=$this->deadline($r,'',$now,$known); return array('HARD','INCOMPLETE_LIMIT_RESPONSE',$end===false?max($known,$this->addTime($now,self::BUDGET)):$end);
            }
            if (!$post && isset($r['http']) && $r['http']===0 && in_array($r['error'],array('CURL_ERRNO_7','CURL_ERRNO_28'),true)) return array('RETRY','TRANSIENT_CONNECT',0);
            // Never retry ambiguous POST transport, TLS or parser failures.
            return array('STOP',$post?'POST_OUTCOME_UNCERTAIN':'TRANSPORT_FAILED',0);
        }
        if (!isset($r['code'],$r['body']) || !is_int($r['code']) || !is_string($r['body'])) return array('STOP','INVALID_RESPONSE',0);
        $this->stage('HTTP_'.$r['code']);
        if (!$this->wireOK($r,$af) || !preg_match('//u',$r['body'])) {
            $reason=!$this->wireOK($r,$af)?'REQUEST_UNCONFIRMED':'INVALID_PAGE_ENCODING';
            if (in_array($r['code'],array(429,503),true)) { $end=$this->deadline($r,'',$now,$known); return array('HARD',$reason,$end===false?max($known,$this->addTime($now,self::BUDGET)):$end); }
            return array('STOP',$reason,0);
        }
        $body=$this->markup($r['body']); if (!is_string($body)) return array('STOP','INVALID_PAGE',0);
        $text=$this->visible(preg_replace('~<[^>]*>~s',' ',$body)); $code=$r['code'];
        $end=$this->deadline($r,$text,$now,$known);
        // Hard provider restrictions take precedence over all wait hints.
        if (preg_match('~\b(?:IP\s+(?:Locked|Blocked|Banned)|unusual usage|downloading blocked|daily (?:download|traffic) limit|(?:download|traffic) quota|traffic limit reached|vpn detected)\b~i',$text)) return array('HARD','PROVIDER_RESTRICTED',$end===false?max($known,$this->addTime($now,self::BUDGET)):$end);
        if (preg_match('~(?:g-recaptcha|h-captcha|cf-turnstile|cdn-cgi/challenge|name\s*=\s*["\']?(?:captcha|g-recaptcha-response)|captcha\s+required|verify (?:that )?you are human)~i',$body)) return array('STOP','CAPTCHA_REQUIRED',$end===false?$known:$end);
        if (preg_match('~(?:only (?:premium) (?:users|members)|premium (?:account|membership) required|requires? (?:a )?premium (?:account|membership))~i',$text)) return array('STOP','PREMIUM_REQUIRED',$end===false?$known:$end);
        if ($code===401 || $code===403 || preg_match('~(?:type\s*=\s*["\']?password\b|file is password protected|password required|access to this file has been restricted|only registered (?:users|members)|not possible to free unregistered users|file is private|access denied|forbidden|login required)~i',$body)) return array('STOP','ACCESS_RESTRICTED',$end===false?$known:$end);
        if ($code===404 || $code===410 || preg_match('~(?:file not found|bad link|fichier introuvable)~i',$text)) return array('STOP','FILE_NOT_FOUND',$end===false?$known:$end);
        $busy=preg_match('~(?:too many (?:requests|connections)|you (?:can download only|can only download) one file at a time|you must wait for another download|must wait between downloads|already downloading|please wait a few seconds|trop de connexions|veuillez patienter)~i',$text)===1;
        $temporary=$code===429 || $code===503 || ($code===200 && ($busy || ($end!==false && $end>0)));
        if ($end===false) return array('HARD','INVALID_RETRY_DEADLINE',max($known,$this->addTime($now,self::BUDGET)));
        if ($temporary) {
            // Do not auto-retry an ambiguous response carrying a form or a
            // potential ticket, redirect, or new session. Preserve cooldown.
            $ambiguous=!empty($r['location']) || !empty($r['cookie']) ||
                ($post && preg_match('~<(?:a|script|iframe|object|embed)\b~i',$r['body'])) ||
                preg_match('~Start your download|https?://[a-z0-9]+-[a-z0-9]+\.1fichier\.com/|window\.location\.(?:href|replace)|http-equiv\s*=\s*["\']?refresh~i',$body)!==0;
            if ($ambiguous) return array('DEFER_STOP','AMBIGUOUS_RESTRICTION',$end);
            if (preg_match('~<form\b~i',$body)!==0) {
                // Q1 NAS evidence: GET 200, a recognized temporary wait and
                // one exact same-share countdown form can coexist. The form
                // grants no POST here. Discard it and wait for a fresh GET.
                // Do not extend this exception to POST or other HTTP codes.
                $share=$this->share($this->url);
                $plan=(!$post && $code===200 && $share)?$this->countdown($r['body'],$share['url']):false;
                if ($plan && preg_match('/\ACOUNTDOWN_S([1-9][0-9]{0,4})\z/D',$plan['code'],$m) &&
                    $this->exactCountdownForm($r['body'],$share) && $plan['meta'] &&
                    $this->filename($plan['meta']['name'])!==false && $this->positiveSize($plan['meta']['size'])) {
                    $floor=$this->addTime($now,(int)$m[1]+1);
                    if ($floor!==false) return array('RETRY','GET_COUNTDOWN_RESTRICTION',$end,$floor);
                }
                return array('DEFER_STOP','AMBIGUOUS_RESTRICTION',$end);
            }
            // A POST may retry only on an explicit negative response, never
            // on a transport error or a new/unknown page.
            if ($post && !$busy && $end===0 && trim($text)!=='') return array('DEFER_STOP','POST_OUTCOME_UNCERTAIN',$end);
            return array('RETRY','TEMPORARY_RESTRICTION',$end);
        }
        if ($code!==200 || !empty($r['location'])) return array('STOP','HTTP_FAILURE',0);
        return array('OK','OK',0);
    }
    private function backoff($retries) {
        $delays=array(300,600,1200,1800,1800,1800);
        return $delays[min($retries,count($delays)-1)];
    }
    private function waitFor($deadline,$now) {
        return $this->nativeWait(max(1,min(self::CHUNK,$deadline-$now)));
    }
    private function hashId($share) { return hash('sha256',$share['id']); }
    private function hashUrl($share) { return hash('sha256',$share['url']); }
    private function privateFile($path,$mode,$owner) {
        clearstatcache(true,$path);
        return !is_link($path) && is_file($path) && (fileperms($path)&0777)===$mode && fileowner($path)===$owner;
    }
    private function emptyState($now) { return array('version'=>1,'last'=>$now,'cooldown'=>0,'hard'=>0,'records'=>array()); }
    private function validState($s) {
        if (!is_array($s) || !isset($s['version'],$s['last'],$s['cooldown'],$s['hard'],$s['records']) || count($s)!==5 || $s['version']!==1 ||
            !is_int($s['last']) || $s['last']<1 || !is_int($s['cooldown']) || $s['cooldown']<0 || !is_int($s['hard']) || $s['hard']<0 || $s['hard']>$s['cooldown'] ||
            !is_array($s['records']) || count($s['records'])>self::MAX_RECORDS) return false;
        $reservations=0;
        foreach ($s['records'] as $key=>$r) {
            if (!is_string($key) || !preg_match('/\A[0-9a-f]{64}\z/D',$key) || !is_array($r) || count($r)!==11 ||
                !isset($r['url'],$r['start'],$r['retries'],$r['phase'],$r['due'],$r['expires'],$r['name'],$r['tls'],$r['af'],$r['early'],$r['wake']) ||
                !is_string($r['url']) || !preg_match('/\A[0-9a-f]{64}\z/D',$r['url']) ||
                !is_int($r['start']) || $r['start']<1 || $r['start']>$s['last'] || $this->addTime($r['start'],self::BUDGET)===false ||
                !is_int($r['retries']) || $r['retries']<0 || $r['retries']>self::MAX_RETRIES ||
                !in_array($r['phase'],array('QUEUE','RETRY','COUNTDOWN','STOP'),true) ||
                !is_int($r['due']) || $r['due']<0 || !is_int($r['expires']) || $r['expires']<$r['start'] || !is_int($r['early']) || $r['early']<0 || $r['early']>3 ||
                !is_int($r['wake']) || $r['wake']<0 || !is_string($r['name']) || !is_string($r['tls']) || !is_bool($r['af'])) return false;
            $budget=$this->addTime($r['start'],self::BUDGET);
            if ($r['phase']==='COUNTDOWN') {
                if (++$reservations>1 || $r['due']<=$r['start'] || $r['due']>$budget || $r['expires']!==min($budget,$this->addTime($r['due'],self::TOMBSTONE)) ||
                    $r['wake']<$r['start'] || $r['wake']>$r['due'] || $this->filename($r['name'])===false || !in_array($r['tls'],array('DEFAULT','R46'),true)) return false;
            } else {
                if ($r['name']!=='' || $r['tls']!=='' || $r['af'] || $r['early']!==0 || $r['wake']!==0) return false;
                if ($r['phase']==='STOP') { if ($r['due']!==0) return false; }
                elseif ($r['expires']!==$budget || $r['due']<$r['start'] || $r['due']>$budget) return false;
            }
        }
        return true;
    }
    private function saveState($now) {
        if (!is_int($now) || $now<$this->state['last']) return false;
        $this->state['last']=$now;
        if (!$this->validState($this->state)) return false;
        $data=json_encode($this->state);
        if (!is_string($data) || strlen($data)>131072) return false;
        $tmp=@tempnam($this->stateDir,'write-');
        if ($tmp===false || dirname($tmp)!==$this->stateDir) { if ($tmp!==false) @unlink($tmp); return false; }
        $path=$this->stateDir.'/state.json';
        $ok=@chmod($tmp,0600) && @file_put_contents($tmp,$data)===strlen($data) && !is_link($path) && @rename($tmp,$path);
        if (!$ok) @unlink($tmp); return $ok;
    }
    private function record($share,$now) {
        return array('url'=>$this->hashUrl($share),'start'=>$now,'retries'=>0,'phase'=>'QUEUE','due'=>$now,'expires'=>$this->addTime($now,self::BUDGET),'name'=>'','tls'=>'','af'=>false,'early'=>0,'wake'=>0);
    }
    private function stopRecord($r,$expires) {
        $r['phase']='STOP'; $r['due']=0; $r['expires']=$expires; $r['name']=''; $r['tls']=''; $r['af']=false; $r['early']=0; $r['wake']=0; return $r;
    }
    private function stop($reason,$r,$now,$until=null) {
        $this->state['records'][$this->recordKey]=$this->stopRecord($r,$until===null?$this->addTime($now,self::TOMBSTONE):$until);
        if (!$this->saveState($now)) return $this->fail('STATE_SAVE_FAILED');
        return $this->fail($reason);
    }
    private function scheduleRetry($decision,$r,$now) {
        list($kind,$reason,$end)=$decision;
        if ($kind==='STOP') {
            if ($end>0) $this->state['cooldown']=max($end,$this->state['cooldown']);
            return $this->stop($reason,$r,$now);
        }
        // The deadline is shared even when the triggering task exhausts its
        // retry budget. A hard/invalid restriction stops all queued tasks.
        if ($kind==='HARD') {
            $end=max($end===0?$this->addTime($now,self::BUDGET):$end,$this->state['cooldown']);
            $this->state['hard']=$end; $this->state['cooldown']=$end;
            foreach ($this->state['records'] as $key=>$rec) $this->state['records'][$key]=$this->stopRecord($rec,max($end,$this->addTime($now,self::BUDGET)));
            return $this->stop($reason,$r,$now,max($end,$this->addTime($now,self::BUDGET)));
        }
        if ($end===0) $end=$this->addTime($now,$this->backoff($r['retries']));
        // A mixed GET wait/countdown also preserves the displayed timer as
        // a lower bound. Never replace a longer server or shared deadline.
        if (isset($decision[3])) $end=max($end,$decision[3]);
        $end=max($end,$this->state['cooldown']); $this->state['cooldown']=$end;
        $budget=$this->addTime($r['start'],self::BUDGET);
        if ($kind==='DEFER_STOP' || $r['retries']>=self::MAX_RETRIES || $end>=$budget) {
            return $this->stop($kind==='DEFER_STOP'?$reason:'RETRY_BUDGET_EXHAUSTED',$r,$now,max($budget,$end));
        }
        $r['phase']='RETRY'; $r['due']=$end; $r['expires']=$budget; $r['name']=''; $r['tls']=''; $r['af']=false; $r['early']=0; $r['wake']=0;
        $this->state['records'][$this->recordKey]=$r;
        if (!$this->saveState($now)) return $this->fail('STATE_SAVE_FAILED');
        $this->stage($reason); return $this->waitFor($end,$now);
    }
    public function GetDownloadInfo() {
        $this->tlsMode='DEFAULT'; $this->fallbackAttempted=false; $this->affiliateCookie=null; $this->continuationPost=null;
        try {
            $share=$this->share($this->url); if (!$share) return $this->fail('URL_REJECTED');
            return $this->withState($share);
        } catch (Exception $e) { return $this->fail('RUNTIME_ERROR'); }
        finally {
            $this->closeTransport(); if ($this->caFile!==null) { @unlink($this->caFile); $this->caFile=null; }
            $this->affiliateCookie=null; $this->continuationPost=null; $this->state=null; $this->stateDir=null; $this->recordKey=null;
        }
    }
    private function withState($share) {
        $dir=$this->waitDirectory();
        if (!is_dir($dir)) @mkdir($dir,0700);
        clearstatcache(true,$dir);
        if (is_link($dir) || !is_dir($dir) || (fileperms($dir)&0777)!==0700 || (function_exists('posix_geteuid') && fileowner($dir)!==posix_geteuid())) return $this->fail('STATE_DIRECTORY');
        $owner=fileowner($dir); $lockPath=$dir.'/.lock';
        if (is_link($lockPath) || (file_exists($lockPath) && !$this->privateFile($lockPath,0600,$owner))) return $this->fail('STATE_LOCK');
        $mask=umask(0077); $lock=@fopen($lockPath,'c+'); umask($mask);
        if (!$lock) return $this->fail('STATE_LOCK');
        if (!$this->privateFile($lockPath,0600,$owner)) { fclose($lock); return $this->fail('STATE_LOCK'); }
        $fd=fstat($lock); $ls=lstat($lockPath);
        if (!$fd || !$ls || $fd['ino']!==$ls['ino'] || $fd['dev']!==$ls['dev'] || $fd['uid']!==$owner) { fclose($lock); return $this->fail('STATE_LOCK'); }
        if (!flock($lock,LOCK_EX|LOCK_NB)) { fclose($lock); $this->stage('LOCAL_LOCK_BUSY'); return $this->nativeWait(self::SPACING); }
        try {
            clearstatcache(true,$lockPath); $ls=lstat($lockPath);
            if (!$ls || !$this->privateFile($lockPath,0600,$owner) || $fd['ino']!==$ls['ino'] || $fd['dev']!==$ls['dev']) return $this->fail('STATE_LOCK');
            $this->stateDir=$dir; $this->recordKey=$this->hashId($share); $now=$this->now();
            if ($this->addTime($now,self::BUDGET+self::TOMBSTONE)===false) return $this->fail('CLOCK_INVALID');
            $path=$dir.'/state.json'; clearstatcache(true,$path);
            if (is_link($path)) return $this->fail('STATE_INVALID');
            if (file_exists($path)) {
                if (!$this->privateFile($path,0600,$owner) || filesize($path)>131072) return $this->fail('STATE_INVALID');
                $this->state=json_decode(@file_get_contents($path),true);
                if (!$this->validState($this->state)) return $this->fail('STATE_INVALID');
            } else $this->state=$this->emptyState($now);
            if ($now<$this->state['last']) return $this->fail('CLOCK_CHANGED');
            // Do not reuse expired state for a POST. An observed stale reentry
            // gets a terminal result; a future deliberate task starts fresh.
            $expired=false;
            foreach ($this->state['records'] as $key=>$r) if ($now>=$r['expires']) {
                if ($key===$this->recordKey) $expired=true;
                unset($this->state['records'][$key]);
            }
            if ($this->state['hard']<=$now) $this->state['hard']=0;
            if ($this->state['cooldown']<=$now) $this->state['cooldown']=0;
            if ($expired) { if (!$this->saveState($now)) return $this->fail('STATE_SAVE_FAILED'); return $this->fail('STATE_EXPIRED'); }
            if (!isset($this->state['records'][$this->recordKey])) {
                if (count($this->state['records'])>=self::MAX_RECORDS) return $this->fail('STATE_CAPACITY');
                $this->state['records'][$this->recordKey]=$this->record($share,$now);
            }
            $r=$this->state['records'][$this->recordKey];
            if ($r['url']!==$this->hashUrl($share) || $r['phase']==='STOP') {
                if (!$this->saveState($now)) return $this->fail('STATE_SAVE_FAILED');
                return $this->fail($r['url']!==$this->hashUrl($share)?'SHARE_INPUT_CONFLICT':'STATE_TERMINAL');
            }
            if ($this->state['hard']>$now) return $this->stop('PROVIDER_HOLD',$r,$now,max($this->state['hard'],$this->addTime($now,self::BUDGET)));
            // Only one countdown/form reservation; no foreign share can issue
            // requests while it is live. The native transfer itself is not locked.
            $notBefore=max($r['due'],$this->state['cooldown']);
            foreach ($this->state['records'] as $key=>$rec) if ($key!==$this->recordKey && $rec['phase']==='COUNTDOWN')
                $notBefore=max($notBefore,$rec['due'],$this->addTime($now,self::SPACING));
            $budget=$this->addTime($r['start'],self::BUDGET);
            if ($notBefore>=$budget) return $this->stop('QUEUE_BUDGET_EXHAUSTED',$r,$now,$notBefore);
            if ($now<$notBefore) {
                // Count premature *countdown* reentries only if less than the
                // requested chunk elapsed; regular chunk reentry is not early.
                if ($r['phase']==='COUNTDOWN') {
                    if ($now<$r['wake']) {
                        if ($r['early']>=3) return $this->stop('COUNTDOWN_EARLY_LIMIT',$r,$now);
                        ++$r['early'];
                    }
                    $r['wake']=min($r['due'],$this->addTime($now,self::CHUNK));
                    $this->state['records'][$this->recordKey]=$r;
                }
                if (!$this->saveState($now)) return $this->fail('STATE_SAVE_FAILED');
                return $this->waitFor($notBefore,$now);
            }
            if ($r['phase']==='RETRY') {
                if ($r['retries']>=self::MAX_RETRIES) return $this->stop('RETRY_BUDGET_EXHAUSTED',$r,$now,$budget);
                ++$r['retries'];
            }
            // Commit a tombstone BEFORE the bounded HTTP sequence. Crash,
            // network ambiguity or duplicate call cannot replay the form.
            $this->state['records'][$this->recordKey]=$this->stopRecord($r,$this->addTime($now,self::TOMBSTONE));
            if (!$this->saveState($now)) return $this->fail('STATE_SAVE_FAILED');
            if ($r['phase']==='COUNTDOWN') return $this->resumeCountdown($share,$r);
            return $this->startFlow($share,$r);
        } finally { flock($lock,LOCK_UN); fclose($lock); }
    }
    private function currentTime() {
        $now=$this->now();
        if ($this->addTime($now,self::BUDGET+self::TOMBSTONE)===false || $now<$this->state['last']) throw new Exception('CLOCK_INVALID');
        return $now;
    }
    private function startFlow($share,$rec) {
        $r=$this->request($share['url']); $now=$this->currentTime();
        $d=$this->classify($r,false,false,$now);
        if ($d[0]!=='OK') return $this->scheduleRetry($d,$rec,$now);
        $af=$this->affiliateInit($r['body'],$share);
        if ($af==='AF_INIT_OTHER' || !empty($r['cookie'])) return $this->stop('SESSION_UNCONFIRMED',$rec,$now);
        if ($af==='AF_INIT_MATCH') {
            $this->affiliateCookie=$share['af']; $this->fallbackAttempted=true;
            $r=$this->request($share['url']); $now=$this->currentTime();
            $d=$this->classify($r,false,true,$now);
            if ($d[0]!=='OK') return $this->scheduleRetry($d,$rec,$now);
            if ($this->affiliateInit($r['body'],$share)!==false || !empty($r['cookie'])) return $this->stop('AF_RELOAD_UNCONFIRMED',$rec,$now);
        }
        if ($share['af']!==null && $af!=='AF_INIT_MATCH') return $this->stop('AF_UNCONFIRMED',$rec,$now);
        $plan=$this->countdown($r['body'],$share['url']);
        if (!$plan || !preg_match('/\ACOUNTDOWN_S([1-9][0-9]{0,4})\z/D',$plan['code'],$m) || !$this->exactCountdownForm($r['body'],$share)) return $this->stop('COUNTDOWN_FORM_UNCONFIRMED',$rec,$now);
        $meta=$plan['meta'];
        if (!$meta || $this->filename($meta['name'])===false || !$this->positiveSize($meta['size'])) return $this->stop('METADATA_UNCONFIRMED',$rec,$now);
        if (!in_array($this->tlsMode,array('DEFAULT','R46'),true)) return $this->stop('TLS_UNCONFIRMED',$rec,$now);
        $due=$this->addTime($now,(int)$m[1]+1); $budget=$this->addTime($rec['start'],self::BUDGET);
        if ($due===false || $due>=$budget) return $this->stop('COUNTDOWN_BUDGET_EXHAUSTED',$rec,$now,$budget);
        $rec['phase']='COUNTDOWN'; $rec['due']=$due; $rec['expires']=min($budget,$this->addTime($due,self::TOMBSTONE)); $rec['early']=0;
        $rec['wake']=min($due,$this->addTime($now,self::CHUNK)); $rec['name']=$meta['name']; $rec['tls']=$this->tlsMode; $rec['af']=$share['af']!==null;
        $this->state['records'][$this->recordKey]=$rec;
        if (!$this->saveState($now)) return $this->fail('STATE_SAVE_FAILED');
        $this->stage('WAIT_COUNTDOWN'); return $this->waitFor($due,$now);
    }
    private function resumeCountdown($share,$rec) {
        $now=$this->currentTime();
        if ($rec['af']!==($share['af']!==null) || $now<$rec['due'] || $now>=$rec['expires']) return $this->stop('STATE_MISMATCH',$rec,$now);
        $this->tlsMode=$rec['tls']; $this->fallbackAttempted=true;
        if ($this->tlsMode==='R46') {
            $this->caFile=$this->prepareRootCa();
            if ($this->caFile===false) { $this->caFile=null; return $this->stop('TLS_CA_FILE_FAILED',$rec,$now); }
        }
        $this->affiliateCookie=$rec['af']?$share['af']:null;
        $this->continuationPost='https://1fichier.com/?'.$share['id'];
        $this->stage('WAIT_REENTRY');
        $r=$this->request($this->continuationPost,array()); $now=$this->currentTime();
        $d=$this->classify($r,true,$rec['af'],$now);
        if ($d[0]!=='OK') return $this->scheduleRetry($d,$rec,$now);
        if (!empty($r['cookie']) || $this->countdown($r['body'],$share['url'])!==false) return $this->stop('POST_SESSION_OR_COUNTDOWN',$rec,$now);
        $clean=$this->markup($r['body']); $links=array();
        if (is_string($clean) && preg_match_all('~<a\b([^>]*)>(.*?)</a\s*>~is',$clean,$anchors,PREG_SET_ORDER)) foreach ($anchors as $anchor) {
            if ($this->visible($anchor[2])!=='Start your download') continue;
            $a=$this->attrs($anchor[1]);
            if (!$a || !isset($a['href']) || array_diff(array_keys($a),array('href','class','style','id','title'))) return $this->stop('POST_LINK_UNCONFIRMED',$rec,$now);
            $link=$this->direct($a['href']); if ($link===false) return $this->stop('POST_LINK_UNCONFIRMED',$rec,$now);
            $links[]=$link;
        }
        if (count($links)!==1) return $this->stop('POST_LINK_UNCONFIRMED',$rec,$now);
        if (!$this->resolve(parse_url($links[0],PHP_URL_HOST))) return $this->stop('DIRECT_DNS_OR_ADDRESS_REJECTED',$rec,$now);
        $now=$this->currentTime();
        $this->state['cooldown']=max($this->state['cooldown'],$this->addTime($now,self::SPACING));
        $this->state['records'][$this->recordKey]=$this->stopRecord($rec,$this->addTime($now,self::TOMBSTONE));
        if (!$this->saveState($now)) return $this->fail('STATE_SAVE_FAILED');
        $this->stage('HANDOFF_READY'); return $this->handoff($links[0],$rec['name']);
    }
}
