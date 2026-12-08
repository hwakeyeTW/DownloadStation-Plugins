<?php
/** Q3-A1 / R3-L1 diagnostic only; PHP 5.6. No hosting-site requests or task mutations. */
class SynoDSApiDiag
{
    const HOST = 'https://ds-api-diag.invalid';
    // Owner-confirmed HTTPS port. No HTTP or alternative-port fallback.
    const ORIGIN = 'https://127.0.0.1:16885/webapi/';
    const MARKER = 'https://raw.githubusercontent.com/hwakeyeTW/DownloadStation-Plugins/f6beec39ac2f2ecf4ad8d821268a1d8f340e0006/LICENSE';
    const WAIT = 30;
    const TTL = 14400;
    const MAX_RUNS = 16;
    const MAX_BYTES = 32768;
    const MAX_STATE = 32768;
    const MAX_ATTEMPTS = 3;
    private $url;
    private $hostInfo;

    public function __construct($Url, $Username, $Password, $HostInfo) {
        $this->url=$Url; $this->hostInfo=$HostInfo;
    }
    private function key($k,$fallback) { return defined($k)?constant($k):$fallback; }
    public function Verify($ClearCookie=true) { return $this->key('USER_IS_FREE',5); }
    protected function now() { return time(); }
    protected function directory() { return '/tmp/ds-api-diag'; }
    protected function generation($id,$attempt,$now) { return substr(hash('sha256',uniqid($id,true).':'.$attempt.':'.$now),0,24); }
    private function id($s) { return is_string($s) && preg_match('/\A(?=[a-z0-9]*[a-z])[a-z0-9]{8,24}\z/D',$s)===1; }
    private function gen($s) { return is_string($s) && preg_match('/\A[0-9a-f]{24}\z/D',$s)===1; }
    private function parseUrl() {
        if (!is_string($this->url)) return false;
        $prefix=preg_quote(self::HOST,'~');
        if (preg_match('~\A'.$prefix.'/q3-a/api/([a-z0-9]{8,24})\z~D',$this->url,$m) && $this->id($m[1])) return array('api',$m[1],'');
        if (preg_match('~\A'.$prefix.'/r3-l/(m1|m2)/([a-z0-9]{8,24})\z~D',$this->url,$m) && $this->id($m[2])) return array($m[1],$m[2],'');
        if (preg_match('~\A'.$prefix.'/r3-l/continue/([a-z0-9]{8,24})/([0-9a-f]{24})\z~D',$this->url,$m) && $this->id($m[1])) return array('continue',$m[1],$m[2]);
        if (preg_match('~\A'.$prefix.'/r3-l/report/([a-z0-9]{8,24})/([a-z0-9]{8,24})\z~D',$this->url,$m) && $this->id($m[1]) && $this->id($m[2])) return array('report',$m[1],$m[2]);
        return false;
    }
    private function info($r) {
        if (defined('INFO_NAME') && is_array($this->hostInfo) && isset($this->hostInfo[constant('INFO_NAME')])) $r[constant('INFO_NAME')]=$this->hostInfo[constant('INFO_NAME')];
        return $r;
    }
    private function error() { return $this->info(array($this->key('DOWNLOAD_ERROR','error')=>$this->key('ERR_NOT_SUPPORT_TYPE',116))); }
    private function marker($label) {
        if (!$this->label($label)) $label='REPORT_INVALID';
        return $this->info(array($this->key('DOWNLOAD_URL','downloadurl')=>self::MARKER,$this->key('DOWNLOAD_FILENAME','filename')=>'AL1-'.$label.'.txt',$this->key('DOWNLOAD_ISPARALLELDOWNLOAD','isparalleldownload')=>0));
    }
    private function label($s) { return is_string($s) && preg_match('/\A[A-Z0-9a-f_-]{1,180}\z/D',$s)===1; }
    private function waiting($id,$r,$now) {
        $v=array($this->key('DOWNLOAD_COUNT','count')=>max(1,$r['due']-$now),$this->key('DOWNLOAD_ISQUERYAGAIN','isqueryagain')=>$r['mode']==='m2'?2:1,$this->key('DOWNLOAD_ISPARALLELDOWNLOAD','isparalleldownload')=>0);
        if ($r['mode']==='m2') $v[$this->key('DOWNLOAD_URL','downloadurl')]=self::HOST.'/r3-l/continue/'.$id.'/'.$r['gen'];
        return $this->info($v);
    }

