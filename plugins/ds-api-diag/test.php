<?php
/** Offline tests: synthetic API responses and time, owned temporary directories only. */
require __DIR__.'/host.php';
class MockDiag extends SynoDSApiDiag {
    public $clock=1700000000;
    public $dir;
    public $queue=array();
    public $calls=array();
    public function __construct($url,$dir,$time,$queue=array()) { parent::__construct($url,'ignored','ignored',array()); $this->clock=$time; $this->dir=$dir; $this->queue=$queue; }
    protected function now(){return $this->clock;}
    protected function directory(){return $this->dir;}
    protected function request($path,$query){$this->calls[]=array($path,$query); if (!$this->queue) throw new Exception('unexpected request'); return array_shift($this->queue);}
    public function probe(){return $this->apiProbe();}
    public function guard($p,$q){return parent::request($p,$q);}
}
$n=0;$dirs=array();$t=1700000000;$base=SynoDSApiDiag::HOST;
function check($yes,$name){global $n; if(!$yes)throw new Exception('FAIL: '.$name); ++$n; echo "PASS $n $name\n";}
function fresh(){global $dirs; $d=sys_get_temp_dir().'/ds-api-test-'.uniqid('',true); $dirs[]=$d;return $d;}
function rmOwned($d){if(is_link($d)){unlink($d);return;}if(!is_dir($d))return;foreach(scandir($d) as $f){if($f==='.'||$f==='..')continue;$p=$d.'/'.$f;if(is_dir($p)&&!is_link($p))rmOwned($p);else unlink($p);}rmdir($d);}
function task($path,$dir,$time,$responses=array()){return new MockDiag(SynoDSApiDiag::HOST.$path,$dir,$time,$responses);}
function ret($o){return $o->GetDownloadInfo();}
function label($r,$s){return isset($r['filename'],$r['downloadurl']) && strpos($r['filename'],'AL1-'.$s)!==false && $r['downloadurl']===SynoDSApiDiag::MARKER;}
function waitMode($r,$m,$sec){return isset($r['count'],$r['isqueryagain'])&&$r['count']===$sec&&$r['isqueryagain']===$m;}
function http($body,$code=200){return array('kind'=>'OK','http'=>$code,'body'=>$body);}
function err($code){return http(json_encode(array('success'=>false,'error'=>array('code'=>$code))));}
function info($path='DownloadStation/task.cgi',$min=1,$max=1){return http(json_encode(array('success'=>true,'data'=>array('SYNO.DownloadStation.Task'=>array('path'=>$path,'minVersion'=>$min,'maxVersion'=>$max)))));}
function state($dir){return json_decode(file_get_contents($dir.'/state.json'),true);}
try {
check(SynoDSApiDiag::ORIGIN==='https://127.0.0.1:16885/webapi/','Owner fixed HTTPS port 16885');
$infoQ='api=SYNO.API.Info&version=1&method=query&query=SYNO.DownloadStation.Task';
$taskQ='api=SYNO.DownloadStation.Task&version=1&method=list&offset=0&limit=1';
$cases=array(
 array(array(info(),err(105)),'API-INFO_OK-TASK_AUTH_REQUIRED_E105-H200-VQ',2),
 array(array(info(),err(106)),'API-INFO_OK-TASK_AUTH_REQUIRED_E106-H200-VQ',2),
 array(array(info(),err(107)),'API-INFO_OK-TASK_AUTH_REQUIRED_E107-H200-VQ',2),
 array(array(info(),err(119)),'API-INFO_OK-TASK_AUTH_REQUIRED_E119-H200-VQ',2),
 array(array(info(),http('{"success":true,"data":{"tasks":[{"id":"DO_NOT_REPORT","title":"DO_NOT_REPORT"}]}}')),'API-INFO_OK-TASK_AUTH_CONTEXT_UNVERIFIED-H200-VQ',2),
 array(array(err(102),info('entry.cgi'),err(105)),'API-INFO_OK-TASK_AUTH_REQUIRED_E105-H200-VE',3),
 array(array(http('',404),info(),err(105)),'API-INFO_OK-TASK_AUTH_REQUIRED_E105-H200-VE',3),
 array(array(err(102),err(102)),'API-INFO_API_ABSENT-H200-VE',2),
 array(array(info('https://evil.test/task.cgi')),'API-INFO_PATH_UNSUPPORTED-VQ',1),
 array(array(info('../task.cgi')),'API-INFO_PATH_UNSUPPORTED-VQ',1),
 array(array(info('entry.cgi',2,2)),'API-INFO_VERSION_UNSUPPORTED-VQ',1),
 array(array(info('entry.cgi',0,1)),'API-INFO_VERSION_UNSUPPORTED-VQ',1),
 array(array(info('entry.cgi',1,0)),'API-INFO_VERSION_UNSUPPORTED-VQ',1),
 array(array(http('{"success":true,"data":{}}')),'API-INFO_TASK_ABSENT-VQ',1),
 array(array(http('bad json')),'API-INFO_JSON_INVALID-H200-VQ',1),
 array(array(http('<html><form>Login password</form></html>')),'API-INFO_AUTH_REQUIRED-H200-VQ',1),
 array(array(http('',401)),'API-INFO_AUTH_REQUIRED-H401-VQ',1),
 array(array(http('',403)),'API-INFO_AUTH_REQUIRED-H403-VQ',1),
 array(array(http('',302)),'API-INFO_REDIRECT-H302-VQ',1),
 array(array(http('',503)),'API-INFO_HTTP_FAILURE-H503-VQ',1),
 array(array(err(103)),'API-INFO_API_ERROR_E103-H200-VQ',1),
 array(array(array('kind'=>'TLS_VERIFY_E60','http'=>0,'body'=>'')),'API-INFO_TLS_VERIFY_E60-H0-VQ',1),
 array(array(array('kind'=>'TLS_VERIFY_E51','http'=>0,'body'=>'')),'API-INFO_TLS_VERIFY_E51-H0-VQ',1),
 array(array(array('kind'=>'TRANSPORT_E7','http'=>0,'body'=>'')),'API-INFO_TRANSPORT_E7-H0-VQ',1),
 array(array(array('kind'=>'TRANSPORT_E28','http'=>0,'body'=>'')),'API-INFO_TRANSPORT_E28-H0-VQ',1),
 array(array(array('kind'=>'CURL_NA','http'=>0,'body'=>'')),'API-INFO_CURL_NA-H0-VQ',1),
 array(array(http(str_repeat('x',32769))),'API-INFO_BODY_LIMIT-H200-VQ',1),
 array(array(info(),http('bad')),'API-INFO_OK-TASK_JSON_INVALID-H200-VQ',2),
 array(array(info(),err(102)),'API-INFO_OK-TASK_API_ABSENT-H200-VQ',2)
);
foreach($cases as $i=>$c){$d=fresh();$o=task('/q3-a/api/apirun01',$d,$t,$c[0]);$r=ret($o);check(label($r,$c[1])&&count($o->calls)===$c[2],'API classification '.($i+1));foreach($o->calls as $call){if(!in_array($call[1],array($infoQ,$taskQ),true))throw new Exception('unexpected query');}check(strpos(json_encode(state($d)),'DO_NOT_REPORT')===false,'API state sanitized '.($i+1));$p=task('/q3-a/api/apirun01',$d,$t+1);check(label(ret($p),$c[1].'-CACHED')&&!$p->calls,'API one-shot cache '.($i+1));}
$o=task('/q3-a/api/apirun01',fresh(),$t);check($o->guard('../evil',$infoQ)['kind']==='PATH_REJECTED','reject nonallowlisted path before transport');check($o->guard('query.cgi','api=SYNO.API.Auth&method=login')['kind']==='PATH_REJECTED','reject login before transport');check($o->guard('query.cgi',$taskQ)['kind']==='PATH_REJECTED','reject task on discovery path');
foreach(array('/r3-l/m1/12345678','/r3-l/m2/run00001?x=1','/r3-l/m1/run00001/extra','/q3-a/api/run00001/extra','/r3-l/continue/run00001/abc','/r3-l/report/run00001/12345678') as $path){$o=task($path,fresh(),$t);check(isset(ret($o)['error'])&&!$o->calls,'strict URL '.$path);}
$o=new MockDiag('https://1fichier.com/?Example123',fresh(),$t);check(isset(ret($o)['error'])&&!$o->calls,'production URL rejected');
foreach(array('m1'=>1,'m2'=>2) as $mode=>$m){$d=fresh();$path='/r3-l/'.$mode.'/run00001';$o=task($path,$d,$t);$r=ret($o);check(waitMode($r,$m,30)&&!$o->calls,'initial wait '.$mode);$g=state($d)['runs']['run00001']['gen'];$report='/r3-l/report/run00001/sample01';$q=task($report,$d,$t+1);check(label(ret($q),'REPORT-'.strtoupper($mode).'-A1-G'.$g.'-PH_WAIT-O1-C0-END_NONE-PREV_NONE'),'report initial '.$mode);$cb=$m===1?$path:'/r3-l/continue/run00001/'.$g;check($m===1?!isset($r['downloadurl']):$r['downloadurl']===$base.$cb,'callback URL contract '.$mode);$o=task($cb,$d,$t+10);check(waitMode(ret($o),$m,20),'no early terminal '.$mode);$o=task($cb,$d,$t+30);check(isset(ret($o)['error'])&&!$o->calls,'deliberate first error '.$mode);$o=task($report,$d,$t+31);$end=$m===1?'ORIGINAL':'CONT';check(strpos(ret($o)['filename'],'-PH_ERROR-')!==false&&state($d)['runs']['run00001']['end']===$end,'first terminal observed '.$mode);$o=task($path,$d,$t+32);$r=ret($o);$g2=state($d)['runs']['run00001']['gen'];check(waitMode($r,$m,30)&&$g!==$g2,'fresh second generation '.$mode);if($m===2){$before=file_get_contents($d.'/state.json');$o=task($cb,$d,$t+33);check(label(ret($o),'CONT_STALE')&&file_get_contents($d.'/state.json')===$before,'stale callback leaves new state untouched');}$cb2=$m===1?$path:'/r3-l/continue/run00001/'.$g2;$o=task($cb2,$d,$t+62);check(label(ret($o),'RESULT-'.strtoupper($mode).'-A2-G'.$g2.'-PH_HANDOFF-'),'second attempt marker '.$mode);$o=task($path,$d,$t+63);check(waitMode(ret($o),$m,30),'third original observed '.$mode);$g3=state($d)['runs']['run00001']['gen'];$o=task($m===1?$path:'/r3-l/continue/run00001/'.$g3,$d,$t+93);check(label(ret($o),'RESULT-'.strtoupper($mode).'-A3-'),'third handoff '.$mode);$o=task($path,$d,$t+94);check(label(ret($o),'ATTEMPT_LIMIT-'),'bounded attempts '.$mode);}
$d=fresh();$o=task('/r3-l/m2/run00001',$d,$t);ret($o);$o=task('/r3-l/m2/run00001',$d,$t+30);check(isset(ret($o)['error'])&&state($d)['runs']['run00001']['end']==='ORIGINAL','mode2 original fallback not mistaken for continuation');
$d=fresh();$o=task('/r3-l/m2/run00001',$d,$t);ret($o);$g=state($d)['runs']['run00001']['gen'];$o=task('/r3-l/continue/run00001/'.$g,$d,$t+14400);check(label(ret($o),'RUN_EXPIRED'),'expired continuation stops');$o=task('/r3-l/continue/run00001/'.$g,$d,$t+14401);check(label(ret($o),'CONT_UNKNOWN'),'missing continuation cannot create generation');
$d=fresh();$o=task('/r3-l/m1/run00001',$d,$t);ret($o);$o=task('/r3-l/m2/run00001',$d,$t+1);check(label(ret($o),'RUN_CONFLICT'),'mode conflict');$o=task('/q3-a/api/run00001',$d,$t+1);check(label(ret($o),'RUN_CONFLICT')&&!$o->calls,'API/lifecycle independent kinds');$o=task('/r3-l/m1/run00001',$d,$t-1);check(label(ret($o),'CLOCK_CHANGED'),'clock rollback');
$d=fresh();$o=task('/r3-l/m1/run00001',$d,$t);ret($o);$l=fopen($d.'/.lock','c+');flock($l,LOCK_EX);$o=task('/r3-l/m1/run00001',$d,$t+1);check(label(ret($o),'STATE_LOCK_BUSY'),'nonblocking contention');flock($l,LOCK_UN);fclose($l);file_put_contents($d.'/state.json','bad');$o=task('/r3-l/m1/run00001',$d,$t+1);check(label(ret($o),'STATE_INVALID'),'corrupt state fail closed');
$d=fresh();$o=task('/r3-l/m1/run00001',$d,$t);ret($o);chmod($d.'/state.json',0644);$o=task('/r3-l/m1/run00001',$d,$t+1);check(label(ret($o),'STATE_INVALID'),'wrong state mode');
$d=fresh();$o=task('/r3-l/m1/run00001',$d,$t);ret($o);$s=state($d);$s['runs']['run00001']['phase']='BOGUS';file_put_contents($d.'/state.json',json_encode($s));$o=task('/r3-l/m1/run00001',$d,$t+1);check(label(ret($o),'STATE_INVALID'),'state schema');
$d=fresh();mkdir($d,0700);$target=tempnam(sys_get_temp_dir(),'ds-test-');try{symlink($target,$d.'/state.json');$o=task('/r3-l/m1/run00001',$d,$t);check(label(ret($o),'STATE_INVALID')&&filesize($target)===0,'state symlink rejected');}finally{unlink($target);}
$d=fresh();$o=task('/r3-l/m2/run00001',$d,$t);ret($o);$g=state($d)['runs']['run00001']['gen'];$path='/r3-l/continue/run00001/'.$g;for($i=1;$i<=3;$i++){check(waitMode(ret(task($path,$d,$t+$i)),2,30-$i),'bounded early '.$i);}check(isset(ret(task($path,$d,$t+4))['error'])&&state($d)['runs']['run00001']['end']==='EARLY','early limit');
$d=fresh();for($i=0;$i<16;$i++)ret(task('/r3-l/m1/run'.sprintf('%05d',$i),$d,$t));check(label(ret(task('/r3-l/m1/run99999',$d,$t)),'RUN_CAPACITY'),'state record cap');
echo "PASS $n/$n assertions (offline; no live DSM or provider HTTP)\n";
}finally{foreach($dirs as $d)rmOwned($d);}
