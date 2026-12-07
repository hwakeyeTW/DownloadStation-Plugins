<?php
/** Offline tests; no actual /proc enumeration or network calls. */
require __DIR__.'/host.php';
define('INFO_NAME','name');
define('DOWNLOAD_URL','downloadurl');
define('DOWNLOAD_FILENAME','filename');
define('DOWNLOAD_COUNT','count');
define('DOWNLOAD_ISQUERYAGAIN','isqueryagain');
define('DOWNLOAD_ISPARALLELDOWNLOAD','isparalleldownload');
define('DOWNLOAD_ERROR','error');
$pass=0; $fail=0; $dirs=array();
function check($ok,$name) { global $pass,$fail; if ($ok) { ++$pass; echo 'PASS '.$name."\n"; } else { ++$fail; echo 'FAIL '.$name."\n"; } }
function rootDir() { global $dirs; $p=tempnam(sys_get_temp_dir(),'t1test-'); unlink($p); mkdir($p,0700); $p=realpath($p); $dirs[]=$p; return $p; }
function cleanDir($p) { if (is_link($p)||!is_dir($p)) { if (file_exists($p)||is_link($p)) unlink($p); return; } foreach (scandir($p) as $n) if ($n!=='.'&&$n!=='..') cleanDir($p.'/'.$n); rmdir($p); }
register_shutdown_function(function(){ global $dirs; foreach($dirs as $d) cleanDir($d); });
function statRow($pid,$comm,$start,$state='S') { $f=array_fill(0,19,'0'); $f[18]=(string)$start; return $pid.' ('.$comm.') '.$state.' '.implode(' ',$f)."\n"; }
function netHeader($v6=false) { return ' sl local_address '.($v6?'remote_address':'rem_address').' st tx_queue rx_queue tr tm->when retrnsmt uid timeout inode'."\n"; }
function netRow($inode,$port='01BB',$state='01',$v6=false) { $addr=$v6?str_repeat('0',32):'010200C0'; return ' 0: '.$addr.':A001 '.$addr.':'.$port.' '.$state.' 00000000:00000000 00:00000000 00000000 1000 0 '.$inode.' 1 0000 100 0 0 10 0'."\n"; }
class MockT1 extends SynoDSTransferDiag {
    public $dir; public $time; public $disabled=array(); public $reads=array(); public $lists=array(); public $fds=array(); public $calls=array(); public $statSequences=array(); public $fdSequences=array(); public $ticks=0; public $step=0;
    public function __construct($path,$dir,$time,$hi=array('name'=>'ds-transfer-diag')) { parent::__construct($path,'ignored-user','ignored-password',$hi); $this->dir=$dir; $this->time=$time; $this->reads=array('/proc/self/stat'=>array('OK',statRow('9','php',100)), '/proc/net/tcp'=>array('OK',netHeader()), '/proc/net/tcp6'=>array('OK',netHeader(true))); $this->lists=array('/proc'=>array('OK',array())); }
    protected function directory(){ return $this->dir; }
    protected function now(){ return $this->time; }
    protected function tick(){ $this->ticks+=$this->step; return 100.0+$this->ticks; }
    protected function has($name){ return !in_array($name,$this->disabled,true)&&parent::has($name); }
    protected function readBound($path,$max){ $this->calls[]=array('read',$path,$max); if(isset($this->statSequences[$path])&&count($this->statSequences[$path])) return array_shift($this->statSequences[$path]); if (!isset($this->reads[$path])) return array('DENY',''); $v=$this->reads[$path]; return strlen($v[1])>$max?array('PART',''):$v; }
    protected function listNumeric($path,$max){ $this->calls[]=array('list',$path,$max); if(!isset($this->lists[$path])) return array('DENY',array()); $v=$this->lists[$path]; return count($v[1])>$max?array('PART',array_slice($v[1],0,$max)):$v; }
    protected function socketLink($pid,$fd){ $p=$pid.'/'.$fd; $this->calls[]=array('fd',$p); if(isset($this->fdSequences[$p])&&count($this->fdSequences[$p])) return array_shift($this->fdSequences[$p]); return isset($this->fds[$p])?$this->fds[$p]:array('DENY',''); }
    public function snap(){ return $this->snapshot(str_repeat('a',64)); }
    public function candidate($pid='23',$name='wget',$start=500,$state='S',$inode='654321') { $this->lists['/proc'][1][]=$pid; $this->reads['/proc/'.$pid.'/comm']=array('OK',$name."\n"); $this->reads['/proc/'.$pid.'/stat']=array('OK',statRow($pid,$name,$start,$state)); $this->lists['/proc/'.$pid.'/fd']=array('OK',array('4')); $this->fds[$pid.'/4']=array('OK',$inode); }
}
function task($d,$t,$path,$hi=array('name'=>'ds-transfer-diag')) { return new MockT1('https://ds-transfer-diag.invalid/q3-t1/'.$path,$d,$t,$hi); }
function marker($r,$part){ return isset($r['downloadurl'],$r['filename'])&&$r['downloadurl']===SynoDSTransferDiag::MARKER&&strpos($r['filename'],$part)!==false&&strlen($r['filename'])<=200&&preg_match('/\AT1-[A-Za-z0-9_-]+\.txt\z/D',$r['filename'])===1; }
function waiting($r,$n){ return isset($r['count'],$r['isqueryagain'],$r['isparalleldownload'])&&$r['count']===$n&&$r['isqueryagain']===1&&$r['isparalleldownload']===1&&!isset($r['downloadurl']); }
function state($d){ return json_decode(file_get_contents($d.'/state.json'),true); }
function setState($d,$s){ file_put_contents($d.'/state.json',json_encode($s)); chmod($d.'/state.json',0600); }
function ready($d,$t,$run='run00001') { $a=task($d,$t,'cap/'.$run.'/leader')->GetDownloadInfo(); $b=task($d,$t+30,'cap/'.$run.'/leader')->GetDownloadInfo(); $c=task($d,$t+31,'cap/'.$run.'/peer')->GetDownloadInfo(); return waiting($a,30)&&marker($b,'CAP-TMP1-LOCK1-REENTRY1')&&marker($c,'CAP-PEER-TMP1-LOCK1-SHARE1'); }
$t=1700000000;
$d=rootDir();
foreach(array('http://ds-transfer-diag.invalid/q3-t1/cap/run00001/leader','https://ds-transfer-diag.invalid.evil.test/q3-t1/cap/run00001/leader','https://ds-transfer-diag.invalid:443/q3-t1/cap/run00001/leader','https://ds-transfer-diag.invalid/q3-t1/cap/run00001/leader?x=1','https://ds-transfer-diag.invalid/q3-t1/start/run00001/peer','https://ds-transfer-diag.invalid/q3-t1/cap/run00001/xxx','https://ds-transfer-diag.invalid/q3-t1/cap/12345678/leader','https://ds-transfer-diag.invalid/q3-t1/observe/run00001/12345678','https://ds-transfer-diag.invalid/q3-t1/observe/run00001/short','https://ds-transfer-diag.invalid/q3-t1/start/../../etc','https://1fichier.com/?Example12345') as $u){$a=new MockT1($u,$d,$t);check(isset($a->GetDownloadInfo()['error'])&&!file_exists($d.'/state.json')&&!$a->calls,'reject invalid URL '.count($a->calls));}
$a=task($d,$t,'cap/run00001/leader'); $a->disabled=array('flock'); check(marker($a->GetDownloadInfo(),'STATE_FUNCTION_NA')&&!file_exists($d.'/state.json'),'missing required function');
$a=task($d,$t,'cap/run00001/leader');check(waiting($a->GetDownloadInfo(),30)&&!$a->calls,'CAP first native wait no snapshot');
$s=state($d);$gen=substr($s['runs']['run00001']['gen'],0,12);check((fileperms($d.'/state.json')&0777)===0600&&(fileperms($d.'/.lock')&0777)===0600,'private state and lock');
$l=fopen($d.'/.lock','c+');check(flock($l,LOCK_EX|LOCK_NB),'lock released across native wait');
check(marker(task($d,$t+1,'cap/run00001/peer')->GetDownloadInfo(),'STATE_LOCK_BUSY'),'nonblocking lock busy');flock($l,LOCK_UN);fclose($l);
check(marker(task($d,$t+2,'cap/run00001/peer')->GetDownloadInfo(),'SHARE1-REENTRY0-G'.$gen),'peer reads same generation before leader returns');
check(marker(task($d,$t+3,'cap/run00001/peer')->GetDownloadInfo(),'CAP_PEER_DUPLICATE'),'peer duplicate');
check(waiting(task($d,$t+10,'cap/run00001/leader')->GetDownloadInfo(),20),'early leader remains waiting');
$a=task($d,$t+30,'cap/run00001/leader',array('name'=>'ds-transfer-diag','task_id'=>'PRIVATE_ID','unknown'=>'SECRET_VALUE'));$r=$a->GetDownloadInfo();check(marker($r,'REENTRY1-SHARE1-G'.$gen)&&marker($r,'TASKP')&&strpos($r['filename'],'PRIVATE_ID')===false&&strpos($r['filename'],'SECRET_VALUE')===false,'elapsed reentry and presence-only HostInfo');
check(marker(task($d,$t+31,'cap/run00001/leader')->GetDownloadInfo(),'CAP_LEADER_DUPLICATE'),'leader duplicate');
check(marker(task($d,$t+31,'start/run00001')->GetDownloadInfo(),'BASELINE_REQUIRED'),'START needs baseline');
$a=task($d,$t+31,'observe/run00001/sample001');$r=$a->GetDownloadInfo();check(marker($r,'OBS-BASE-UNKNOWN')&&marker($r,'EP_UNBOUND-TERM0')&&marker($r,'N1-'),'idle baseline not asserted idle');
check(marker(task($d,$t+32,'observe/run00001/sample001')->GetDownloadInfo(),'OBS_DUPLICATE'),'duplicate sample');
check(marker(task($d,$t+32,'observe/run00001/sample002')->GetDownloadInfo(),'OBS_TOO_SOON'),'sampling interval enforced');
$a=task($d,$t+32,'start/run00001');$r=$a->GetDownloadInfo();check(isset($r['downloadurl'],$r['filename'])&&$r['downloadurl']===SynoDSTransferDiag::PAYLOAD&&$r['filename']==='T1-PAYLOAD-run00001.tar.xz'&&$r['isparalleldownload']===1,'fixed target native handoff');
$s=state($d);check($s['runs']['run00001']['started']===$t+32&&$s['runs']['run00001']['expected']===2801444&&$s['runs']['run00001']['payload']===SynoDSTransferDiag::PAYLOAD_SHA256,'handoff saved before return');
check(marker(task($d,$t+33,'start/run00001')->GetDownloadInfo(),'START_DUPLICATE'),'START cannot replay');
$a=task($d,$t+62,'observe/run00001/sample002');$a->candidate();$a->reads['/proc/net/tcp']=array('OK',netHeader().netRow('654321'));$r=$a->GetDownloadInfo();check(marker($r,'OBS-AFTER-UNKNOWN')&&marker($r,'P1-KW-PS0-PZ0-FDOK-S1-N4OK-N6OK-L1-E1')&&marker($r,'NEW1-GONE0-EP_UNBOUND-TERM0'),'active candidate not task proof');check(strpos($r['filename'],'654321')===false&&strpos(file_get_contents($d.'/state.json'),'654321')===false&&strpos(file_get_contents($d.'/state.json'),'https://')===false,'no raw socket, endpoint or URL in stored state/marker');
$a=task($d,$t+92,'observe/run00001/sample003');$r=$a->GetDownloadInfo();check(marker($r,'OBS-AFTER-UNKNOWN')&&marker($r,'EP_UNBOUND-TERM0'),'absence does not confirm completion');
foreach(array(4,5,6) as $n)check(marker(task($d,$t+92+30*($n-3),'observe/run00001/sample00'.$n)->GetDownloadInfo(),'OBS-AFTER-UNKNOWN'),'sample '.$n);
check(marker(task($d,$t+220,'observe/run00001/sample007')->GetDownloadInfo(),'OBS_LIMIT'),'six-sample cap');
check(marker(task($d,$t+181,'observe/run00001/sample008')->GetDownloadInfo(),'CLOCK_CHANGED'),'clock rollback');
check(marker(task($d,$t+14400,'start/run00001')->GetDownloadInfo(),'RUN_EXPIRED')&&!isset(state($d)['runs']['run00001']),'lazy expiry no payload replay');
check(marker(task($d,$t+14401,'start/run00001')->GetDownloadInfo(),'RUN_UNKNOWN'),'missing run cannot hand off');
$d=rootDir();check(marker(task($d,$t,'cap/run00002/peer')->GetDownloadInfo(),'RUN_UNKNOWN'),'peer cannot invent state');check(waiting(task($d,$t,'cap/run00002/leader')->GetDownloadInfo(),30),'new run');
for($i=1;$i<=3;++$i)check(waiting(task($d,$t+$i,'cap/run00002/leader')->GetDownloadInfo(),30-$i),'bounded early call '.$i);
check(marker(task($d,$t+4,'cap/run00002/leader')->GetDownloadInfo(),'CAP_EARLY_LIMIT'),'fourth early call stops');check(marker(task($d,$t+31,'cap/run00002/leader')->GetDownloadInfo(),'RUN_INVALID'),'invalid run cannot revive');
$d=rootDir();for($i=1;$i<=8;++$i)check(waiting(task($d,$t,'cap/run0000'.$i.'/leader')->GetDownloadInfo(),30),'run slot '.$i);check(marker(task($d,$t,'cap/run00009/leader')->GetDownloadInfo(),'RUN_CAPACITY'),'eight-run cap');
$d=rootDir();chmod($d,0755);check(marker(task($d,$t,'cap/run00001/leader')->GetDownloadInfo(),'STATE_DIRECTORY'),'reject nonprivate dir');chmod($d,0700);
$d=rootDir();$other=rootDir();$link=$d.'/alias';symlink($other,$link);check(marker(task($link,$t,'cap/run00001/leader')->GetDownloadInfo(),'STATE_DIRECTORY'),'reject symlink directory');
$d=rootDir();symlink($other.'/.lock',$d.'/.lock');check(marker(task($d,$t,'cap/run00001/leader')->GetDownloadInfo(),'STATE_LOCK'),'reject symlink lock');
$d=rootDir();file_put_contents($d.'/.lock','');chmod($d.'/.lock',0644);check(marker(task($d,$t,'cap/run00001/leader')->GetDownloadInfo(),'STATE_LOCK'),'reject permissive lock');
$d=rootDir();symlink($other.'/state.json',$d.'/state.json');check(marker(task($d,$t,'cap/run00001/leader')->GetDownloadInfo(),'STATE_INVALID'),'reject symlink state');
foreach(array('broken',str_repeat('x',65537),'{}') as $raw){$d=rootDir();file_put_contents($d.'/state.json',$raw);chmod($d.'/state.json',0600);check(marker(task($d,$t,'cap/run00001/leader')->GetDownloadInfo(),'STATE_INVALID'),'reject malformed or oversized state');}
$d=rootDir();check(ready($d,$t),'sequential CAP leader/peer flow');$s=state($d);$s['runs']['run00001']['expected']=123;setState($d,$s);check(marker(task($d,$t+32,'start/run00001')->GetDownloadInfo(),'STATE_INVALID'),'reject invalid payload state');
$d=rootDir();check(ready($d,$t),'second independent run');chmod($d.'/state.json',0644);check(marker(task($d,$t+32,'observe/run00001/sample001')->GetDownloadInfo(),'STATE_INVALID'),'reject permissive state');
// Synthetic proc source cases, independent of state and without real system enumeration.
$a=task(rootDir(),$t,'cap/run00001/leader');$s=$a->snap();check($s['self']==='OK'&&$s['proc']==='OK'&&$s['fd']==='NONE'&&$s['net4']==='OK'&&$s['net6']==='OK'&&!$s['ids'],'empty visible process set is not a terminal signal');
$a=task(rootDir(),$t,'cap/run00001/leader');$a->lists['/proc']=array('DENY',array());$a->reads['/proc/self/stat']=array('DENY','');$a->reads['/proc/net/tcp']=array('DENY','');$a->reads['/proc/net/tcp6']=array('NA','');$s=$a->snap();check($s['self']==='DENY'&&$s['proc']==='DENY'&&$s['net4']==='DENY'&&$s['net6']==='NA','denied sources remain explicit');
$a=task(rootDir(),$t,'cap/run00001/leader');$a->candidate('23','unrelated-wget');$s=$a->snap();check(!$s['ids']&&$s['fd']==='NONE'&&!in_array(array('list','/proc/23/fd',64),$a->calls,true),'no substring process match or unrelated fd reads');
$a=task(rootDir(),$t,'cap/run00001/leader');$a->candidate();$a->lists['/proc/23/fd']=array('DENY',array());$s=$a->snap();check(count($s['ids'])===1&&$s['fd']==='DENY'&&$s['sockets']===0,'fd permission denied distinct from no process');
$a=task(rootDir(),$t,'cap/run00001/leader');$a->candidate();$a->reads['/proc/net/tcp6']=array('OK',netHeader(true).netRow('654321','01BB','01',true));$s=$a->snap();check($s['net6']==='OK'&&$s['links']===1&&$s['tls']===1,'IPv6 header and socket correlation candidate');
$a=task(rootDir(),$t,'cap/run00001/leader');$a->candidate();$a->reads['/proc/net/tcp']=array('OK',netHeader().netRow('888888'));$s=$a->snap();check($s['sockets']===1&&$s['links']===0&&$s['tls']===0,'unrelated socket discarded');
$a=task(rootDir(),$t,'cap/run00001/leader');$a->candidate('23','wget',500,'T');$a->reads['/proc/net/tcp']=array('OK',netHeader().netRow('654321','01BB','08'));$s=$a->snap();check($s['stopped']===1&&$s['links']===1&&$s['tls']===0,'stopped process and closing TCP not completion');
$a=task(rootDir(),$t,'cap/run00001/leader');$a->candidate('23','wget',500,'Z');$a->fds['23/4']=array('OK','');$s=$a->snap();check($s['zombie']===1&&$s['sockets']===0,'zombie candidate not completion');
$a=task(rootDir(),$t,'cap/run00001/leader');$a->candidate();$a->statSequences['/proc/23/stat']=array(array('OK',statRow('23','wget',500)),array('OK',statRow('23','wget',501)));$s=$a->snap();check($s['proc']==='PART'&&!$s['ids']&&!$s['links'],'PID reuse during fd scan');
$a=task(rootDir(),$t,'cap/run00001/leader');$a->candidate();$a->statSequences['/proc/23/stat']=array(array('OK',statRow('23','wget',500)),array('OK',statRow('23','wget',500)),array('OK',statRow('23','wget',500)),array('OK',statRow('23','wget',501)));$s=$a->snap();check($s['proc']==='PART'&&!$s['ids']&&!$s['sockets'],'PID reuse after final descriptor check');
$a=task(rootDir(),$t,'cap/run00001/leader');$a->candidate();$a->reads['/proc/23/stat']=array('OK',statRow('23','other',500));$s=$a->snap();check($s['proc']==='PART'&&!$s['ids'],'candidate name race');
$a=task(rootDir(),$t,'cap/run00001/leader');$a->candidate();$a->fdSequences['23/4']=array(array('OK','654321'),array('OK','222222'));$a->reads['/proc/net/tcp']=array('OK',netHeader().netRow('654321'));$s=$a->snap();check($s['fd']==='PART'&&!$s['sockets']&&!$s['links'],'socket changes during sample');
$a=task(rootDir(),$t,'cap/run00001/leader');$a->candidate();$a->reads['/proc/net/tcp']=array('OK',netHeader().str_repeat('x',131073));$s=$a->snap();check($s['net4']==='PART'&&!$s['links'],'bounded net table');
$a=task(rootDir(),$t,'cap/run00001/leader');$a->candidate();$a->reads['/proc/net/tcp']=array('OK',netHeader().netRow('654321').netRow('654321'));$s=$a->snap();check($s['net4']==='PART'&&!$s['links'],'duplicate inode ambiguity');
$a=task(rootDir(),$t,'cap/run00001/leader');$a->candidate();$a->reads['/proc/net/tcp']=array('OK',netHeader().netRow('654321'));$a->reads['/proc/net/tcp6']=array('OK',netHeader(true).netRow('654321','01BB','01',true));$s=$a->snap();check($s['net6']==='PART'&&!$s['links'],'cross-table duplicate ambiguity');
$a=task(rootDir(),$t,'cap/run00001/leader');$a->candidate();$a->reads['/proc/23/stat']=array('OK','short');$s=$a->snap();check($s['proc']==='PART'&&!$s['ids'],'malformed proc stat');
$a=task(rootDir(),$t,'cap/run00001/leader');for($i=1;$i<=9;++$i)$a->candidate((string)(20+$i),'wget',500+$i,'S',(string)(100+$i));$s=$a->snap();check($s['proc']==='PART'&&count($s['ids'])===8,'candidate scan cap');
$a=task(rootDir(),$t,'cap/run00001/leader');$a->candidate();$a->lists['/proc/23/fd']=array('OK',array_map('strval',range(0,64)));$s=$a->snap();check($s['fd']==='PART','fd scan cap');
$a=task(rootDir(),$t,'cap/run00001/leader');$a->lists['/proc']=array('OK',array_map('strval',range(1,513)));$s=$a->snap();check($s['proc']==='PART','PID scan cap');
$a=task(rootDir(),$t,'cap/run00001/leader');$a->candidate();$a->step=4;$s=$a->snap();check($s['proc']==='PART'&&!$s['ids'],'soft time budget');
// All mock reads are limited to approved proc paths and no task/control API.
foreach($a->calls as $call) check($call[0]!=='read'||preg_match('~^/proc/(?:self/stat|net/tcp6?|[0-9]+/(?:comm|stat))$~',$call[1])===1,'approved probe path');
// Exercise the actual bounded filesystem reader/enumerator on owned synthetic files.
class BoundedIOTest extends SynoDSTransferDiag {
    public function __construct(){parent::__construct('', '', '', array());}
    public function localRead($path,$max){$r=new ReflectionProperty('SynoDSTransferDiag','deadline');$r->setAccessible(true);$r->setValue($this,microtime(true)+3);return $this->readBound($path,$max);}
    public function localList($path,$max){$r=new ReflectionProperty('SynoDSTransferDiag','deadline');$r->setAccessible(true);$r->setValue($this,microtime(true)+3);return $this->listNumeric($path,$max);}
}
$d=rootDir();$io=new BoundedIOTest();file_put_contents($d.'/fixture','abcd');
check($io->localRead($d.'/fixture',4)===array('OK','abcd'),'actual bounded read exact length');
check($io->localRead($d.'/fixture',3)===array('PART',''),'actual bounded read truncation');
check($io->localRead($d.'/missing',4)===array('DENY',''),'actual bounded read inaccessible');
foreach(array('1','2','3','other') as $n)file_put_contents($d.'/'.$n,'');
$r=$io->localList($d,3);sort($r[1]);check($r===array('OK',array('1','2','3')),'actual numeric enumeration');
$r=$io->localList($d,2);check($r[0]==='PART'&&count($r[1])===2,'actual numeric enumeration cap');
// Structural uncertainty is retained after a new candidate vanishes, even with complete tables.
$d=rootDir();check(ready($d,$t),'candidate disappearance sequence CAP');
$a=task($d,$t+32,'observe/run00001/sample001');$a->candidate();check(marker($a->GetDownloadInfo(),'OBS-BASE-UNKNOWN'),'candidate baseline');
$a=task($d,$t+33,'start/run00001');$a->candidate();$r=$a->GetDownloadInfo();check($r['downloadurl']===SynoDSTransferDiag::PAYLOAD,'candidate start');
$a=task($d,$t+62,'observe/run00001/sample002');$r=$a->GetDownloadInfo();check(marker($r,'NEW0-GONE1-EP_UNBOUND-TERM0'),'candidate disappearance remains UNKNOWN');
echo "RESULT $pass PASS / $fail FAIL\n"; exit($fail?1:0);