    // API transport: a fresh handle per fixed, credential-free, read-only request.
    // No cookie engine, auth, redirects, proxy, raw response reporting, or caller URL.
    protected function request($path,$query) {
        $info='api=SYNO.API.Info&version=1&method=query&query=SYNO.DownloadStation.Task';
        $task='api=SYNO.DownloadStation.Task&version=1&method=list&offset=0&limit=1';
        if (!(($query===$info && in_array($path,array('query.cgi','entry.cgi'),true)) || ($query===$task && in_array($path,array('DownloadStation/task.cgi','entry.cgi'),true)))) return array('kind'=>'PATH_REJECTED','http'=>0,'body'=>'');
        if (!function_exists('curl_init') || !function_exists('curl_setopt_array')) return array('kind'=>'CURL_NA','http'=>0,'body'=>'');
        $c=curl_init(self::ORIGIN.$path.'?'.$query); if (!$c) return array('kind'=>'CURL_INIT','http'=>0,'body'=>'');
        $body=''; $headers=0; $large=false; $location=false;
        $opts=array(CURLOPT_HTTPGET=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_MAXREDIRS=>0,CURLOPT_PROXY=>'',CURLOPT_CONNECTTIMEOUT=>2,CURLOPT_TIMEOUT=>5,CURLOPT_NOSIGNAL=>true,CURLOPT_RETURNTRANSFER=>false,CURLOPT_HEADER=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_HTTPHEADER=>array('Accept: application/json','Connection: close'),CURLOPT_USERAGENT=>'DS-API-Diagnostic/0.0.1',
            CURLOPT_WRITEFUNCTION=>function($ch,$chunk) use (&$body,&$large) { $n=strlen($chunk); if (strlen($body)+$n>32768) { $large=true; return 0; } $body.=$chunk; return $n; },
            CURLOPT_HEADERFUNCTION=>function($ch,$line) use (&$headers,&$large,&$location) { $n=strlen($line); $headers+=$n; if ($headers>8192) { $large=true; return 0; } if (stripos($line,'Location:')===0) $location=true; return $n; });
        if (defined('CURLOPT_NOPROXY')) $opts[CURLOPT_NOPROXY]='*';
        if (defined('CURLOPT_NETRC') && defined('CURL_NETRC_IGNORED')) $opts[CURLOPT_NETRC]=CURL_NETRC_IGNORED;
        if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTPS')) $opts[CURLOPT_PROTOCOLS]=CURLPROTO_HTTPS;
        try {
            if (!@curl_setopt_array($c,$opts)) return array('kind'=>'CURL_OPTIONS','http'=>0,'body'=>'');
            $ok=@curl_exec($c); $code=(int)curl_getinfo($c,CURLINFO_HTTP_CODE); $errno=curl_errno($c);
            if ($large) return array('kind'=>'BODY_LIMIT','http'=>$code,'body'=>'');
            if ($location || ($code>=300 && $code<400)) return array('kind'=>'REDIRECT','http'=>$code,'body'=>'');
            if ($ok===false || $errno!==0) return array('kind'=>in_array((int)$errno,array(51,60),true)?'TLS_VERIFY_E'.(int)$errno:'TRANSPORT_E'.min(999,max(0,(int)$errno)),'http'=>$code,'body'=>'');
            return array('kind'=>'OK','http'=>$code,'body'=>$body);
        } finally { curl_close($c); }
    }
    private function envelope($r) {
        // Return only bounded classifications; never expose API response contents.
        if (!is_array($r) || !isset($r['kind'],$r['http'],$r['body']) || !is_int($r['http']) || $r['http']<0 || $r['http']>599 || !is_string($r['body'])) return array('RESULT_INVALID',0,null);
        $h=$r['http'];
        if ($r['kind']!=='OK') return array(preg_match('/\A(?:CURL_NA|CURL_INIT|CURL_OPTIONS|PATH_REJECTED|BODY_LIMIT|REDIRECT|TLS_VERIFY_E(?:51|60)|TRANSPORT_E[0-9]{1,3})\z/D',$r['kind'])?$r['kind']:'RESULT_INVALID',$h,null);
        if (strlen($r['body'])>self::MAX_BYTES) return array('BODY_LIMIT',$h,null);
        if ($h===401 || $h===403) return array('AUTH_REQUIRED',$h,null);
        if ($h>=300 && $h<400) return array('REDIRECT',$h,null);
        if (preg_match('~<\s*(?:html|form|input)\b~i',$r['body']) && preg_match('~(?:login|sign.?in|password|authenticate)~i',$r['body'])) return array('AUTH_REQUIRED',$h,null);
        if ($h===404) return array('PATH_ABSENT',$h,null);
        if ($h!==200) return array('HTTP_FAILURE',$h,null);
        $j=json_decode($r['body'],true,16);
        if (!is_array($j) || !array_key_exists('success',$j) || !is_bool($j['success'])) return array('JSON_INVALID',$h,null);
        if (!$j['success']) {
            if (!isset($j['error']['code']) || !is_int($j['error']['code'])) return array('JSON_INVALID',$h,null);
            $e=$j['error']['code'];
            if (in_array($e,array(105,106,107,119),true)) return array('AUTH_REQUIRED_E'.$e,$h,null);
            if ($e===102) return array('API_ABSENT',$h,null);
            return array('API_ERROR_E'.min(9999,max(0,$e)),$h,null);
        }
        return array('SUCCESS',$h,isset($j['data'])?$j['data']:null);
    }
    protected function apiProbe() {
        $info='api=SYNO.API.Info&version=1&method=query&query=SYNO.DownloadStation.Task';
        $task='api=SYNO.DownloadStation.Task&version=1&method=list&offset=0&limit=1';
        $where='Q'; $x=$this->envelope($this->request('query.cgi',$info));
        if (in_array($x[0],array('PATH_ABSENT','API_ABSENT'),true)) { $where='E'; $x=$this->envelope($this->request('entry.cgi',$info)); }
        if ($x[0]!=='SUCCESS') return 'API-INFO_'.$x[0].'-H'.$x[1].'-V'.$where;
        $d=$x[2]; if (!is_array($d) || !isset($d['SYNO.DownloadStation.Task']) || !is_array($d['SYNO.DownloadStation.Task'])) return 'API-INFO_TASK_ABSENT-V'.$where;
        $a=$d['SYNO.DownloadStation.Task'];
        if (!isset($a['path'],$a['minVersion'],$a['maxVersion']) || !is_string($a['path']) || !in_array($a['path'],array('DownloadStation/task.cgi','entry.cgi'),true)) return 'API-INFO_PATH_UNSUPPORTED-V'.$where;
        if (!is_int($a['minVersion']) || !is_int($a['maxVersion']) || $a['minVersion']<1 || $a['minVersion']>1 || $a['maxVersion']<1) return 'API-INFO_VERSION_UNSUPPORTED-V'.$where;
        $path=$a['path']; unset($d,$a,$x);
        $y=$this->envelope($this->request($path,$task));
        // Even an unexpected success cannot establish legitimate .host authorization.
        $result=$y[0]==='SUCCESS'?'AUTH_CONTEXT_UNVERIFIED':$y[0]; $h=$y[1]; unset($y);
        return 'API-INFO_OK-TASK_'.$result.'-H'.$h.'-V'.$where;
    }

