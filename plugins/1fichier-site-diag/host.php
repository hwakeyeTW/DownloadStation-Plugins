<?php
/** M0 A2, diagnostic only; independent PHP 5.6 implementation. */
class Syno1FichierSiteDiag
{
    const MARKER = 'https://raw.githubusercontent.com/hwakeyeTW/DownloadStation-Plugins/f6beec39ac2f2ecf4ad8d821268a1d8f340e0006/LICENSE';
    const MAX_BODY = 524288;
    private $url;
    private $hostInfo;
    private $trace = array('MODULE_LOADED');
    private $curl = null;
    private $cookieSeen = false;
    public function __construct($Url, $Username, $Password, $HostInfo) {
        $this->url=$Url; $this->hostInfo=$HostInfo;
    }
    private function key($k,$fallback) { return defined($k)?constant($k):$fallback; }
    public function Verify($ClearCookie=true) { return $this->key('USER_IS_FREE',5); }
    private function stage($s) {
        if (preg_match('/\A[A-Z0-9_]{1,64}\z/D',$s) && count($this->trace)<24) {
            $this->trace[]=$s; $this->diagnostic($s);
        }
    }
    protected function diagnostic($s) { @error_log('1fichier M0 A2: '.$s); }
    private function handoff($url,$name) {
        $r=array($this->key('DOWNLOAD_URL','downloadurl')=>$url,
            $this->key('DOWNLOAD_FILENAME','filename')=>$name,
            $this->key('DOWNLOAD_ISPARALLELDOWNLOAD','isparalleldownload')=>0);
        if (defined('INFO_NAME') && is_array($this->hostInfo) && isset($this->hostInfo[constant('INFO_NAME')]))
            $r[constant('INFO_NAME')]=$this->hostInfo[constant('INFO_NAME')];
        return $r;
    }
    private function report($s) {
        $this->stage($s);
        return $this->handoff(self::MARKER,'A2-DIAG-'.implode('-',array_slice($this->trace,-5)).'.txt');
    }
    private function share($url) {
        if (!is_string($url) || !preg_match('~\Ahttps://1fichier\.com/\?([a-zA-Z0-9]{6,64})(?:&af=([0-9]{1,20}))?\z~D',$url,$m)) return false;
        return array('id'=>$m[1],'url'=>$url);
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
    private function blocked($html) {
        $body=$this->markup($html); $text=$this->visible($body);
        if (preg_match('~(?:g-recaptcha|h-captcha|cf-turnstile|name\s*=\s*["\']?(?:captcha|g-recaptcha-response)|captcha\s+required|verify (?:that )?you are human)~i',$body)) return 'CAPTCHA_REQUIRED';
        if (preg_match('~(?:type\s*=\s*["\']?password\b|file is password protected|password required|access to this file has been restricted|only (?:registered|premium) (?:users|members)|not possible to free unregistered users|file is private)~i',$body)) return 'ACCESS_RESTRICTED';
        if (preg_match('~(?:file not found|bad link|fichier introuvable)~i',$text)) return 'FILE_NOT_FOUND';
        if (preg_match('~(?:you must wait(?:\s+(?:at least|up to))?|vous devez attendre encore)\s+(\d{1,6})\s*(minutes?|seconds?|secondes?)\b~i',$text,$m)) {
            $n=(int)$m[1]*(strtolower(substr($m[2],0,3))==='min'?60:1);
            if ($n>0) return 'WAIT_REQUIRED_S'.$n;
        }
        if (preg_match('~\bvar\s+count\s*=\s*(\d{1,6})\s*;~i',$html,$m) && (int)$m[1]>0) return 'WAIT_REQUIRED_S'.(int)$m[1];
        if (preg_match('~(?:IP Locked|daily (?:download|traffic) limit|download quota|too many (?:requests|connections)|you (?:can download only|can only download) one file at a time|you must wait for another download|must wait between downloads|already downloading|please wait a few seconds|trop de connexions|veuillez patienter)~i',$text)) return 'RATE_LIMIT_OR_WAIT';
        return false;
    }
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
    private function form($html,$url,$phase) {
        $html=$this->markup($html);
        if (!preg_match_all('~<form\b([^>]*)>(.*?)</form\s*>~is',$html,$forms,PREG_SET_ORDER)) return false;
        $found=array();
        foreach ($forms as $f) {
            $a=$this->attrs($f[1]); if ($a===false || !isset($a['method']) || strtolower($a['method'])!=='post') continue;
            $action=isset($a['action'])?$a['action']:'';
            if (!in_array($action,array('',$url,substr($url,strlen('https://1fichier.com')),substr($url,strlen('https://1fichier.com/'))),true)) continue;
            if (isset($a['onsubmit']) || (isset($a['enctype']) && strtolower($a['enctype'])!=='application/x-www-form-urlencoded')) continue;
            if (preg_match('~<(?:select|textarea|iframe|form)\b~i',$f[2])) continue;
            $fields=array(); $submit=false; $valid=true;
            preg_match_all('~<input\b([^>]*)>|<button\b([^>]*)>(.*?)</button\s*>~is',$f[2],$controls,PREG_SET_ORDER);
            foreach ($controls as $c) {
                $isButton=isset($c[3]); $x=$this->attrs($isButton?$c[2]:$c[1]);
                if ($x===false || isset($x['form']) || isset($x['formaction']) || isset($x['formmethod']) || isset($x['formenctype']) || isset($x['onclick'])) { $valid=false; break; }
                if (isset($x['disabled'])) continue;
                $type=isset($x['type'])?strtolower($x['type']):($isButton?'submit':'text');
                $name=isset($x['name'])?$x['name']:''; $value=isset($x['value'])?$x['value']:'';
                if ($type==='submit') {
                    $label=$isButton?$this->visible($c[3]):$value;
                    if (!in_array(strtolower($label),array('download','free download','show the download link','telecharger','télécharger'),true)) { $valid=false; break; }
                    if ($submit || ($name!=='' && $name!=='submit')) { $valid=false; break; }
                    $submit=true;
                    if ($name==='submit') { if ($value==='') { $valid=false; break; } $fields[$name]=$value; }
                } elseif ($type==='hidden' && in_array($name,array('adz','t'),true) && preg_match('/\A[A-Za-z0-9._-]{0,256}\z/D',$value) && !isset($fields[$name])) {
                    $fields[$name]=$value;
                } elseif ($type==='checkbox' && $name==='save' && !isset($x['checked'])) {
                    continue;
                } else { $valid=false; break; }
            }
            // No guessing of hidden fields or submit controls, even for historic empty POST.
            if ($valid && $submit && ($phase===0 || isset($fields['t']))) $found[]=$fields;
        }
        return count($found)===1?$found[0]:false;
    }
    private function metadata($html) {
        $name=false; $size=false;
        if (preg_match_all('~<tr\b[^>]*>\s*<t[dh]\b[^>]*>(.*?)</t[dh]>\s*<t[dh]\b[^>]*>(.*?)</t[dh]>~is',$this->markup($html),$rows,PREG_SET_ORDER)) {
            foreach ($rows as $row) {
                $k=strtolower(trim($this->visible($row[1]),' :')); $v=$this->visible($row[2]);
                if (in_array($k,array('filename','file name','nom du fichier','name'),true)) $name=$this->filename(trim($this->decode(strip_tags($row[2]))));
                if (in_array($k,array('size','file size','taille'),true) && preg_match('/\A[0-9][0-9., ]*(?:\s*(?:bytes?|[kmgti]b|[kmgti]o|[kmgti]ib|octets?))?\z/iD',$v)) $size=$v;
            }
        }
        return array('name'=>$name,'size'=>$size);
    }
    private function linkMetadata($body,$share) {
        $row=explode(';',trim($body));
        if (count($row)<3 || count($row)>4 || !in_array($row[0],array($share['id'],$share['url'],'https://1fichier.com/?'.$share['id']),true)) return false;
        if (isset($row[3]) && !in_array(strtoupper(trim($row[3])),array('','OK','PUBLIC','AVAILABLE'),true)) return false;
        $name=$this->filename($this->decode($row[1]));
        return $name!==false && preg_match('/\A[0-9]{1,20}\z/D',$row[2])?array('name'=>$name,'size'=>$row[2]):false;
    }
    private function link($html) {
        $html=$this->markup($html); $links=array(); $unknown=false;
        if (preg_match_all('~<a\b([^>]*)>(.*?)</a\s*>~is',$html,$a,PREG_SET_ORDER)) foreach ($a as $v) {
            $x=$this->attrs($v[1]); if ($x===false || !isset($x['href'])) continue;
            if (!preg_match('/\A(?:click here to download|download|download the file|télécharger(?: le fichier)?)\z/i',$this->visible($v[2]))) continue;
            $d=$this->direct($x['href']);
            if ($d!==false) $links[$d]=true;
            elseif (strtolower($this->visible($v[2]))!=='download' || preg_match('~^https?://~i',$x['href'])) $unknown=true;
        }
        return count($links)===1&&!$unknown?key($links):($unknown||count($links)>1?null:false);
    }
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
    protected function request($url,$post=null,$metadata=false) {
        if (!function_exists('curl_init') || !defined('CURLOPT_RESOLVE')) return array('error'=>'CURL_UNAVAILABLE');
        if (!$this->share($url) && !($metadata && $url==='https://1fichier.com/check_links.pl')) return array('error'=>'URL_REJECTED');
        $ip=$this->resolve('1fichier.com'); if (!$ip) return array('error'=>'DNS_OR_ADDRESS_REJECTED');
        if ($this->curl===null) { $this->curl=curl_init(); if (!$this->curl) { $this->curl=null; return array('error'=>'CURL_UNAVAILABLE'); } }
        $body=''; $headers=array(); $tooLarge=false; $notPage=false; $cookie=false;
        $opts=array(CURLOPT_URL=>$url,CURLOPT_RESOLVE=>array('1fichier.com:443:'.$ip),CURLOPT_PROXY=>'',
            CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_FOLLOWLOCATION=>false,
            CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>15,CURLOPT_USERAGENT=>defined('DOWNLOAD_STATION_USER_AGENT')?constant('DOWNLOAD_STATION_USER_AGENT'):'Mozilla/5.0 (compatible; SynologyDownloadStation-M0)',
            CURLOPT_HTTPHEADER=>array('Accept: text/html,application/xhtml+xml,text/plain','Accept-Language: en'),CURLOPT_COOKIEFILE=>'',CURLOPT_POST=>$post!==null,
            CURLOPT_HEADERFUNCTION=>function($ch,$line) use (&$headers,&$cookie) {
                if (preg_match('~^HTTP/\S+\s+\d+~i',$line)) $headers=array();
                elseif (strpos($line,':')!==false) { list($k,$v)=explode(':',$line,2); $k=strtolower(trim($k)); $headers[$k]=trim($v); if ($k==='set-cookie') $cookie=true; }
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION=>function($ch,$chunk) use (&$body,&$headers,&$tooLarge,&$notPage,$metadata) {
                $ct=isset($headers['content-type'])?strtolower($headers['content-type']):'';
                if (isset($headers['content-disposition']) || ($ct!=='' && strpos($ct,'text/html')!==0 && strpos($ct,'application/xhtml+xml')!==0 && !($metadata&&strpos($ct,'text/plain')===0))) { $notPage=true; return 0; }
                if (strlen($body)+strlen($chunk)>self::MAX_BODY) { $tooLarge=true; return 0; }
                $body.=$chunk; return strlen($chunk);
            });
        if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTPS')) $opts[CURLOPT_PROTOCOLS]=CURLPROTO_HTTPS;
        if ($post!==null) { $opts[CURLOPT_POSTFIELDS]=http_build_query($post,'','&'); $opts[CURLOPT_REFERER]=$this->url; }
        else { $opts[CURLOPT_HTTPGET]=true; }
        if (!curl_setopt_array($this->curl,$opts)) return array('error'=>'CURL_SETUP_ERROR');
        $ok=curl_exec($this->curl); $code=(int)curl_getinfo($this->curl,CURLINFO_HTTP_CODE); $errno=(int)curl_errno($this->curl);
        // Known error/redirect status remains meaningful if the body was deliberately stopped.
        $knownStatus=($code>=300&&$code<400)||in_array($code,array(401,403,404,410,429,503),true);
        if ($tooLarge && !$knownStatus) return array('error'=>'PAGE_TOO_LARGE');
        if ($notPage && !$knownStatus) return array('error'=>'NON_HTML_RESPONSE');
        if ($ok===false && !(($notPage||$tooLarge)&&$knownStatus)) return array('error'=>'CURL_ERRNO_'.$errno);
        return array('code'=>$code,'body'=>$body,'location'=>isset($headers['location'])?$headers['location']:'','retry'=>isset($headers['retry-after'])?$headers['retry-after']:'','cookie'=>$cookie);
    }
    private function status($r) {
        if (isset($r['error'])) return $r['error'];
        $this->stage('HTTP_'.(int)$r['code']);
        if (!empty($r['cookie']) && !$this->cookieSeen) { $this->cookieSeen=true; $this->stage('SESSION_COOKIE_SEEN'); }
        if ($r['code']===429 || $r['code']===503) {
            if (isset($r['retry']) && preg_match('/\A[1-9][0-9]{0,6}\z/D',$r['retry'])) return 'WAIT_REQUIRED_S'.$r['retry'];
            return $r['code']===429?'RATE_LIMIT':'HTTP_503';
        }
        if ($r['code']===404 || $r['code']===410) return 'FILE_NOT_FOUND';
        if ($r['code']===401 || $r['code']===403) return 'ACCESS_RESTRICTED';
        if ($r['code']<200 || $r['code']>=400) return 'HTTP_FAILURE';
        if ($r['code']<300) {
            if (!preg_match('//u',$r['body'])) return 'INVALID_PAGE_ENCODING';
            return $this->blocked($r['body']);
        }
        return false;
    }
    public function GetDownloadInfo() {
        try { $r=$this->run(); } catch (Exception $e) { $r=$this->report('RUNTIME_ERROR'); }
        if ($this->curl!==null) { curl_close($this->curl); $this->curl=null; }
        return $r;
    }
    private function run() {
        $share=$this->share($this->url);
        if (!$share) return array($this->key('DOWNLOAD_ERROR','error')=>$this->key('ERR_NOT_SUPPORT_TYPE',116));
        $this->stage('URL_PARSED');
        $r=$this->request($share['url']); $err=$this->status($r); if ($err) return $this->report($err);
        if ($r['code']!==200) return $this->report('SHARE_REDIRECT_OR_UNEXPECTED_STATUS');
        $this->stage('PAGE_RECEIVED');
        $meta=$this->metadata($r['body']);
        $d=$this->link($r['body']);
        if ($d===null) return $this->report('UNKNOWN_DOWNLOAD_HOST_OR_LINK');
        $form=$d===false?$this->form($r['body'],$share['url'],0):false;
        if ($d===false && $form===false) return $this->report('UNKNOWN_FORM');
        if ($meta['name']===false || $meta['size']===false) {
            // Historical single-link checker; optional, no retries, no guessing its response.
            $m=$this->request('https://1fichier.com/check_links.pl',array('links[]'=>$share['url']),true);
            $err=$this->status($m); if ($err) return $this->report($err);
            if ($m['code']!==200 || !($meta=$this->linkMetadata($m['body'],$share))) return $this->report('UNKNOWN_METADATA');
        }
        $this->stage('METADATA_READY');
        for ($i=0;$d===false && $i<2;$i++) {
            if ($form===false) return $this->report('UNKNOWN_FORM');
            $this->stage('FORM_READY');
            $r=$this->request($share['url'],$form); $err=$this->status($r); if ($err) return $this->report($err);
            if (in_array($r['code'],array(301,302,303,307,308),true)) {
                // Never fetch the possible one-use target from PHP.
                $d=$this->direct($r['location']); if ($d===false) return $this->report('UNKNOWN_REDIRECT');
            } elseif ($r['code']===200) {
                $d=$this->link($r['body']); if ($d===null) return $this->report('UNKNOWN_DOWNLOAD_HOST_OR_LINK');
                $form=$d===false?$this->form($r['body'],$share['url'],1):false;
            } else return $this->report('UNEXPECTED_FORM_STATUS');
        }
        if ($d===false) return $this->report('NO_DIRECT_URL');
        $this->stage('DIRECT_URL_READY');
        if (!$this->resolve(parse_url($d,PHP_URL_HOST))) return $this->report('DIRECT_DNS_OR_ADDRESS_REJECTED');
        // Deliberate cookie-less native handoff trial. Success requires Owner's content check.
        // The resolver cannot control the native engine's later DNS or redirects.
        $this->stage($this->cookieSeen?'HANDOFF_WITHOUT_COOKIE_TRIAL':'NO_COOKIE_OBSERVED');
        $this->stage('HANDOFF_READY');
        return $this->handoff($d,$meta['name']);
    }
}
