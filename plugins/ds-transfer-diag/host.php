<?php
/** Q3-T1 local observation only. PHP 5.6. No provider network or task control. */
class SynoDSTransferDiag
{
    const MARKER = 'https://raw.githubusercontent.com/hwakeyeTW/DownloadStation-Plugins/f6beec39ac2f2ecf4ad8d821268a1d8f340e0006/LICENSE';
    const PAYLOAD = 'https://github.com/curl/curl/releases/download/curl-8_18_0/curl-8.18.0.tar.xz';
    const PAYLOAD_BYTES = 2801444;
    const PAYLOAD_SHA256 = '40df79166e74aa20149365e11ee4c798a46ad57c34e4f68fd13100e2c9a91946';
    const TTL = 14400;
    const WAIT = 30;
    const MAX_RUNS = 8;
    const MAX_SAMPLES = 6;
    const MAX_STATE = 65536;
    const MAX_PIDS = 512;
    const MAX_CANDIDATES = 8;
    const MAX_FDS = 64;
    const NET_BYTES = 131072;
    private $url;
    private $hostInfo;
    private $deadline = 0;
    public function __construct($Url, $Username, $Password, $HostInfo) {
        $this->url = $Url; $this->hostInfo = $HostInfo;
    }
    private function key($name,$fallback) { return defined($name)?constant($name):$fallback; }
    public function Verify($ClearCookie=true) { return $this->key('USER_IS_FREE',5); }
    protected function now() { return time(); }
    protected function tick() { return microtime(true); }
    protected function directory() { return '/tmp/ds-transfer-diag'; }
    protected function has($name) { return function_exists($name); }
    private function id($s) { return is_string($s) && preg_match('/\A(?=[a-z0-9]*[a-z])[a-z0-9]{8,24}\z/D',$s)===1; }
    private function parseUrl() {
        if (!is_string($this->url) || !preg_match('~\Ahttps://ds-transfer-diag\.invalid/q3-t1/(cap|start|observe)/([a-z0-9]{8,24})(?:/([a-z0-9]{4,24}))?\z~D',$this->url,$m)) return false;
        $arg=isset($m[3])?$m[3]:'';
        if (($m[1]==='cap' && !in_array($arg,array('leader','peer'),true)) || ($m[1]==='start' && $arg!=='') || ($m[1]==='observe' && !$this->id($arg))) return false;
        return array($m[1],$m[2],$arg);
    }
    private function info($r) {
        if (defined('INFO_NAME') && is_array($this->hostInfo) && isset($this->hostInfo[constant('INFO_NAME')])) $r[constant('INFO_NAME')]=$this->hostInfo[constant('INFO_NAME')];
        return $r;
    }
    private function handoff($url,$filename) {
        // Diagnostic only: observer must be able to run while target transfers.
        return $this->info(array($this->key('DOWNLOAD_URL','downloadurl')=>$url,
            $this->key('DOWNLOAD_FILENAME','filename')=>$filename,$this->key('DOWNLOAD_ISPARALLELDOWNLOAD','isparalleldownload')=>1));
    }
    private function marker($label) {
        if (!is_string($label) || !preg_match('/\A[A-Za-z0-9_-]{1,193}\z/D',$label)) $label='REPORT_INVALID';
        return $this->handoff(self::MARKER,'T1-'.$label.'.txt');
    }
    private function waitResult($seconds) {
        return $this->info(array($this->key('DOWNLOAD_COUNT','count')=>$seconds,
            $this->key('DOWNLOAD_ISQUERYAGAIN','isqueryagain')=>1,$this->key('DOWNLOAD_ISPARALLELDOWNLOAD','isparalleldownload')=>1));
    }
    private function requiredFunctions() {
        foreach (array('fopen','fclose','fstat','lstat','flock','umask','mkdir','fileperms','fileowner','is_link','is_dir','is_file','file_exists','filesize','clearstatcache','file_get_contents','file_put_contents','tempnam','chmod','rename','unlink','json_encode','json_decode','hash','microtime','uniqid','preg_match','realpath') as $name) if (!$this->has($name)) return false;
        return true;
    }
    private function privateFile($p,$owner) {
        clearstatcache(true,$p);
        return !is_link($p) && is_file($p) && (fileperms($p)&0777)===0600 && fileowner($p)===$owner;
    }
    private function keys($v,$keys) { return is_array($v) && count($v)===count($keys) && !array_diff($keys,array_keys($v)); }
    private function num($v,$min,$max) { return is_int($v) && $v>=$min && $v<=$max; }
    private function digest($v) { return is_string($v) && preg_match('/\A[0-9a-f]{64}\z/D',$v)===1; }
    private function goodStatus($v) { return in_array($v,array('OK','NA','DENY','PART','NONE'),true); }
    private function emptySnapshot() {
        return array('self'=>'NA','proc'=>'NA','fd'=>'NA','net4'=>'NA','net6'=>'NA','ids'=>array(),'families'=>'Z','stopped'=>0,'zombie'=>0,'sockets'=>0,'links'=>0,'tls'=>0);
    }
    private function validSnapshot($v) {
        if (!$this->keys($v,array('self','proc','fd','net4','net6','ids','families','stopped','zombie','sockets','links','tls'))) return false;
        foreach (array('self','proc','fd','net4','net6') as $k) if (!$this->goodStatus($v[$k])) return false;
        if (!is_array($v['ids']) || count($v['ids'])>self::MAX_CANDIDATES || array_values($v['ids'])!==$v['ids']) return false;
        foreach ($v['ids'] as $id) if (!$this->digest($id)) return false;
        if (count(array_unique($v['ids']))!==count($v['ids']) || !$this->num($v['stopped'],0,count($v['ids'])) || !$this->num($v['zombie'],0,count($v['ids'])-$v['stopped'])) return false;
        return is_string($v['families']) && preg_match('/\A(?:Z|W?C?S?D?)\z/D',$v['families'])===1 && $v['families']!=='' &&
            $this->num($v['sockets'],0,self::MAX_CANDIDATES*self::MAX_FDS) && $this->num($v['links'],0,$v['sockets']) && $this->num($v['tls'],0,$v['links']);
    }
    private function newRun($run,$now) {
        return array('gen'=>hash('sha256',uniqid($run,true).':'.$now), 'created'=>$now,'due'=>$now+self::WAIT,'early'=>0,
            'cap'=>0,'peer'=>0,'invalid'=>0,'started'=>0,'payload'=>'','expected'=>0,'baseline'=>null,'pre'=>null,'samples'=>array(),'lastSample'=>0);
    }
    private function validState($v,$now) {
        if (!$this->keys($v,array('v','last','runs')) || $v['v']!==1 || !$this->num($v['last'],1,PHP_INT_MAX-self::TTL) || !is_array($v['runs']) || count($v['runs'])>self::MAX_RUNS) return false;
        foreach ($v['runs'] as $key=>$r) {
            // Numeric-only run IDs would be cast to integer array keys; reject them at URL parsing.
            if (!$this->id($key) || !$this->keys($r,array('gen','created','due','early','cap','peer','invalid','started','payload','expected','baseline','pre','samples','lastSample')) || !$this->digest($r['gen']) ||
                !$this->num($r['created'],1,$v['last']) || $r['due']!==$r['created']+self::WAIT || !$this->num($r['early'],0,3) || !$this->num($r['started'],0,$v['last']) || !is_array($r['samples']) || count($r['samples'])>self::MAX_SAMPLES || !$this->num($r['lastSample'],0,$v['last'])) return false;
            foreach (array('cap','peer','invalid') as $flag) if (!$this->num($r[$flag],0,1)) return false;
            if ($r['baseline']!==null && !$this->validSnapshot($r['baseline'])) return false;
            if ($r['pre']!==null && !$this->validSnapshot($r['pre'])) return false;
            if ($r['cap'] && $v['last']<$r['due']) return false;
            if ($r['invalid'] && ($r['cap'] || $r['started'])) return false;
            if ($r['started']!==0) {
                if ($r['started']<$r['due'] || !$r['cap'] || !$r['peer'] || $r['baseline']===null || $r['pre']===null || $r['payload']!==self::PAYLOAD_SHA256 || $r['expected']!==self::PAYLOAD_BYTES) return false;
            } elseif ($r['pre']!==null || $r['payload']!=='' || $r['expected']!==0) return false;
            foreach ($r['samples'] as $sample=>$one) if (!$this->id($sample) || $one!==1) return false;
            if (count($r['samples'])===0) { if ($r['lastSample']!==0 || $r['baseline']!==null) return false; }
            elseif (!$r['cap'] || !$r['peer'] || $r['baseline']===null || $r['lastSample']<$r['due']) return false;
        }
        return true;
    }
    private function save($dir,$state,$now,$owner) {
        $state['last']=$now;
        if (!$this->validState($state,$now)) return false;
        $data=json_encode($state); if (!is_string($data) || strlen($data)>self::MAX_STATE) return false;
        $path=$dir.'/state.json'; clearstatcache(true,$path);
        if (is_link($path) || (file_exists($path) && !$this->privateFile($path,$owner))) return false;
        $tmp=@tempnam($dir,'state-'); if ($tmp===false) return false;
        // tempnam may fall back to system tmp if the requested dir is unavailable.
        if (dirname($tmp)!==$dir) { @unlink($tmp); return false; }
        $ok=@chmod($tmp,0600) && $this->privateFile($tmp,$owner) && @file_put_contents($tmp,$data)===strlen($data) && !is_link($path) && @rename($tmp,$path);
        if (!$ok) @unlink($tmp);
        return $ok;
    }
    public function GetDownloadInfo() {
        $req=$this->parseUrl();
        if (!$req || !$this->id($req[1])) return array($this->key('DOWNLOAD_ERROR','error')=>$this->key('ERR_NOT_SUPPORT_TYPE',116));
        if (!$this->requiredFunctions()) return $this->marker('CAP-STATE_FUNCTION_NA');
        try { return $this->locked($req); } catch (Exception $e) { return $this->marker('LOCAL_UNKNOWN'); }
    }
    private function locked($req) {
        $dir=$this->directory(); $now=$this->now();
        if (!$this->num($now,1,PHP_INT_MAX-self::TTL-1)) return $this->marker('CLOCK_INVALID');
        if (!is_dir($dir)) @mkdir($dir,0700);
        clearstatcache(true,$dir);
        if (is_link($dir) || !is_dir($dir) || realpath($dir)!==$dir || (fileperms($dir)&0777)!==0700 || ($this->has('posix_geteuid') && fileowner($dir)!==posix_geteuid())) return $this->marker('STATE_DIRECTORY');
        $owner=fileowner($dir); if (!is_int($owner)) return $this->marker('STATE_DIRECTORY');
        $p=$dir.'/.lock'; clearstatcache(true,$p);
        if (is_link($p) || (file_exists($p) && !$this->privateFile($p,$owner))) return $this->marker('STATE_LOCK');
        $mask=umask(0077); $lock=@fopen($p,'c+'); umask($mask);
        if (!$lock) return $this->marker('STATE_LOCK');
        try {
            $fd=fstat($lock); clearstatcache(true,$p); $ls=@lstat($p);
            if (!$this->privateFile($p,$owner) || !$fd || !$ls || $fd['ino']!==$ls['ino'] || $fd['dev']!==$ls['dev'] || $fd['uid']!==$owner) return $this->marker('STATE_LOCK');
            if (!flock($lock,LOCK_EX|LOCK_NB)) return $this->marker('STATE_LOCK_BUSY');
            clearstatcache(true,$p); $ls=@lstat($p);
            if (!$ls || !$this->privateFile($p,$owner) || $fd['ino']!==$ls['ino'] || $fd['dev']!==$ls['dev']) return $this->marker('STATE_LOCK');
            $path=$dir.'/state.json'; clearstatcache(true,$path);
            if (is_link($path)) return $this->marker('STATE_INVALID');
            if (file_exists($path)) {
                if (!$this->privateFile($path,$owner) || filesize($path)>self::MAX_STATE) return $this->marker('STATE_INVALID');
                $raw=@file_get_contents($path,false,null,0,self::MAX_STATE+1);
                if (!is_string($raw) || strlen($raw)>self::MAX_STATE) return $this->marker('STATE_INVALID');
                $state=json_decode($raw,true);
                if (!$this->validState($state,$now)) return $this->marker('STATE_INVALID');
            } else $state=array('v'=>1,'last'=>$now,'runs'=>array());
            if ($now<$state['last']) return $this->marker('CLOCK_CHANGED');
            $expired=false;
            foreach ($state['runs'] as $id=>$r) if ($now-$r['created']>=self::TTL) { if ($id===$req[1]) $expired=true; unset($state['runs'][$id]); }
            if ($expired) return $this->save($dir,$state,$now,$owner)?$this->marker('RUN_EXPIRED'):$this->marker('STATE_SAVE_FAILED');
            return $this->run($req,$state,$now,$dir,$owner);
        } finally { @flock($lock,LOCK_UN); fclose($lock); }
    }
    private function run($req,$state,$now,$dir,$owner) {
        list($mode,$id,$arg)=$req;
        if (!isset($state['runs'][$id])) {
            if ($mode!=='cap' || $arg!=='leader') return $this->marker('RUN_UNKNOWN');
            if (count($state['runs'])>=self::MAX_RUNS) return $this->marker('RUN_CAPACITY');
            $state['runs'][$id]=$this->newRun($id,$now);
            return $this->save($dir,$state,$now,$owner)?$this->waitResult(self::WAIT):$this->marker('STATE_SAVE_FAILED');
        }
        $r=$state['runs'][$id];
        if ($r['invalid']) return $this->marker('RUN_INVALID');
        if ($mode==='cap') {
            if ($arg==='peer') {
                if ($r['peer']) return $this->marker('CAP_PEER_DUPLICATE');
                $r['peer']=1; $state['runs'][$id]=$r;
                if (!$this->save($dir,$state,$now,$owner)) return $this->marker('STATE_SAVE_FAILED');
                return $this->marker('CAP-PEER-TMP1-LOCK1-SHARE1-REENTRY'.$r['cap'].'-G'.substr($r['gen'],0,12));
            }
            if ($r['cap']) return $this->marker('CAP_LEADER_DUPLICATE');
            if ($now<$r['due']) {
                if ($r['early']>=3) { $r['invalid']=1; $state['runs'][$id]=$r; return $this->save($dir,$state,$now,$owner)?$this->marker('CAP_EARLY_LIMIT'):$this->marker('STATE_SAVE_FAILED'); }
                ++$r['early']; $state['runs'][$id]=$r;
                return $this->save($dir,$state,$now,$owner)?$this->waitResult($r['due']-$now):$this->marker('STATE_SAVE_FAILED');
            }
            $r['cap']=1; $s=$this->snapshot($r['gen']); $state['runs'][$id]=$r;
            if (!$this->save($dir,$state,$now,$owner)) return $this->marker('STATE_SAVE_FAILED');
            return $this->marker('CAP-TMP1-LOCK1-REENTRY1-SHARE'.$r['peer'].'-G'.substr($r['gen'],0,12).'-'.$this->capability().'-'.$this->summary($s));
        }
        if (!$r['cap'] || !$r['peer']) return $this->marker('CAP_REQUIRED');
        if ($mode==='start') {
            if ($r['started']) return $this->marker('START_DUPLICATE');
            if ($r['baseline']===null) return $this->marker('BASELINE_REQUIRED');
            $r['pre']=$this->snapshot($r['gen']); $r['started']=$now; $r['payload']=self::PAYLOAD_SHA256; $r['expected']=self::PAYLOAD_BYTES;
            $state['runs'][$id]=$r;
            if (!$this->save($dir,$state,$now,$owner)) return $this->marker('STATE_SAVE_FAILED');
            return $this->handoff(self::PAYLOAD,'T1-PAYLOAD-'.$id.'.tar.xz');
        }
        if (isset($r['samples'][$arg])) return $this->marker('OBS_DUPLICATE');
        if (count($r['samples'])>=self::MAX_SAMPLES) return $this->marker('OBS_LIMIT');
        if ($r['lastSample'] && $now-$r['lastSample']<self::WAIT) return $this->marker('OBS_TOO_SOON');
        $s=$this->snapshot($r['gen']);
        $phase=$r['started']?'AFTER':'BASE';
        $base=$r['started']?$r['pre']:$r['baseline'];
        $diff=$this->delta($base,$s);
        if (!$r['started'] && $r['baseline']===null) $r['baseline']=$s;
        $r['samples'][$arg]=1; $r['lastSample']=$now; $state['runs'][$id]=$r;
        if (!$this->save($dir,$state,$now,$owner)) return $this->marker('STATE_SAVE_FAILED');
        // No positively task-bound endpoint or terminal source is established.
        return $this->marker('OBS-'.$phase.'-UNKNOWN-G'.substr($r['gen'],0,12).'-N'.count($r['samples']).'-'.$this->summary($s).'-'.$diff.'-EP_UNBOUND-TERM0');
    }
    protected function capability() {
        $v=PHP_VERSION==='5.6.11'?'P5611':(PHP_MAJOR_VERSION===5 && PHP_MINOR_VERSION===6?'P56':'POTHER');
        $uid=$this->has('posix_geteuid')?(posix_geteuid()===0?'ROOT':'NONROOT'):'UIDX';
        $ob=$this->has('ini_get')?(@ini_get('open_basedir')?'OB1':'OB0'):'OBX';
        $hi=is_array($this->hostInfo)?'HI1':'HI0'; $name=defined('INFO_NAME') && is_array($this->hostInfo) && array_key_exists(constant('INFO_NAME'),$this->hostInfo)?'HN1':'HN0';
        // Presence only; not a documented or validated task identifier.
        $task='TASK0'; if (is_array($this->hostInfo)) foreach (array('task_id','taskid','taskId','TaskID') as $k) if (array_key_exists($k,$this->hostInfo)) $task='TASKP';
        $func='F'.($this->has('opendir')&&$this->has('readdir')&&$this->has('closedir')?'1':'0').($this->has('fread')?'1':'0').($this->has('readlink')?'1':'0');
        return $v.'-'.$uid.'-'.$ob.'-'.$hi.'-'.$name.'-'.$task.'-'.$func;
    }
    private function budget() { return $this->tick()<=$this->deadline; }
    protected function readBound($path,$max) {
        if (!$this->has('fread') || !$this->has('feof')) return array('NA','');
        if (!$this->budget()) return array('PART','');
        $f=@fopen($path,'rb'); if (!$f) return array('DENY','');
        $data=''; $status='OK';
        try {
            while (!feof($f) && strlen($data)<$max+1) {
                if (!$this->budget()) { $status='PART'; break; }
                $chunk=@fread($f,min(8192,$max+1-strlen($data)));
                if (!is_string($chunk) || ($chunk==='' && !feof($f))) { $status='PART'; break; }
                $data.=$chunk;
            }
            if (strlen($data)>$max) $status='PART';
        } finally { fclose($f); }
        return array($status,$status==='OK'?$data:'');
    }
    protected function listNumeric($path,$max) {
        if (!$this->has('opendir') || !$this->has('readdir') || !$this->has('closedir')) return array('NA',array());
        if (!$this->budget()) return array('PART',array());
        $d=@opendir($path); if (!$d) return array('DENY',array());
        $a=array(); $st='OK'; $total=0;
        try {
            while (($e=readdir($d))!==false) {
                if (!$this->budget() || ++$total>$max+128) { $st='PART'; break; }
                if (!preg_match('/\A[0-9]{1,10}\z/D',$e)) continue;
                if (count($a)>=$max) { $st='PART'; break; }
                $a[]=$e;
            }
        } finally { closedir($d); }
        return array($st,$a);
    }
    protected function socketLink($pid,$fd) {
        if (!$this->has('readlink')) return array('NA','');
        if (!$this->budget()) return array('PART','');
        $s=@readlink('/proc/'.$pid.'/fd/'.$fd);
        if ($s===false) return array('DENY','');
        // Immediately discard every non-socket link target.
        return preg_match('/\Asocket:\[([0-9]{1,20})\]\z/D',$s,$m)?array('OK',$m[1]):array('OK','');
    }
    private function statIdentity($data,$pid) {
        if (!is_string($data) || !preg_match('/\A([0-9]+) \((.*)\) ([A-Za-z]) (.*)\n?\z/sD',$data,$m) || ($pid!==null && $m[1]!==$pid)) return false;
        $f=preg_split('/\s+/',trim($m[4]));
        // m[4] begins with field 4; field 22 (starttime) is offset 18.
        if (!isset($f[18]) || !preg_match('/\A[0-9]{1,20}\z/D',$f[18])) return false;
        if (!in_array($m[3],array('R','S','D','Z','T','t','X','x','K','W','P','I'),true)) return false;
        return array($m[1],$f[18],$m[3],$m[2]);
    }
    private function procIdentity($pid) {
        $v=$this->readBound('/proc/'.$pid.'/stat',4096);
        if ($v[0]!=='OK') return array($v[0],false);
        $id=$this->statIdentity($v[1],$pid);
        return array($id===false?'PART':'OK',$id);
    }
    private function mergeStatus($old,$new) {
        if ($old==='NONE') return $new;
        if ($old===$new) return $old;
        return 'PART';
    }
    private function netRows($data,$family,$wanted) {
        $rows=array(); $bad=false; $lines=explode("\n",$data);
        if (count($lines)===0 || strpos($lines[0],'local_address')===false || (strpos($lines[0],'rem_address')===false && strpos($lines[0],'remote_address')===false)) return array('PART',array());
        $width=$family===4?8:32;
        foreach (array_slice($lines,1) as $line) {
            if (!$this->budget()) return array('PART',array());
            if (trim($line)==='') continue;
            $f=preg_split('/\s+/',trim($line));
            if (count($f)<10 || !preg_match('/\A[0-9]{1,20}\z/D',$f[9])) { $bad=true; continue; }
            // Discard all unrelated socket rows before inspecting endpoints.
            if (!isset($wanted['i'.$f[9]])) continue;
            if (!preg_match('/\A[0-9A-Fa-f]{'.$width.'}:([0-9A-Fa-f]{4})\z/D',$f[2],$m) || !preg_match('/\A[0-9A-Fa-f]{2}\z/D',$f[3])) { $bad=true; continue; }
            $key='i'.$f[9];
            if (isset($rows[$key])) { $bad=true; continue; }
            // TLS-port established is only a generic candidate signal; never an exact task/endpoint match.
            $rows[$key]=strtoupper($m[1])==='01BB' && strtoupper($f[3])==='01'?1:0;
        }
        return array($bad?'PART':'OK',$bad?array():$rows);
    }
    protected function snapshot($gen) {
        $this->deadline=$this->tick()+3.0;
        $s=$this->emptySnapshot(); $self=$this->readBound('/proc/self/stat',4096);
        $s['self']=$self[0]==='OK'?($this->statIdentity($self[1],null)!==false?'OK':'PART'):$self[0];
        $p=$this->listNumeric('/proc',self::MAX_PIDS); $s['proc']=$p[0]; $s['fd']='NONE';
        // Exact candidate names only. These are hypotheses, not DSM engine identification.
        $names=array('wget'=>'W','curl'=>'C','synodownload'=>'S','synodl'=>'S','synodlman'=>'S','downloadstation'=>'D','DownloadStation'=>'D');
        $candidates=array(); $flags=array(); $wanted=array();
        foreach ($p[1] as $pid) {
            if (!$this->budget()) { $s['proc']='PART'; break; }
            $co=$this->readBound('/proc/'.$pid.'/comm',64);
            if ($co[0]!=='OK') { $s['proc']='PART'; continue; }
            $name=trim($co[1]); if (!isset($names[$name])) continue;
            if (count($candidates)>=self::MAX_CANDIDATES) { $s['proc']='PART'; break; }
            $first=$this->procIdentity($pid); if ($first[0]!=='OK' || $first[1][3]!==$name) { $s['proc']='PART'; continue; }
            $fds=$this->listNumeric('/proc/'.$pid.'/fd',self::MAX_FDS); $fs=$fds[0]; $links=array();
            foreach ($fds[1] as $f) {
                $ln=$this->socketLink($pid,$f);
                if ($ln[0]!=='OK') { $fs=$this->mergeStatus($fs,$ln[0]); continue; }
                if ($ln[1]!=='') $links[$f]=$ln[1];
            }
            $second=$this->procIdentity($pid);
            if ($second[0]!=='OK' || $first[1][0]!==$second[1][0] || $first[1][1]!==$second[1][1] || $second[1][3]!==$name) { $s['proc']='PART'; $s['fd']=$this->mergeStatus($s['fd'],'PART'); continue; }
            $s['fd']=$this->mergeStatus($s['fd'],$fs);
            $candidates[]=array('pid'=>$pid,'start'=>$first[1][1],'flag'=>$names[$name],'comm'=>$name,'links'=>$links);
            foreach ($links as $inode) $wanted['i'.$inode]=true;
        }
        // Read bounded tables even if no candidate is visible, to distinguish access from absence.
        $rows=array();
        foreach (array(4=>'tcp',6=>'tcp6') as $family=>$table) {
            $v=$this->readBound('/proc/net/'.$table,self::NET_BYTES); $st=$v[0];
            if ($st==='OK') { $parsed=$this->netRows($v[1],$family,$wanted); $st=$parsed[0]; if ($st==='OK') foreach ($parsed[1] as $k=>$flag) { if (isset($rows[$k])) { $st='PART'; unset($rows[$k]); } else $rows[$k]=$flag; } }
            $s['net'.$family]=$st;
        }
        $stable=array();
        foreach ($candidates as $c) {
            $id=$this->procIdentity($c['pid']);
            if ($id[0]!=='OK' || $id[1][1]!==$c['start'] || $id[1][3]!==$c['comm']) { $s['proc']='PART'; $s['fd']=$this->mergeStatus($s['fd'],'PART'); continue; }
            $candidateSockets=array();
            foreach ($c['links'] as $fd=>$inode) {
                $ln=$this->socketLink($c['pid'],(string)$fd);
                if ($ln[0]!=='OK' || $ln[1]!==$inode) { $s['fd']=$this->mergeStatus($s['fd'],'PART'); continue; }
                $candidateSockets['i'.$inode]=true;
            }
            $final=$this->procIdentity($c['pid']);
            if ($final[0]!=='OK' || $final[1][1]!==$c['start'] || $final[1][3]!==$c['comm']) { $s['proc']='PART'; $s['fd']=$this->mergeStatus($s['fd'],'PART'); continue; }
            $s['ids'][]=hash('sha256',$gen.':'.$c['pid'].':'.$c['start']); $flags[$c['flag']]=true;
            if (in_array($final[1][2],array('T','t'),true)) ++$s['stopped'];
            if (in_array($final[1][2],array('Z','X','x'),true)) ++$s['zombie'];
            foreach ($candidateSockets as $k=>$one) $stable[$k]=true;
        }
        sort($s['ids']); $f=''; foreach (array('W','C','S','D') as $k) if (isset($flags[$k])) $f.=$k;
        $s['families']=$f===''?'Z':$f; $s['sockets']=count($stable);
        foreach ($stable as $k=>$one) if (isset($rows[$k])) { ++$s['links']; if ($rows[$k]===1) ++$s['tls']; }
        if (!$this->budget()) $s['proc']='PART';
        // A partial table can hide a second match; never count it as corroboration.
        if ($s['net4']!=='OK' || $s['net6']!=='OK') { $s['links']=0; $s['tls']=0; }
        return $s;
    }
    private function summary($s) {
        return 'SELF'.$s['self'].'-PROC'.$s['proc'].'-P'.count($s['ids']).'-K'.$s['families'].'-PS'.$s['stopped'].'-PZ'.$s['zombie'].'-FD'.$s['fd'].'-S'.$s['sockets'].'-N4'.$s['net4'].'-N6'.$s['net6'].'-L'.$s['links'].'-E'.$s['tls'];
    }
    private function delta($base,$s) {
        if ($base===null) return 'BASE0';
        if ($base['proc']!=='OK' || $s['proc']!=='OK') return 'DELTA_UNKNOWN';
        return 'NEW'.count(array_diff($s['ids'],$base['ids'])).'-GONE'.count(array_diff($base['ids'],$s['ids']));
    }
}