    private function num($n,$lo,$hi) { return is_int($n) && $n>=$lo && $n<=$hi; }
    private function keys($a,$ks) { return is_array($a) && count($a)===count($ks) && !array_diff($ks,array_keys($a)); }
    private function privateFile($p,$owner) { clearstatcache(true,$p); return !is_link($p) && is_file($p) && (fileperms($p)&0777)===0600 && fileowner($p)===$owner; }
    private function newAttempt($id,$mode,$attempt,$now,$prev) {
        return array('kind'=>'life','mode'=>$mode,'created'=>$now,'attempt'=>$attempt,'gen'=>$this->generation($id,$attempt,$now),'due'=>$now+self::WAIT,'phase'=>'WAIT','orig'=>1,'cont'=>0,'early'=>0,'end'=>'NONE','prev'=>$prev);
    }
    private function validState($s) {
        if (!$this->keys($s,array('v','last','runs')) || $s['v']!==1 || !$this->num($s['last'],1,PHP_INT_MAX-self::TTL) || !is_array($s['runs']) || count($s['runs'])>self::MAX_RUNS) return false;
        foreach ($s['runs'] as $id=>$r) {
            if (!$this->id($id) || !is_array($r) || !isset($r['kind'],$r['created']) || !$this->num($r['created'],1,$s['last'])) return false;
            if ($r['kind']==='api') { if (!$this->keys($r,array('kind','created','result')) || !$this->label($r['result']) || strpos($r['result'],'API-')!==0) return false; continue; }
            if ($r['kind']!=='life' || !$this->keys($r,array('kind','mode','created','attempt','gen','due','phase','orig','cont','early','end','prev')) || !in_array($r['mode'],array('m1','m2'),true) || !$this->num($r['attempt'],1,self::MAX_ATTEMPTS) || !$this->gen($r['gen']) || $r['due']!==$r['created']+self::WAIT || !in_array($r['phase'],array('WAIT','ERROR','HANDOFF'),true) || !$this->num($r['orig'],1,6) || !$this->num($r['cont'],0,5) || !$this->num($r['early'],0,3) || !in_array($r['end'],array('NONE','ORIGINAL','CONT','EARLY'),true) || !in_array($r['prev'],array('NONE','ERROR','HANDOFF'),true)) return false;
            if (($r['attempt']===1)!==($r['prev']==='NONE') || ($r['phase']==='WAIT')!==($r['end']==='NONE') || ($r['phase']==='HANDOFF' && $r['attempt']===1) || ($r['mode']==='m1' && ($r['cont']!==0 || $r['end']==='CONT'))) return false;
            if ($r['phase']!=='WAIT' && $r['end']!=='EARLY' && $s['last']<$r['due']) return false;
        }
        return true;
    }
    private function save($dir,$owner,$s,$now) {
        $s['last']=$now; if (!$this->validState($s)) return false;
        $data=json_encode($s); if (!is_string($data) || strlen($data)>self::MAX_STATE) return false;
        $path=$dir.'/state.json'; clearstatcache(true,$path);
        if (is_link($path) || (file_exists($path) && !$this->privateFile($path,$owner))) return false;
        $tmp=@tempnam($dir,'write-'); if ($tmp===false) return false;
        if (dirname($tmp)!==$dir) { @unlink($tmp); return false; }
        $ok=@chmod($tmp,0600) && $this->privateFile($tmp,$owner) && @file_put_contents($tmp,$data)===strlen($data) && !is_link($path) && @rename($tmp,$path);
        if (!$ok) @unlink($tmp); return $ok;
    }
    public function GetDownloadInfo() {
        $req=$this->parseUrl(); if (!$req) return $this->error();
        foreach (array('fopen','fclose','fstat','lstat','flock','umask','mkdir','fileperms','fileowner','is_link','is_dir','is_file','file_exists','filesize','clearstatcache','file_get_contents','file_put_contents','tempnam','chmod','rename','unlink','json_encode','json_decode','hash','uniqid','preg_match','realpath') as $f) if (!function_exists($f)) return $this->marker('STATE_FUNCTION_NA');
        try { return $this->locked($req); } catch (Exception $e) { return $this->marker('LOCAL_UNKNOWN'); }
    }
    private function locked($req) {
        $dir=$this->directory(); $now=$this->now(); if (!$this->num($now,1,PHP_INT_MAX-self::TTL-1)) return $this->marker('CLOCK_INVALID');
        if (!is_dir($dir)) @mkdir($dir,0700);
        clearstatcache(true,$dir);
        if (is_link($dir) || !is_dir($dir) || realpath($dir)!==$dir || (fileperms($dir)&0777)!==0700 || (function_exists('posix_geteuid') && fileowner($dir)!==posix_geteuid())) return $this->marker('STATE_DIRECTORY');
        $owner=fileowner($dir); if (!is_int($owner)) return $this->marker('STATE_DIRECTORY');
        $p=$dir.'/.lock'; clearstatcache(true,$p);
        if (is_link($p) || (file_exists($p) && !$this->privateFile($p,$owner))) return $this->marker('STATE_LOCK');
        $mask=umask(0077); $lock=@fopen($p,'c+'); umask($mask); if (!$lock) return $this->marker('STATE_LOCK');
        try {
            $fd=fstat($lock); clearstatcache(true,$p); $ls=@lstat($p);
            if (!$this->privateFile($p,$owner) || !$fd || !$ls || $fd['ino']!==$ls['ino'] || $fd['dev']!==$ls['dev'] || $fd['uid']!==$owner) return $this->marker('STATE_LOCK');
            if (!flock($lock,LOCK_EX|LOCK_NB)) return $this->marker('STATE_LOCK_BUSY');
            clearstatcache(true,$p); $ls=@lstat($p);
            if (!$ls || !$this->privateFile($p,$owner) || $fd['ino']!==$ls['ino'] || $fd['dev']!==$ls['dev']) return $this->marker('STATE_LOCK');
            $path=$dir.'/state.json'; clearstatcache(true,$path); if (is_link($path)) return $this->marker('STATE_INVALID');
            if (file_exists($path)) {
                if (!$this->privateFile($path,$owner) || filesize($path)>self::MAX_STATE) return $this->marker('STATE_INVALID');
                $raw=@file_get_contents($path,false,null,0,self::MAX_STATE+1);
                if (!is_string($raw) || strlen($raw)>self::MAX_STATE) return $this->marker('STATE_INVALID');
                $s=json_decode($raw,true); if (!$this->validState($s)) return $this->marker('STATE_INVALID');
            } else $s=array('v'=>1,'last'=>$now,'runs'=>array());
            if ($now<$s['last']) return $this->marker('CLOCK_CHANGED');
            // Expired callbacks are never reinterpreted as new attempts in this invocation.
            $expired=false; foreach ($s['runs'] as $id=>$r) if ($now-$r['created']>=self::TTL) { if ($id===$req[1]) $expired=true; unset($s['runs'][$id]); }
            if ($expired) return $this->save($dir,$owner,$s,$now)?$this->marker('RUN_EXPIRED'):$this->marker('STATE_SAVE_FAILED');
            return $this->run($req,$s,$now,$dir,$owner);
        } finally { @flock($lock,LOCK_UN); fclose($lock); }
    }
    private function description($r) {
        return strtoupper($r['mode']).'-A'.$r['attempt'].'-G'.$r['gen'].'-PH_'.$r['phase'].'-O'.$r['orig'].'-C'.$r['cont'].'-END_'.$r['end'].'-PREV_'.$r['prev'];
    }
    private function run($req,$s,$now,$dir,$owner) {
        list($mode,$id,$arg)=$req; $r=isset($s['runs'][$id])?$s['runs'][$id]:null;
        if ($mode==='report') return $r===null?$this->marker('RUN_UNKNOWN'):($r['kind']==='life'?$this->marker('REPORT-'.$this->description($r)):$this->marker('REPORT_WRONG_KIND'));
        if ($mode==='api') {
            if ($r!==null) return $r['kind']==='api'?$this->marker($r['result'].'-CACHED'):$this->marker('RUN_CONFLICT');
            if (count($s['runs'])>=self::MAX_RUNS) return $this->marker('RUN_CAPACITY');
            // Persist one-shot consumption before the first local request; crash cannot automatically repeat it.
            $s['runs'][$id]=array('kind'=>'api','created'=>$now,'result'=>'API-CONSUMED');
            if (!$this->save($dir,$owner,$s,$now)) return $this->marker('STATE_SAVE_FAILED');
            $result=$this->apiProbe(); if (!$this->label($result)) $result='API-RESULT_INVALID';
            $end=$this->now(); if (!$this->num($end,$now,PHP_INT_MAX-self::TTL-1)) return $this->marker('CLOCK_CHANGED');
            $s['runs'][$id]['result']=$result;
            return $this->save($dir,$owner,$s,$end)?$this->marker($result):$this->marker('STATE_SAVE_FAILED');
        }
        if ($r===null) {
            if ($mode==='continue') return $this->marker('CONT_UNKNOWN');
            if (count($s['runs'])>=self::MAX_RUNS) return $this->marker('RUN_CAPACITY');
            $r=$this->newAttempt($id,$mode,1,$now,'NONE'); $s['runs'][$id]=$r;
            return $this->save($dir,$owner,$s,$now)?$this->waiting($id,$r,$now):$this->marker('STATE_SAVE_FAILED');
        }
        if ($r['kind']!=='life' || ($mode!=='continue' && $mode!==$r['mode'])) return $this->marker('RUN_CONFLICT');
        if ($mode==='continue' && ($r['mode']!=='m2' || $arg!==$r['gen'] || $r['phase']!=='WAIT')) return $this->marker('CONT_STALE');
        if ($r['phase']!=='WAIT') {
            // Synthetic only: record any new original invocation, NOT proof of a manual retry.
            if ($r['attempt']>=self::MAX_ATTEMPTS) return $this->marker('ATTEMPT_LIMIT-'.$this->description($r));
            $next=$this->newAttempt($id,$mode,$r['attempt']+1,$now,$r['phase']);
            if ($next['gen']===$r['gen']) return $this->marker('GENERATION_CONFLICT');
            $s['runs'][$id]=$next;
            return $this->save($dir,$owner,$s,$now)?$this->waiting($id,$next,$now):$this->marker('STATE_SAVE_FAILED');
        }
        if ($mode==='continue') ++$r['cont']; else ++$r['orig'];
        if ($now<$r['due']) {
            if ($r['early']>=3) { $r['phase']='ERROR'; $r['end']='EARLY'; $s['runs'][$id]=$r; return $this->save($dir,$owner,$s,$now)?$this->error():$this->marker('STATE_SAVE_FAILED'); }
            ++$r['early']; $s['runs'][$id]=$r;
            return $this->save($dir,$owner,$s,$now)?$this->waiting($id,$r,$now):$this->marker('STATE_SAVE_FAILED');
        }
        $r['end']=$mode==='continue'?'CONT':'ORIGINAL';
        $r['phase']=$r['attempt']===1?'ERROR':'HANDOFF'; $s['runs'][$id]=$r;
        if (!$this->save($dir,$owner,$s,$now)) return $this->marker('STATE_SAVE_FAILED');
        if ($r['phase']==='ERROR') return $this->error();
        return $this->marker('RESULT-'.$this->description($r));
    }
}
