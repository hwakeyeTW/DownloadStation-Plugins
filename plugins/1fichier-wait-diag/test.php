<?php
require __DIR__.'/host.php';
class WaitTest extends Syno1FichierWaitDiag {
    public $clock=100000; public $dir;
    protected function now(){return $this->clock;}
    protected function directory(){return $this->dir;}
}
$n=0;
function check($yes,$message){global $n;if(!$yes){fwrite(STDERR,"FAIL: $message\n");exit(1);} echo 'PASS '.(++$n).': '.$message."\n";}
$d=sys_get_temp_dir().'/a1-test-'.bin2hex(random_bytes(8));mkdir($d,0700);
register_shutdown_function(function()use($d){foreach(glob($d.'/*') as $p)unlink($p);if(is_file($d.'/.lock'))unlink($d.'/.lock');rmdir($d);});
function runCase($id,$time,$secs=15,$variant='plain',$domain='wait-diag.invalid',$dir=null){global $d;$h=new WaitTest('https://'.$domain.'/ds-1fichier/'.$variant.'/'.$secs.'/'.$id,'','',array());$h->dir=$dir===null?$d:$dir;$h->clock=$time;return $h->GetDownloadInfo();}
$r=runCase('run00001',100000);check($r===array('count'=>15,'isqueryagain'=>1,'isparalleldownload'=>0),'first return only wait fields');
$r=runCase('run00001',100010);check($r['count']===5&&!isset($r['downloadurl']),'early reentry cannot deliver success');
$r=runCase('run00001',100015);check($r['downloadurl']===Syno1FichierWaitDiag::MARKER&&strpos($r['filename'],'WAIT_OK-run00001-plain-REQ15-ELAPSED15-CALLS3')!==false,'fresh object after full wait produces fixed marker');
$r=runCase('run00001',100016);check(strpos($r['filename'],'RUN_ALREADY_DONE')!==false,'repeat does not succeed again');
$r=runCase('run00002',100015);check($r['count']===15,'different run isolated');
$r=runCase('run00002',100015,60);check(strpos($r['filename'],'STATE_MISMATCH')!==false,'same run cannot switch case');
$r=runCase('run00003',100000,60,'url','example.com');check($r['count']===60&&$r['downloadurl']==='https://wait-diag.invalid/no-download','fallback wait URL is non-downloadable');
$r=runCase('run00003',100060,60,'url','example.com');check(strpos($r['filename'],'WAIT_OK')!==false,'fallback case reentry');
$r=runCase('run00004',100000,1800);check($r['count']===1800,'long wait not sleep');
$r=runCase('run00004',101800,1800);check(strpos($r['filename'],'ELAPSED1800')!==false,'long wait reentry');
runCase('run00005',100000);$r=runCase('run00005',104000);check(strpos($r['filename'],'STATE_EXPIRED')!==false,'expired state no pass');
runCase('run00006',100000);unlink($d.'/run00006.json');$r=runCase('run00006',100020);check($r['count']===15&&!isset($r['downloadurl']),'lost state starts wait, never pass');
runCase('run00007',100000);runCase('run00007',100001);runCase('run00007',100002);$r=runCase('run00007',100003);check(strpos($r['filename'],'EARLY_REENTRY_LIMIT')!==false,'early reentry bounded');
$r=runCase('run00007',100015);check(strpos($r['filename'],'RUN_ALREADY_DONE')!==false,'exhausted run cannot pass');
file_put_contents($d.'/run00008.json','bad');$r=runCase('run00008',100000);check(strpos($r['filename'],'STATE_MISMATCH')!==false,'malformed state');
$r=runCase('run00009',100000,15,'plain','example.com','/dev/null/never');check(strpos($r['filename'],'STATE_DIRECTORY_ERROR')!==false,'unavailable state');
$r=runCase('run00010',100000,15,'plain','evil.test');check(isset($r['error']),'reject external domain');
$r=runCase('run00010',100000,30);check(isset($r['error']),'reject unexpected wait duration');
$lk=fopen($d.'/.lock','c+');flock($lk,LOCK_EX);$r=runCase('run00011',100000);check(strpos($r['filename'],'STATE_BUSY')!==false,'lock contention nonblocking');flock($lk,LOCK_UN);fclose($lk);
check((fileperms($d.'/run00001.json')&0777)===0600,'private state permissions');
$r=runCase('run00012',100000,15,'name');check($r['count']===15&&$r['filename']==='A1-WAIT-PENDING.txt'&&!isset($r['downloadurl']),'filename-only fallback still cannot deliver a file');
$r=runCase('run00012',100015,15,'name');check(strpos($r['filename'],'WAIT_OK')!==false,'filename-only fallback reentry');
runCase('run00014',100000);$r=runCase('run00014',100015,15,'plain','example.com');check(strpos($r['filename'],'STATE_MISMATCH')!==false,'same run cannot switch diagnostic domain');
// Confirm framework constants rather than hard-coded fallback keys.
define('DOWNLOAD_COUNT','DS_COUNT');define('DOWNLOAD_ISQUERYAGAIN','DS_QUERY');define('DOWNLOAD_ISPARALLELDOWNLOAD','DS_PARALLEL');define('DOWNLOAD_URL','DS_URL');define('DOWNLOAD_FILENAME','DS_FILENAME');define('INFO_NAME','DS_NAME');
$h=new WaitTest('https://wait-diag.invalid/ds-1fichier/plain/15/run00013','','',array('DS_NAME'=>'diag'));$h->dir=$d;$r=$h->GetDownloadInfo();check($r['DS_COUNT']===15&&$r['DS_QUERY']===1&&$r['DS_PARALLEL']===0&&$r['DS_NAME']==='diag','uses injected DSM constant keys and host name');
