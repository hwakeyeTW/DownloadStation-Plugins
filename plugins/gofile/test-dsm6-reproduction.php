<?php
require __DIR__ . '/host.php';
class ReproductionHost extends SynoFileHostingGofile {
    public $calls=array();
    public $events=array();
    public $responses=array();
    protected function diagnostic($stage) { $this->events[]=$stage; }
    protected function extensionsReady() { return true; }
    protected function requestApi($path,$method='GET',$headers=array()) {
        $this->calls[]=array($path,$method);
        return array_shift($this->responses);
    }
    protected function transferProbe($url,$cookie) { return array('http'=>206,'errno'=>0,'headersOk'=>true,'seen'=>true,'stopped'=>false,'bytes'=>1,'type'=>'application/zip','range'=>'bytes 0-0/24600000000','length'=>'1'); }
    public function baseForTest() { return $this->stateBase(); }
}
$n=0;
function verify($v,$message) { global $n; if (!$v) { fwrite(STDERR,"FAIL: $message\n"); exit(1); } $n++; echo "PASS: $message\n"; }
// Dedicated disposable test environment only. No real Gofile calls.
// The runner refuses to run if the actual per-UID state path already exists.
if (!function_exists('posix_geteuid') || posix_geteuid()===0 || getenv('GF_REPRO')!=='1') exit(2);
$dir='/tmp/gofile_ds_guest_v2_'.posix_geteuid();
if (file_exists($dir) || is_link($dir)) exit(3);
$cleanup=false;
register_shutdown_function(function() use ($dir,&$cleanup) {
    if (!$cleanup || !is_dir($dir) || is_link($dir)) return;
    foreach (glob($dir.'/gf030_cookie_*') as $p) unlink($p);
    if (is_file($dir.'/session.json')) unlink($dir.'/session.json');
    rmdir($dir);
});
$old=sys_get_temp_dir();
verify($old!=='/tmp','legacy default differs from /tmp');
$p=@tempnam($old,'gf030_old_');
// PHP versions differ: a failed base may fall back to another path. Do not
// claim reproduction of the precise old return value unless it is false.
if ($p!==false) { @unlink($p); }
verify($p===false || dirname($p)!==$old,'legacy default cannot provide file in requested base');
echo 'Legacy tempnam result: '.($p===false?'false':'fallback path (not identical to DSM failure)')."\n";
$h=new ReproductionHost('https://gofile.io/d/AbC123xy?ds_localdiag=1','','',array());
verify($h->baseForTest()==='/tmp','new base ignores invalid PHP default');
$cleanup=true;
$r=$h->GetDownloadInfo();
verify(strpos($r['filename'],'LOCAL_CHECKS_PASSED-IO_OK-TMP_NOT_RUN')!==false && !$h->calls,'production local diagnostic succeeds under non-root');
verify(is_dir($dir) && (fileperms($dir)&0777)===0700 && fileowner($dir)===posix_geteuid(),'production private directory owner and mode');
$id='d4c5e6f7-a8b9-4c0d-9e1f-2a3b4c5d6e7f';
$file=array('type'=>'file','id'=>$id,'name'=>'mock.zip','size'=>'24600000000','link'=>'https://store-1.gofile.io/download/web/'.$id.'/mock.zip');
$h=new ReproductionHost('https://gofile.io/d/AbC123xy?ds_diag=1','','',array());
$h->responses=array(array('status'=>'ok','data'=>array('tier'=>'guest','token'=>'mock-token-example')),array('status'=>'ok','data'=>$file));
$r=$h->GetDownloadInfo();
verify(strpos($r['filename'],'DOWNLOAD_HANDOFF_READY')!==false && count($h->calls)===2 && !isset($r['cookiepath']),'mock API diagnostic reaches handoff');
verify(is_file($dir.'/session.json') && (fileperms($dir.'/session.json')&0777)===0600 && !glob($dir.'/gf030_cookie_*'),'private guest state retained and diagnostic cookie removed');
$h=new ReproductionHost('https://gofile.io/d/AbC123xy','','',array());
$h->responses=array(array('status'=>'ok','data'=>$file));
$r=$h->GetDownloadInfo();
verify($r['downloadurl']===$file['link'] && $r['filename']===$file['name'] && count($h->calls)===1 && $h->calls[0][1]==='GET','normal mock handoff reuses guest without creating account');
verify(isset($r['cookiepath']) && dirname($r['cookiepath'])==='/tmp' && (fileperms($r['cookiepath'])&0777)===0644,'production compatibility cookie mode and top-level /tmp path');
unlink($r['cookiepath']);
echo "$n DSM6 reproduction checks passed\n";
