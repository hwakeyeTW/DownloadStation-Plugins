<?php
/** M0 A2 R8, bounded native-wait and handoff diagnostic; independent PHP 5.6 implementation. */
class Syno1FichierSiteDiag
{
    const MARKER = 'https://raw.githubusercontent.com/hwakeyeTW/DownloadStation-Plugins/f6beec39ac2f2ecf4ad8d821268a1d8f340e0006/LICENSE';
    const MAX_BODY = 524288;
    const DIAG_UA = 'DownloadStation-Plugins/0.0.8 (Synology Download Station; 1fichier diagnostic)';
    private $url;
    private $hostInfo;
    private $trace = array('MODULE_LOADED');
    private $curl = null;
    private $cookieSeen = false;
    private $caFile = null;
    private $tlsMode = 'DEFAULT';
    private $fallbackAttempted = false;
    private $formEvidence = '';
    private $pageEvidence = '';
    private $requestEvidence = '';
    private $affiliateCookie = null;
    private $affiliateEvidence = '';
    private $continuationDir = null;
    private $continuationPost = null;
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
        $prefix='A2-DIAG-R8-TLS_'.$this->tlsMode.'-';
        if (in_array($s,array('UNKNOWN_FORM','NO_DIRECT_URL','LANGUAGE_PROBE','UA_PROBE'),true) && $this->formEvidence!=='') {
            // Bounded fixed vocabulary only. Never expose form values, field names,
            // labels, share IDs, URLs, or the page itself in the GUI marker.
            $detail=$s.'-'.$this->formEvidence;
        } else $detail=implode('-',array_slice($this->trace,-5));
        if (strpos($s,'COUNTDOWN_')===0) $detail=$s;
        if ((in_array($s,array('UNKNOWN_FORM','NO_DIRECT_URL','INVALID_PAGE_ENCODING','LANGUAGE_PROBE','UA_PROBE'),true) || strpos($s,'COUNTDOWN_')===0) && $this->pageEvidence!=='') {
            $more='-'.$this->pageEvidence;
            if (strlen($prefix.$detail.$more.'.txt')<=240) $detail.=$more;
            else $detail.='-PROFILE_TOO_LONG';
        }
        // The short request profile takes precedence over the longer page
        // profile if both cannot fit in a portable filename.
        if ($this->requestEvidence!=='') {
            $extra='-'.$this->requestEvidence;
            if (strlen($prefix.$detail.$extra.'.txt')<=240) $detail.=$extra;
            else $detail=$s.'-'.$this->requestEvidence.'-PROFILE_TOO_LONG';
        }
        // Affiliate outcome survives truncation of the longer page profile.
        if ($this->affiliateEvidence!=='') {
            $suffix='-'.$this->affiliateEvidence;
            if (strlen($prefix.$detail.$suffix.'.txt')<=240) $detail.=$suffix;
            else $detail=$s.'-'.$this->requestEvidence.$suffix.'-PROFILE_TOO_LONG';
        }
        return $this->handoff(self::MARKER,$prefix.$detail.'.txt');
    }
    private function share($url) {
        if (!is_string($url) || !preg_match('~\Ahttps://1fichier\.com/\?([a-zA-Z0-9]{6,64})(?:&af=([0-9]{1,20}))?(&lg=en)?\z~D',$url,$m)) return false;
        // Explicit English localization is a read-only diagnostic mode. No
        // automatic alternative request, new fields, or access-policy change.
        return array('id'=>$m[1],'af'=>isset($m[2])&&$m[2]!==''?$m[2]:null,'url'=>$url,'languageProbe'=>isset($m[3]) && $m[3]==='&lg=en');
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
    private function actionKind($action,$url) {
        $prefix='https://1fichier.com';
        if (in_array($action,array('',$url,substr($url,strlen($prefix)),substr($url,strlen($prefix.'/'))),true)) return 'SAME';
        // Affiliate attribution is not the file identifier. A canonical action
        // without af may identify exactly the same share. POST still uses the
        // original validated input URL, retaining the supplied af parameter.
        $canonical=preg_replace('/&af=[0-9]{1,20}\z/D','',$url);
        if ($canonical!==$url && in_array($action,array($canonical,substr($canonical,strlen($prefix)),substr($canonical,strlen($prefix.'/'))),true)) return 'NO_AF';
        // For countdown observation ONLY, allow the canonical action of the
        // explicit language probe to omit lg and/or the original af.
        $share=$this->share($url);
        if ($share && $share['languageProbe']) {
            $withoutLanguage=substr($url,0,-6);
            $withoutBoth=$prefix.'/?'.$share['id'];
            foreach (array($withoutLanguage,$withoutBoth) as $candidate) {
                if (in_array($action,array($candidate,substr($candidate,strlen($prefix)),substr($candidate,strlen($prefix.'/'))),true)) return 'NO_LG';
            }
        }
        // Further categories are observations only; none is accepted.
        if ($action==='/' || $action===$prefix.'/') return 'ROOT';
        $query=preg_replace('~\A(?:https://1fichier\.com/|/)?\?~','',$action,1,$matched);
        if ($matched && preg_match('/\A([A-Za-z0-9]{6,64})(?:&[^#]*)?\z/D',$query,$q)) {
            $share=$this->share($url);
            return $q[1]===$share['id']?'SAME_ID_PARAMS':'OTHER_ID';
        }
        if (preg_match('~\A(?:[A-Za-z][A-Za-z0-9+.-]*:|//)~',$action)) return 'ABS_OTHER';
        return 'OTHER';
    }
    private function inspectForm($f,$url,$phase) {
        $a=$this->attrs($f[1]);
        if ($a===false) return array('reason'=>'FORM_ATTR','rank'=>1);
        if (!isset($a['method'])) return array('reason'=>'METHOD_MISSING','rank'=>0);
        if (strtolower($a['method'])!=='post') return array('reason'=>'METHOD_OTHER','rank'=>0);
        $action=$this->actionKind(isset($a['action'])?$a['action']:'',$url);
        $reason=''; $fields=array(); $submit=false;
        if (!in_array($action,array('SAME','NO_AF'),true)) $reason='ACTION_'.$action;
        elseif (isset($a['onsubmit'])) $reason='FORM_JS';
        elseif (isset($a['enctype']) && strtolower($a['enctype'])!=='application/x-www-form-urlencoded') $reason='FORM_ENCTYPE';
        elseif (preg_match('~<(?:select|textarea|iframe|form)\b~i',$f[2])) $reason='NESTED_CONTROL';
        $controlCount=preg_match_all('~<input\b([^>]*)>|<button\b([^>]*)>(.*?)</button\s*>~is',$f[2],$controls,PREG_SET_ORDER);
        if ($controlCount===false) { $controlCount=0; $controls=array(); if ($reason==='') $reason='CONTROL_SCAN'; }
        // Classify the first rejection while retaining safe structural hints
        // for POST candidates, including rejected actions. No arbitrary strings
        // are returned.
        $flags=array('A'=>false,'T'=>false,'S'=>false,'K'=>false,'U'=>false,'B'=>false);
        foreach ($controls as $c) {
            $isButton=isset($c[3]); $x=$this->attrs($isButton?$c[2]:$c[1]);
            if ($isButton) $flags['B']=true;
            if ($x===false) { if ($reason==='') $reason='CONTROL_ATTR'; continue; }
            if ($reason==='' && (isset($x['form']) || isset($x['formaction']) || isset($x['formmethod']) || isset($x['formenctype']) || isset($x['onclick']))) $reason='CONTROL_OVERRIDE';
            if (isset($x['disabled'])) continue;
            $type=isset($x['type'])?strtolower($x['type']):($isButton?'submit':'text');
            $name=isset($x['name'])?$x['name']:''; $value=isset($x['value'])?$x['value']:'';
            if ($type==='hidden') {
                if ($name==='adz') $flags['A']=true;
                elseif ($name==='t') $flags['T']=true;
                else $flags['U']=true;
            } elseif ($type==='submit') $flags['S']=true;
            elseif ($type==='checkbox') $flags['K']=true;
            if ($reason!=='') continue;
            if ($type==='submit') {
                $label=$isButton?$this->visible($c[3]):$value;
                if (!in_array(strtolower($label),array('download','free download','show the download link','telecharger','télécharger'),true)) {
                    $reason=strtolower($label)==='access to download'?'LABEL_ACCESS':($label===''?'LABEL_EMPTY':'LABEL_OTHER'); continue;
                }
                if ($submit) { $reason='MULTI_SUBMIT'; continue; }
                if ($name!=='' && $name!=='submit') { $reason='SUBMIT_NAME'; continue; }
                $submit=true;
                if ($name==='submit') { if ($value==='') { $reason='SUBMIT_VALUE'; continue; } $fields[$name]=$value; }
            } elseif ($type==='hidden') {
                if (!in_array($name,array('adz','t'),true)) { $reason='HIDDEN_OTHER'; continue; }
                if (!preg_match('/\A[A-Za-z0-9._-]{0,256}\z/D',$value)) { $reason='HIDDEN_VALUE'; continue; }
                if (isset($fields[$name])) { $reason='HIDDEN_DUP'; continue; }
                $fields[$name]=$value;
            } elseif ($type==='checkbox') {
                if ($name!=='save' || isset($x['checked'])) $reason='CHECKBOX_OTHER';
            } else $reason='CONTROL_OTHER';
        }
        if ($reason==='' && !$submit) $reason='NO_SUBMIT';
        if ($reason==='' && $phase!==0 && !isset($fields['t'])) $reason='NO_T';
        if ($reason==='') $reason='OK';
        $shape=''; foreach ($flags as $k=>$v) if ($v) $shape.=$k;
        return array('reason'=>$reason.'_C'.min(99,$controlCount).'_'.($shape===''?'Z':$shape),
            'rank'=>2,'fields'=>$reason==='OK'?$fields:false,'action'=>$action);
    }
    private function form($html,$url,$phase) {
        $html=$this->markup($html);
        if (!is_string($html)) { $this->formEvidence='P'.$phase.'-SCAN_ERROR'; return false; }
        $open=preg_match_all('~<form\b~i',$html,$unused);
        $n=preg_match_all('~<form\b([^>]*)>(.*?)</form\s*>~is',$html,$forms,PREG_SET_ORDER);
        if ($open===false || $n===false) { $this->formEvidence='P'.$phase.'-SCAN_ERROR'; return false; }
        $this->formEvidence='P'.$phase.'-O'.min(99,(int)$open).'-F'.min(99,(int)$n);
        if (!$n) { $this->formEvidence.=$open?'-UNCLOSED':'-NO_FORM'; return false; }
        $found=array(); $notes=array(0=>array(),1=>array(),2=>array());
        foreach ($forms as $i=>$f) {
            $r=$this->inspectForm($f,$url,$phase);
            if (isset($r['fields']) && $r['fields']!==false) $found[]=array('fields'=>$r['fields'],'action'=>$r['action']);
            if (count($notes[$r['rank']])<3) $notes[$r['rank']][]='F'.min(99,$i+1).'_'.$r['reason'];
        }
        $notes=array_slice(array_merge($notes[2],$notes[1],$notes[0]),0,3);
        $this->formEvidence.='-V'.min(99,count($found)).'-'.implode('-',$notes);
        if (count($found)!==1) return false;
        if ($found[0]['action']==='NO_AF') $this->stage('FORM_ACTION_NO_AF');
        return $found[0]['fields'];
    }
    // Browser evidence shows a disabled dlw button, a same-share f1 form,
    // and a JavaScript ct countdown. Recognize the layout only for diagnosis.
    // Never run its scripts, remove disabled, or submit this waiting form.
    // Recognize the observed ordinary referral-cookie page without executing JS.
    // Do not infer cookies from arbitrary scripts, omit attribution, follow a
    // navigation target, or reinterpret an explicit access/wait restriction.
    private function affiliateInit($html,$share) {
        if (!$share || $share['af']===null || $share['languageProbe']) return false;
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
            !in_array($this->actionKind($a['action'],$url),array('SAME','NO_AF','NO_LG'),true)) return $other;
        if (preg_match_all('~<button\b([^>]*)>(.*?)</button\s*>~is',$inner,$buttons,PREG_SET_ORDER)!==1) return $other;
        $button=$this->attrs($buttons[0][1]);
        if ($button===false || !isset($button['id'],$button['disabled']) || $button['id']!=='dlw' || strtolower($this->visible($buttons[0][2]))!=='free download') return $other;
        // Scope these new metadata hints to this recognized form only. They
        // are not used to authorize a POST or a native handoff in R4.
        $meta=array('name'=>false,'size'=>false); $counts=array('tier-name'=>0,'tier-feat'=>0);
        if (preg_match_all('~<span\b([^>]*)>(.*?)</span\s*>~is',$inner,$spans,PREG_SET_ORDER)) foreach ($spans as $span) {
            $x=$this->attrs($span[1]);
            if ($x===false || !isset($x['class']) || !isset($counts[$x['class']])) continue;
            ++$counts[$x['class']];
            if ($x['class']==='tier-name') $meta['name']=$this->filename(trim($this->decode(strip_tags($span[2]))));
            elseif (preg_match('/\A[0-9][0-9., ]*\s*(?:bytes?|[kmgti]b|[kmgti]ib)\z/iD',$this->visible($span[2]))) $meta['size']=$this->visible($span[2]);
        }
        if ($counts['tier-name']!==1) $meta['name']=false;
        if ($counts['tier-feat']!==1) $meta['size']=false;
        return array('code'=>'COUNTDOWN_S'.$timer,'meta'=>$meta);
    }
    private function stopCountdown($r,$url,$phase) {
        $countdown=$this->countdown($r['body'],$url);
        if ($countdown===false) return false;
        $this->pageEvidence=$this->pageProfile($r,$countdown['meta']);
        return $this->report($countdown['code'].'_P'.$phase);
    }
    // Read-only page profile for a missing/unscannable form. Only fixed codes
    // and bounded counts leave this method; no literal page text, title, URL,
    // header value, credential, or file metadata is included.
    private function pageCount($body,$tag) {
        $n=preg_match_all('~<'.$tag.'\b~i',$body,$unused);
        return $n===false?'X':(string)min(99,$n);
    }
    private function pageProfile($r,$meta=false) {
        $body=isset($r['body'])&&is_string($r['body'])?$r['body']:'';
        $ct=isset($r['content_type'])&&is_string($r['content_type'])?strtolower(trim(strtok($r['content_type'],';'))):'';
        $ce=isset($r['content_encoding'])&&is_string($r['content_encoding'])?strtolower(trim($r['content_encoding'])):'';
        $cts=array(''=>'NONE','text/html'=>'HTML','application/xhtml+xml'=>'XHTML','text/plain'=>'TEXT','application/json'=>'JSON');
        $ces=array(''=>'NONE','identity'=>'IDENTITY','gzip'=>'GZIP','deflate'=>'DEFLATE','br'=>'BR','zstd'=>'ZSTD');
        $utf8=preg_match('//u',$body)===1;
        $clean=$utf8?$this->markup($body):null;
        $vis=is_string($clean)?$this->visible($clean):null;
        $v=is_string($vis)?(string)strlen($vis):'X';
        if (!$utf8) $kind='NON_UTF8';
        elseif ($body==='') $kind='EMPTY';
        elseif (trim($body)==='') $kind='SPACE';
        elseif (preg_match('~<(?:!doctype|html|head|body|div|p|script|title|a|form|meta|input|button|iframe|table|span)\b~i',$body)) $kind='HTML';
        elseif (preg_match('~\A\s*[\[{]~',$body)) $kind='JSONLIKE';
        else $kind='TEXTLIKE';
        $text=is_string($vis)?$vis:'';
        // Fixed hints, not determinations of a service restriction. Do not
        // submit unknown requests or execute any script based on these cues.
        $hints=array(
            'C'=>preg_match('~(?:cf-chl-|challenge-platform|cf-turnstile|g-recaptcha|h-captcha|captcha|verify (?:that )?you are human|checking your browser|just a moment)~i',$body),
            'R'=>preg_match('~(?:unusual usage detected|vpn/proxy/datacenter|vpn detected|cdn credits needed|must have cdn|professional equipment|access (?:denied|restricted)|not allowed|only (?:registered|premium) users|forbidden)~i',$text),
            'W'=>preg_match('~(?:\bwait(?:ing)?\b|\battendre\b|\bpatiente[rz]\b|\bquota\b|too many|rate.limit)~i',$text),
            'J'=>preg_match('~(?:enable javascript|javascript (?:is )?required|javascript disabled|activer javascript)~i',$text),
            'L'=>preg_match('~(?:\b(?:login|log in|sign in|connexion|register|registration|inscription)\b)~i',$text),
            'E'=>preg_match('~(?:not found|bad link|introuvable|maintenance|unavailable|\berror\b|\berreur\b|file (?:has been )?removed|no longer available)~i',$text),
            'D'=>preg_match('~(?:\bdownload\b|télécharger|telecharger|téléchargement)~i',$text),
            'S'=>preg_match('~(?:1fichier|desfichiers)~i',$text),
            'M'=>preg_match('~<meta\b[^>]*http-equiv\s*=\s*["\']?refresh\b~i',$body),
            'N'=>preg_match('~(?:window\s*\.\s*location|location\s*\.\s*(?:href|replace|assign)|document\s*\.\s*(?:write|createElement)\s*\(|&lt;form\b|\\\\u003cform\b)~i',$body)
        );
        $flags=''; foreach ($hints as $k=>$hit) if ($hit===1) $flags.=$k;
        $m='M'.(is_array($meta)&&isset($meta['name'])&&$meta['name']!==false?'1':'0').(is_array($meta)&&isset($meta['size'])&&$meta['size']!==false?'1':'0');
        // libcurl's transfer byte count can differ from the decoded body.
        // Export only bounded integer counts; never emit raw headers.
        $rx='X'; $cl='X';
        if (isset($r['received_bytes']) && (is_int($r['received_bytes'])||is_float($r['received_bytes'])) && $r['received_bytes']>=0 && $r['received_bytes']<=9999999) $rx=(string)(int)$r['received_bytes'];
        if (isset($r['content_length']) && is_string($r['content_length']) && preg_match('/\A[0-9]{1,7}\z/D',$r['content_length'])) $cl=(string)(int)$r['content_length'];
        return 'HTTP_'.(isset($r['code'])?(int)$r['code']:0).'-B'.strlen($body).'-V'.$v.'-RX'.$rx.'-CL'.$cl.'-CT_'.(isset($cts[$ct])?$cts[$ct]:'OTHER').'-ENC_'.(isset($ces[$ce])?$ces[$ce]:'OTHER').
            '-K_'.$kind.'-RF'.$this->pageCount($body,'form').'-A'.$this->pageCount($body,'a').'-S'.$this->pageCount($body,'script').
            '-I'.$this->pageCount($body,'input').'-BT'.$this->pageCount($body,'button').'-IF'.$this->pageCount($body,'iframe').
            '-'.$m.'-H_'.($flags===''?'NONE':$flags);
    }
    private function captureFormPage($r,$meta=false) {
        $this->pageEvidence=preg_match('/-(?:NO_FORM|UNCLOSED|SCAN_ERROR)\z/D',$this->formEvidence)?$this->pageProfile($r,$meta):'';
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
    // A truthful product identity for this one read-only compatibility probe.
    // Never present it as a modern browser or replay a restriction response.
    protected function userAgent() { return self::DIAG_UA; }
    protected function readOnlyProbe() { return true; }
    // Historical regression subclasses disable this new production path.
    protected function continuationEnabled() { return true; }
    protected function waitDirectory() { return '/tmp/ds-1fichier-site-diag-r8'; }
    protected function now() { return time(); }
    protected function configuredAgentKind($value) {
        if ($value===null) return 'NONE';
        if (!is_string($value) || $value==='') return 'UNKNOWN';
        if ($value==='Mozilla/4.0 (compatible; MSIE 6.1; Windows XP)') return 'IE61';
        if (preg_match('~(?:\bMSIE\s+[0-9.]+|\bWindows XP\b|\bWindows NT 5\.1\b)~i',$value)) return 'LEGACY';
        return 'OTHER';
    }
    // Header-out is optional on old PHP/cURL. Inspect the outgoing request in
    // memory; never print, log, persist or include the raw headers in a result.
    protected function inspectRequest($url,$post,$effective,$header,$ua,$uaSource) {
        $e=is_string($effective)&&$effective!==''?($effective===$url?'1':'0'):'X';
        $q='X'; $h='X'; $u='X'; $cookie='X'; $afProof='X';
        if (is_string($header) && $header!=='' && strlen($header)<=32768) {
            $lines=preg_split('/\r?\n/',$header);
            if (preg_match('~\A([A-Z]+) ([^\s]+) HTTP/[0-9.]+\z~D',$lines[0],$m)) {
                $target=substr($url,strlen('https://1fichier.com'));
                $q=$m[1]===($post?'POST':'GET')&&$m[2]===$target?'1':'0';
                $hosts=array(); $agents=array(); $cookie='0'; $afValues=array();
                foreach (array_slice($lines,1) as $line) {
                    if ($line==='') break;
                    if (preg_match('/\AHost:[ \t]*(.*)\z/iD',$line,$v)) $hosts[]=trim($v[1]);
                    elseif (preg_match('/\AUser-Agent:[ \t]*(.*)\z/iD',$line,$v)) $agents[]=trim($v[1]);
                    elseif (preg_match('/\ACookie:[ \t]*(.*)\z/iD',$line,$v)) {
                        $cookie='1';
                        if ($this->affiliateCookie!==null) foreach (explode(';',$v[1]) as $part) {
                            if (preg_match('/\AAF=(.*)\z/D',trim($part),$cv)) $afValues[]=$cv[1];
                        }
                    }
                }
                if ($this->affiliateCookie!==null) $afProof=count($afValues)===1&&$afValues[0]===$this->affiliateCookie?'1':'0';
                if (count($hosts)) $h=count($hosts)===1&&in_array(strtolower($hosts[0]),array('1fichier.com','1fichier.com:443'),true)?'1':'0';
                if (count($agents)) $u=count($agents)===1&&$agents[0]===$ua?($uaSource==='PLUGIN'?'PLUGIN':($uaSource==='DS'?'DS':'FB')):'OTHER';
            }
        }
        return array('code'=>'E'.$e.'-Q'.$q.'-H'.$h.'-UA_'.$u.'-CK'.$cookie,
            'mismatch'=>$e==='0'||$q==='0'||$h==='0','affiliate_cookie_proof'=>$afProof);
    }
    // A share identifier or the language-menu link may establish a response
    // association. These are hints, not authentication or access decisions.
    private function responseIdentity($html,$share) {
        $id=$share['id'];
        $present=preg_match('~(?<![A-Za-z0-9])'.preg_quote($id,'~').'(?![A-Za-z0-9])~',$html)===1?'1':'0';
        $same=false; $other=false;
        $clean=$this->markup($html);
        if (is_string($clean) && preg_match_all('~<option\b([^>]*)>~i',$clean,$opts,PREG_SET_ORDER)) foreach ($opts as $opt) {
            $a=$this->attrs($opt[1]);
            if ($a===false || !isset($a['value'])) continue;
            if (preg_match('~\A(?:https://1fichier\.com/|/)?\?([A-Za-z0-9]{6,64})&lg=(?:en|fr)\z~D',$a['value'],$m)) {
                if ($m[1]===$id) $same=true; else $other=true;
            }
        }
        return 'ID'.$present.'-LG_'.($same?($other?'M':'S'):($other?'O':'N'));
    }
    private function recordRequest($r,$share) {
        // Only accept this fixed vocabulary, including from test transports.
        $wire=isset($r['request_evidence'])&&is_string($r['request_evidence'])&&preg_match('/\AE[10X]-Q[10X]-H[10X]-UA_(?:DS|FB|PLUGIN|OTHER|X)-CK[10X]\z/D',$r['request_evidence'])?$r['request_evidence']:'EX-QX-HX-UA_X-CKX';
        $this->requestEvidence=$wire.'-SC'.(!empty($r['cookie'])?'1':'0').'-'.$this->responseIdentity($r['body'],$share).'-LP'.($share['languageProbe']?'1':'0').'-DUA_'.$this->configuredAgentKind(defined('DOWNLOAD_STATION_USER_AGENT')?constant('DOWNLOAD_STATION_USER_AGENT'):null);
        return !empty($r['request_mismatch']);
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
        if (!$metadata && $post===array() && $this->continuationPost!==null && $url===$this->continuationPost && $share && $share['af']===null && !$share['languageProbe']) return 'AF='.$this->affiliateCookie;
        if ($post!==null || $metadata || $url!==$this->url || !$share || $share['af']!==$this->affiliateCookie || $share['languageProbe']) return false;
        return 'AF='.$this->affiliateCookie;
    }
    protected function requestOnce($url,$post=null,$metadata=false,$caFile=null) {
        if (!function_exists('curl_init') || !defined('CURLOPT_RESOLVE')) return array('error'=>'CURL_UNAVAILABLE');
        if (!$this->share($url) && !($metadata && $url==='https://1fichier.com/check_links.pl')) return array('error'=>'URL_REJECTED');
        $ip=$this->resolve('1fichier.com'); if (!$ip) return array('error'=>'DNS_OR_ADDRESS_REJECTED');
        if ($this->curl===null) { $this->curl=curl_init(); if (!$this->curl) { $this->curl=null; return array('error'=>'CURL_UNAVAILABLE'); } }
        $body=''; $headers=array(); $tooLarge=false; $notPage=false; $cookie=false;
        $opts=array(CURLOPT_URL=>$url,CURLOPT_RESOLVE=>array('1fichier.com:443:'.$ip),CURLOPT_PROXY=>'',
            CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_FOLLOWLOCATION=>false,
            CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>15,CURLOPT_USERAGENT=>$this->userAgent(),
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
        // Known error/redirect status remains meaningful if the body was deliberately stopped.
        $knownStatus=($code>=300&&$code<400)||in_array($code,array(401,403,404,410,429,503),true);
        if ($tooLarge && !$knownStatus) return array('error'=>'PAGE_TOO_LARGE');
        if ($notPage && !$knownStatus) return array('error'=>'NON_HTML_RESPONSE');
        if ($ok===false && !(($notPage||$tooLarge)&&$knownStatus)) {
            $r=array('error'=>'CURL_ERRNO_'.$errno,'http'=>$code);
            if ($errno===60 && defined('CURLINFO_SSL_VERIFYRESULT')) {
                $v=curl_getinfo($this->curl,CURLINFO_SSL_VERIFYRESULT);
                if (is_int($v)) $r['verify']=$v;
            }
            return $r;
        }
        $r=array('code'=>$code,'body'=>$body,'location'=>isset($headers['location'])?$headers['location']:'','retry'=>isset($headers['retry-after'])?$headers['retry-after']:'','cookie'=>$cookie,
            'content_type'=>isset($headers['content-type'])?$headers['content-type']:'','content_encoding'=>isset($headers['content-encoding'])?$headers['content-encoding']:'',
            'received_bytes'=>defined('CURLINFO_SIZE_DOWNLOAD')?curl_getinfo($this->curl,CURLINFO_SIZE_DOWNLOAD):null,
            'content_length'=>isset($headers['content-length'])?$headers['content-length']:'');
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
            if (!preg_match('//u',$r['body'])) { $this->pageEvidence=$this->pageProfile($r); return 'INVALID_PAGE_ENCODING'; }
            return $this->blocked($r['body']);
        }
        return false;
    }
    public function GetDownloadInfo() {
        $this->trace=array('MODULE_LOADED'); $this->cookieSeen=false;
        $this->tlsMode='DEFAULT'; $this->fallbackAttempted=false;
        $this->formEvidence=''; $this->pageEvidence=''; $this->requestEvidence=''; $this->affiliateEvidence='';
        try {
            try {
                $share=$this->share($this->url);
                if ($share && !$share['languageProbe'] && $this->readOnlyProbe() && $this->continuationEnabled()) return $this->withWaitState($share);
                return $this->run();
            } catch (Exception $e) { return $this->report('RUNTIME_ERROR'); }
        } finally {
            $this->closeTransport();
            if ($this->caFile!==null) { @unlink($this->caFile); $this->caFile=null; }
            $this->affiliateCookie=null; $this->continuationPost=null; $this->continuationDir=null;
        }
    }
    // M0 only: a single outstanding diagnostic task, not a general scheduler.
    // A private record survives DSM's native requery without storing a cookie jar,
    // download ticket, raw HTML or raw URL. The exact input hash binds reentry.
    private function withWaitState($share) {
        $dir=$this->waitDirectory();
        if (!is_dir($dir)) @mkdir($dir,0700);
        clearstatcache(true,$dir);
        if (is_link($dir) || !is_dir($dir) || (fileperms($dir)&0777)!==0700 ||
            (function_exists('posix_geteuid') && fileowner($dir)!==posix_geteuid())) return $this->report('WAIT_STATE_DIRECTORY');
        $lockPath=$dir.'/.lock';
        if (is_link($lockPath) || (file_exists($lockPath) && !is_file($lockPath))) return $this->report('WAIT_STATE_LOCK');
        $old=umask(0077); $lock=@fopen($lockPath,'c+'); umask($old);
        if (!$lock) return $this->report('WAIT_STATE_LOCK');
        if (!flock($lock,LOCK_EX|LOCK_NB)) { fclose($lock); return $this->report('WAIT_STATE_BUSY'); }
        try {
            $this->continuationDir=$dir;
            $path=$dir.'/pending.json'; clearstatcache(true,$path);
            if (is_link($path)) return $this->report('WAIT_STATE_INVALID');
            if (!file_exists($path)) return $this->run();
            if (!is_file($path) || (fileperms($path)&0777)!==0600 || filesize($path)>2048) return $this->report('WAIT_STATE_INVALID');
            $s=json_decode(@file_get_contents($path),true);
            if (!$this->validState($s)) return $this->report('WAIT_STATE_INVALID');
            $now=$this->now();
            if ($now>$s['expires']) {
                if (!@unlink($path)) return $this->report('WAIT_STATE_INVALID');
                return $this->report('WAIT_STATE_EXPIRED');
            }
            if ($s['key']!==hash('sha256',$share['url'])) return $this->report('WAIT_OTHER_TASK');
            if ($s['phase']==='SPENT') return $this->report('WAIT_ALREADY_CONSUMED');
            if ($now<$s['start']) return $this->report('WAIT_CLOCK_CHANGED');
            if ($now<$s['due']) {
                if ($s['early']>=3) { $s['phase']='SPENT'; $s['name']='spent'; if (!$this->saveWait($s)) return $this->report('WAIT_STATE_SAVE'); return $this->report('WAIT_EARLY_LIMIT'); }
                ++$s['early']; if (!$this->saveWait($s)) return $this->report('WAIT_STATE_SAVE');
                return $this->nativeWait($s['due']-$now);
            }
            // Consume before POST: a crash or network failure must not replay it.
            $consumed=$s; $consumed['phase']='SPENT'; $consumed['name']='spent';
            if (!$this->saveWait($consumed)) return $this->report('WAIT_STATE_SAVE');
            return $this->resumeWait($share,$s);
        } finally { flock($lock,LOCK_UN); fclose($lock); $this->continuationDir=null; }
    }
    private function validState($s) {
        return is_array($s) && isset($s['key'],$s['start'],$s['due'],$s['expires'],$s['early'],$s['phase'],$s['name'],$s['tls'],$s['af']) &&
            is_string($s['key']) && preg_match('/\A[0-9a-f]{64}\z/D',$s['key']) &&
            is_int($s['start']) && is_int($s['due']) && is_int($s['expires']) && $s['start']>0 &&
            $s['due']>$s['start'] && $s['due']-$s['start']<=1801 && $s['expires']===$s['due']+900 &&
            is_int($s['early']) && $s['early']>=0 && $s['early']<=3 && in_array($s['phase'],array('PENDING','SPENT'),true) &&
            $this->filename($s['name'])!==false && in_array($s['tls'],array('DEFAULT','R46'),true) && is_bool($s['af']);
    }
    private function saveWait($s) {
        $data=json_encode($s);
        if (!is_string($data) || strlen($data)>2048 || !$this->validState($s)) return false;
        $dir=$this->continuationDir; $tmp=@tempnam($dir,'write-');
        if ($tmp===false || dirname($tmp)!==$dir) { if ($tmp!==false) @unlink($tmp); return false; }
        $ok=@chmod($tmp,0600) && @file_put_contents($tmp,$data)===strlen($data) && @rename($tmp,$dir.'/pending.json');
        if (!$ok) @unlink($tmp); return $ok;
    }
    private function nativeWait($seconds) {
        $r=array($this->key('DOWNLOAD_COUNT','count')=>$seconds,$this->key('DOWNLOAD_ISQUERYAGAIN','isqueryagain')=>1,
            $this->key('DOWNLOAD_ISPARALLELDOWNLOAD','isparalleldownload')=>0);
        if (defined('INFO_NAME') && is_array($this->hostInfo) && isset($this->hostInfo[constant('INFO_NAME')])) $r[constant('INFO_NAME')]=$this->hostInfo[constant('INFO_NAME')];
        return $r;
    }
    // This first transfer experiment is deliberately restricted to small files
    // by displayed metadata. The display value is not a verified byte length.
    private function smallTestSize($size) {
        if (!is_string($size) || !preg_match('/\A([0-9]{1,8}(?:\.[0-9]{1,3})?)\s*(bytes?|ki?b|mi?b)\z/iD',$size,$m)) return false;
        $unit=strtolower($m[2]); $scale=($unit==='kb'||$unit==='kib')?1024:(($unit==='mb'||$unit==='mib')?1048576:1);
        $n=(float)$m[1]*$scale; return $n>0 && $n<=16777216;
    }
    // Authorize only the actual observed empty POST form, not the looser R4
    // observational parser. Preserve HTTPS and leave both optional controls off.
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
    private function beginWait($r,$share,$plan) {
        if (!preg_match('/\ACOUNTDOWN_S([1-9][0-9]{0,4})\z/D',$plan['code'],$m) || (int)$m[1]>1800 || !$this->exactCountdownForm($r['body'],$share)) return $this->report('WAIT_FORM_UNCONFIRMED');
        $meta=$plan['meta'];
        if (!$meta || $this->filename($meta['name'])===false || !$this->smallTestSize($meta['size'])) return $this->report('WAIT_SMALL_TEST_REQUIRED');
        // R7 proved AF-only continuation. A Set-Cookie or any other session
        // dependency is not covered by this experiment; do not invent it.
        $af=$share['af']!==null;
        if ($this->cookieSeen || !empty($r['cookie'])) return $this->report('WAIT_SESSION_UNCONFIRMED');
        if ($af && ($this->affiliateEvidence!=='AF_DONE_C1' || !isset($r['affiliate_cookie_proof']) || $r['affiliate_cookie_proof']!=='1')) return $this->report('WAIT_AF_UNCONFIRMED');
        $wire='E1-Q1-H1-UA_PLUGIN-CK'.($af?'1':'0');
        if (!isset($r['request_evidence']) || $r['request_evidence']!==$wire) return $this->report('WAIT_WIRE_UNCONFIRMED');
        if (!in_array($this->tlsMode,array('DEFAULT','R46'),true)) return $this->report('WAIT_TLS_UNCONFIRMED');
        $start=$this->now(); $due=$start+(int)$m[1]+1;
        $state=array('key'=>hash('sha256',$share['url']),'start'=>$start,'due'=>$due,'expires'=>$due+900,'early'=>0,'phase'=>'PENDING','name'=>$meta['name'],'tls'=>$this->tlsMode,'af'=>$af);
        if (!$this->saveWait($state)) return $this->report('WAIT_STATE_SAVE');
        return $this->nativeWait($due-$start);
    }
    private function resumeWait($share,$s) {
        if ($s['af']!==($share['af']!==null)) return $this->report('WAIT_STATE_MISMATCH');
        $this->tlsMode=$s['tls']; $this->fallbackAttempted=true;
        if ($s['tls']==='R46') {
            $this->caFile=$this->prepareRootCa();
            if ($this->caFile===false) { $this->caFile=null; return $this->report('TLS_CA_FILE_FAILED'); }
        }
        $this->affiliateCookie=$s['af']?$share['af']:null;
        $this->continuationPost='https://1fichier.com/?'.$share['id'];
        $this->stage('WAIT_REENTRY');
        $r=$this->request($this->continuationPost,array());
        $err=$this->status($r); if ($err) return $this->report($err);
        if ($r['code']!==200) return $this->report('WAIT_POST_UNEXPECTED_STATUS');
        if (!empty($r['request_mismatch']) || !isset($r['request_evidence']) || $r['request_evidence']!=='E1-Q1-H1-UA_PLUGIN-CK'.($s['af']?'1':'0') ||
            ($s['af'] && (!isset($r['affiliate_cookie_proof']) || $r['affiliate_cookie_proof']!=='1'))) return $this->report('WAIT_POST_WIRE_UNCONFIRMED');
        if ($this->cookieSeen || !empty($r['cookie'])) return $this->report('WAIT_POST_SESSION_UNCONFIRMED');
        if ($this->countdown($r['body'],$share['url'])!==false) return $this->report('WAIT_POST_COUNTDOWN_AGAIN');
        $clean=$this->markup($r['body']); $links=array();
        if (is_string($clean) && preg_match_all('~<a\b([^>]*)>(.*?)</a\s*>~is',$clean,$anchors,PREG_SET_ORDER)) foreach ($anchors as $anchor) {
            if ($this->visible($anchor[2])!=='Start your download') continue;
            $a=$this->attrs($anchor[1]);
            if (!$a || !isset($a['href']) || array_diff(array_keys($a),array('href','class','style','id','title'))) return $this->report('WAIT_POST_LINK_UNCONFIRMED');
            $d=$this->direct($a['href']); if ($d===false) return $this->report('WAIT_POST_LINK_UNCONFIRMED');
            $links[]=$d;
        }
        if (count($links)!==1) return $this->report('WAIT_POST_LINK_UNCONFIRMED');
        if (!$this->resolve(parse_url($links[0],PHP_URL_HOST))) return $this->report('DIRECT_DNS_OR_ADDRESS_REJECTED');
        // Native transfer trial: no prefetch, no cookies forwarded to CDN,
        // no assertion that the engine inherits resolver TLS or DNS policy.
        $this->stage('DIRECT_URL_READY'); $this->stage('HANDOFF_READY');
        return $this->handoff($links[0],$s['name']);
    }
    private function run() {
        $share=$this->share($this->url);
        if (!$share) return array($this->key('DOWNLOAD_ERROR','error')=>$this->key('ERR_NOT_SUPPORT_TYPE',116));
        $this->stage('URL_PARSED');
        $r=$this->request($share['url']);
        $mismatch=isset($r['body'])&&is_string($r['body'])?$this->recordRequest($r,$share):false;
        $err=$this->status($r); if ($err) return $this->report($err);
        if ($mismatch) return $this->report('REQUEST_MISMATCH');
        if ($r['code']!==200) return $this->report('SHARE_REDIRECT_OR_UNEXPECTED_STATUS');
        $this->stage('PAGE_RECEIVED');
        if ($this->readOnlyProbe() && !$share['languageProbe']) {
            $af=$this->affiliateInit($r['body'],$share);
            if ($af==='AF_INIT_OTHER') { $this->affiliateEvidence='AF_OTHER'; return $this->report('AF_INIT_OTHER'); }
            if ($af==='AF_INIT_MATCH') {
                $this->affiliateEvidence='AF_MATCH';
                // Refuse ambiguous existing server cookies in this exact
                // observed initialization. No guessing/replacing a session.
                if (!empty($r['cookie']) || (isset($r['request_evidence']) && preg_match('/-CK1\z/D',$r['request_evidence']))) return $this->report('AF_EXISTING_COOKIE');
                $this->stage('AF_INIT_MATCH');
                $this->affiliateCookie=$share['af'];
                // The prior GET obtained HTTP 200. A second TLS failure must
                // not trigger another trust fallback or application retry.
                $this->fallbackAttempted=true;
                $this->affiliateEvidence='AF_RELOAD';
                $r=$this->request($share['url']);
                $mismatch=isset($r['body'])&&is_string($r['body'])?$this->recordRequest($r,$share):false;
                $err=$this->status($r); if ($err) return $this->report($err);
                if ($mismatch) return $this->report('REQUEST_MISMATCH');
                if ($r['code']!==200) return $this->report('SHARE_REDIRECT_OR_UNEXPECTED_STATUS');
                if ((isset($r['affiliate_cookie_proof']) && $r['affiliate_cookie_proof']==='0') || (isset($r['request_evidence']) && preg_match('/-CK0\z/D',$r['request_evidence']))) return $this->report('AF_COOKIE_NOT_SENT');
                if ($this->affiliateInit($r['body'],$share)!==false) return $this->report('AF_INIT_REPEATED');
                $this->affiliateEvidence=isset($r['affiliate_cookie_proof'])&&$r['affiliate_cookie_proof']==='1'?'AF_DONE_C1':'AF_DONE_CX';
                $this->stage('AF_RELOAD_PAGE');
            }
        }
        if ($this->continuationDir!==null) {
            $plan=$this->countdown($r['body'],$share['url']);
            if ($plan!==false) return $this->beginWait($r,$share,$plan);
        }
        $countdown=$this->stopCountdown($r,$share['url'],0); if ($countdown!==false) return $countdown;
        $meta=$this->metadata($r['body']);
        if ($share['languageProbe'] || $this->readOnlyProbe()) {
            // R7 is GET-only even for a recognized legacy form or direct link.
            // Retain prior normal-flow code below only for offline regression.
            // No form submission, metadata fallback, or native site handoff.
            $this->form($r['body'],$share['url'],0);
            $this->pageEvidence=$this->pageProfile($r,$meta);
            return $this->report($share['languageProbe']?'LANGUAGE_PROBE':'UA_PROBE');
        }
        $d=$this->link($r['body']);
        if ($d===null) return $this->report('UNKNOWN_DOWNLOAD_HOST_OR_LINK');
        $form=$d===false?$this->form($r['body'],$share['url'],0):false;
        if ($d===false && $form===false) { $this->captureFormPage($r,$meta); return $this->report('UNKNOWN_FORM'); }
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
                $countdown=$this->stopCountdown($r,$share['url'],1); if ($countdown!==false) return $countdown;
                $d=$this->link($r['body']); if ($d===null) return $this->report('UNKNOWN_DOWNLOAD_HOST_OR_LINK');
                $form=$d===false?$this->form($r['body'],$share['url'],1):false;
                if ($d===false && $form===false) $this->captureFormPage($r,$this->metadata($r['body']));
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
