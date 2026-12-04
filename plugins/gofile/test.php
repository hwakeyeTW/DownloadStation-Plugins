<?php
require __DIR__ . '/host.php';
class TestHost extends SynoFileHostingGofile {
    public $calls = array();
    public $events = array();
    public $responses = array();
    public $dir;
    public $clock = 14400;
    protected function requestApi($path, $method = 'GET', $headers = array()) {
        $this->calls[] = array($path, $method, $headers);
        return array_shift($this->responses);
    }
    protected function stateDirectory() { return $this->dir; }
    protected function cookieDirectory() { return $this->dir; }
    public $probes = array();
    public $probeModes = array();
    public $probeResponse = array('http'=>206,'errno'=>0,'headersOk'=>true,'seen'=>true,'stopped'=>false,'bytes'=>1,'type'=>'application/zip','range'=>'bytes 0-0/24600000000','length'=>'1');
    protected function transferProbe($url,$cookie) { $this->probes[] = array($url,$cookie); $this->probeModes[] = fileperms($cookie)&0777; return $this->probeResponse; }
    protected function now() { return $this->clock; }
    protected function diagnostic($stage) { $this->events[] = $stage; }
    public function hashFor($token, $time) { return $this->websiteToken($token, $time); }
}
$n = 0;
function check($cond, $msg) {
    global $n;
    if (!$cond) { fwrite(STDERR, "FAIL: $msg\n"); exit(1); }
    $n++; echo "PASS: $msg\n";
}
function makeDir() {
    $dir = sys_get_temp_dir().'/gofile-test-'.bin2hex(random_bytes(12));
    mkdir($dir, 0700);
    return $dir;
}
function testHost($dir, $responses, $url = 'https://gofile.io/d/AbC123xy?ds_cookie=group_guest') {
    $h = new TestHost($url, 'ignored', 'ignored-personal-token', array());
    $h->dir = $dir; $h->responses = $responses; return $h;
}
function ok($d, $metadata = array()) { return array('status'=>'ok','data'=>$d,'metadata'=>$metadata); }
$guest = ok(array('tier'=>'guest','token'=>'mock-token-example'));
$id = 'd4c5e6f7-a8b9-4c0d-9e1f-2a3b4c5d6e7f';
$f = array('type'=>'file','id'=>$id,'name'=>'測試.zip','size'=>'24600000000','link'=>'https://store-1.gofile.io/download/web/'.$id.'/test.zip');
$dir = makeDir(); $dirs = array($dir);
register_shutdown_function(function() use (&$dirs) { foreach($dirs as $d) { foreach(glob($d.'/*') as $p) unlink($p); rmdir($d); } });
$h = testHost($dir, array($guest,ok($f)));
$r = $h->GetDownloadInfo();
check($r['downloadurl']===$f['link'] && $r['filename']===$f['name'], 'single file Unicode');
check($h->calls[0][0]==='/accounts' && $h->calls[0][1]==='POST', 'create one guest');
check($h->calls[1][0]==='/contents/AbC123xy?contentFilter=&page=1&pageSize=2&sortField=createTime&sortDirection=-1', 'bounded listing');
check(in_array('Authorization: Bearer mock-token-example',$h->calls[1][2],true) && in_array('X-BL: en-US',$h->calls[1][2],true), 'guest headers not personal token');
check(in_array('X-Website-Token: '.$h->hashFor('mock-token-example',14400),$h->calls[1][2],true), 'website header');
check($h->hashFor('mock-token-example',14400)==='3cbf72ec2e78272350337e636976dc96667a2be497c7881cd2a17f618c842260', 'independent SHA-256 test vector');
check($h->hashFor('mock-token-example',14399)!==$h->hashFor('mock-token-example',14400) && $h->hashFor('mock-token-example',14400)===$h->hashFor('mock-token-example',28799), '4 hour rotation');
check((fileperms($dir.'/session.json')&0777)===0600, 'session file permission');
check((fileperms($r['cookiepath'])&0777)===0640 && strpos(file_get_contents($r['cookiepath']),"store-1.gofile.io\tFALSE\t/\tTRUE\t")!==false && strpos(file_get_contents($r['cookiepath']),"\taccountToken\tmock-token-example\n")!==false, 'cookie exact host path secure and permissions');
$h2 = testHost($dir,array(ok($f))); $r2=$h2->GetDownloadInfo();
check(count($h2->calls)===1 && $h2->calls[0][1]==='GET', 'reuse guest across tasks');
check($r2['cookiepath']!==$r['cookiepath'], 'unique cookie files');
check($h2->Verify()===5 && count($h2->calls)===1, 'no account verification network');
$folder=array('type'=>'folder','public'=>true,'childrenCount'=>1,'children'=>array($id=>$f));
$h=testHost($dir,array(ok($folder,array('hasNextPage'=>false,'totalCount'=>1)))); check($h->GetDownloadInfo()['filename']===$f['name'],'single child folder');
$h=testHost($dir,array(ok($folder,array('hasNextPage'=>true)))); check($h->GetDownloadInfo()['error']===116,'pagination rejected');
$folder['childrenCount']=2; $h=testHost($dir,array(ok($folder))); check($h->GetDownloadInfo()['error']===116,'multi child rejected');
$folder['childrenCount']=1; $folder['public']=false; $h=testHost($dir,array(ok($folder))); check($h->GetDownloadInfo()['error']===116,'private folder rejected');
$folder['public']=true; $folder['children']=array(array('type'=>'folder')); $h=testHost($dir,array(ok($folder))); check($h->GetDownloadInfo()['error']===116,'nested folder rejected');
foreach(array('http://gofile.io/d/AbC123xy','https://gofile.io.evil.test/d/AbC123xy','https://gofile.io@evil.test/d/AbC123xy','https://gofile.io:444/d/AbC123xy','https://gofile.io/d/../abc','https://gofile.io/d/AbC123xy/extra') as $url) {
    $h=testHost($dir,array(ok($f)),$url); check($h->GetDownloadInfo()['error']===116 && !$h->calls,'invalid input rejected');
}
foreach(array('https://evil.test/download/web/'.$id.'/x','https://store.gofile.io.evil.test/download/web/'.$id.'/x','http://store.gofile.io/download/web/'.$id.'/x','https://store.gofile.io/download/web/wrong-id/x','https://api.gofile.io/download/web/'.$id.'/x','https://store.gofile.io/download/direct/'.$id.'/x') as $link) {
    $bad=$f; $bad['link']=$link; $h=testHost($dir,array(ok($bad))); check($h->GetDownloadInfo()===array('error'=>116),'untrusted link rejected');
}
foreach(array('error-notFound'=>114,'error-notPremium'=>115,'error-passwordRequired'=>116,'error-notOwner'=>116) as $status=>$code) {
    $h=testHost($dir,array(array('status'=>$status))); check($h->GetDownloadInfo()['error']===$code && count($h->calls)===1,'reject '.$status.' without retry');
}
$h=testHost($dir,array(array('status'=>'error-rateLimit'))); check($h->GetDownloadInfo()===array('error'=>116) && count($h->calls)===1 && in_array('RATE_LIMIT_STOP',$h->events,true),'stop on rate limit');
$h=testHost($dir,array(ok($f))); check($h->GetDownloadInfo()===array('error'=>116) && !$h->calls,'900 second cooldown');
$h=testHost($dir,array(ok($f))); $h->clock=15300; check($h->GetDownloadInfo()['filename']===$f['name'] && count($h->calls)===1,'after cooldown same guest');
$dir=makeDir(); $dirs[]=$dir;
$h=testHost($dir,array(false)); check($h->GetDownloadInfo()===array('error'=>116) && count($h->calls)===1,'network error at creation');
$h=testHost($dir,array($guest,ok($f))); check($h->GetDownloadInfo()===array('error'=>116) && !$h->calls,'failed creation cooldown');
$dir=makeDir(); $dirs[]=$dir;
$h=testHost($dir,array(ok(array('tier'=>'premium','token'=>'mock-token-example')))); check($h->GetDownloadInfo()===array('error'=>116) && count($h->calls)===1,'reject non-guest response');
$dir=makeDir(); $dirs[]=$dir;
$h=testHost($dir,array(ok(array('tier'=>'guest','token'=>"bad\r\nheader")))); check($h->GetDownloadInfo()===array('error'=>116) && count($h->calls)===1,'reject unsafe token');
$dir=makeDir(); $dirs[]=$dir;
$h=testHost($dir,array($guest,ok($f))); $h->GetDownloadInfo(); $h=testHost($dir,array(false)); check($h->GetDownloadInfo()===array('error'=>116) && count($h->calls)===1,'network error at listing');
$dir=makeDir(); $dirs[]=$dir;
$h=testHost($dir,array($guest,ok($f)),'https://gofile.io/d/AbC123xy?ds_probe=1');
check($h->GetDownloadInfo()===array('error'=>116) && !$h->calls && count(glob($dir.'/*'))===0 && in_array('PROBE_REACHED',$h->events,true),'dispatch probe is local only');
check(in_array('MODULE_CONSTRUCTED',$h->events,true) && in_array('GET_DOWNLOAD_INFO_ENTER',$h->events,true),'entry markers');
$h=testHost($dir,array($guest,ok($f)),'https://gofile.io/d/AbC123xy?ds_cookie=group_guest');
check($h->GetDownloadInfo()['filename']===$f['name'] && in_array('DOWNLOAD_HANDOFF_READY',$h->events,true),'actual supplied share format accepted in fixture');
$h=testHost($dir,array(array('status'=>'ok','data'=>array('type'=>'folder','childrenCount'=>2,'children'=>array($f)))));
check($h->GetDownloadInfo()===array('error'=>116) && in_array('UNSUPPORTED_CONTENT_STRUCTURE',$h->events,true),'unsupported folder stage');
class ExceptionHost extends TestHost { protected function requestApi($path,$method='GET',$headers=array()) { throw new RuntimeException('secret test string'); } }
$h=new ExceptionHost('https://gofile.io/d/AbC123xy?ds_cookie=group_guest','','',array()); $h->dir=$dir;
check($h->GetDownloadInfo()===array('error'=>116) && in_array('RUNTIME_EXCEPTION',$h->events,true),'runtime exception mapped to error');
check(strpos(implode(' ',$h->events),'secret test string')===false,'exception content excluded from diagnostic');
// v0.2.2 GUI probes must have no API side effects.
class LocalProbeHost extends TestHost {
    public $ext = true;
    public $storage = true;
    protected function extensionsReady() { return $this->ext; }
    protected function storageReady() { return $this->storage; }
}
$h=new LocalProbeHost('https://gofile.io/d/AbC123xy?ds_probe=2','','',array());
check($h->GetDownloadInfo()===array('error'=>114) && !$h->calls,'v022 dispatch probe distinct, local only');
$h=new LocalProbeHost('https://gofile.io/d/AbC123xy?ds_probe=local','','',array());
check($h->GetDownloadInfo()===array('error'=>114) && !$h->calls,'local prerequisites pass');
$h->ext=false; check($h->GetDownloadInfo()===array('error'=>115) && !$h->calls,'local extensions missing');
$h->ext=true; $h->storage=false; check($h->GetDownloadInfo()===array('error'=>116) && !$h->calls,'local storage failure');
class StorageProbeHost extends TestHost { protected function extensionsReady() { return true; } }
$dir=makeDir(); $dirs[]=$dir;
$h=new StorageProbeHost('https://gofile.io/d/AbC123xy?ds_probe=local','','',array()); $h->dir=$dir;
check($h->GetDownloadInfo()===array('error'=>114) && !$h->calls && !glob($dir.'/*'),'real temporary write, lock, read, cleanup');
$h->dir=$dir.'/missing'; check($h->GetDownloadInfo()===array('error'=>116) && !$h->calls,'real storage check fails safely');
$h=testHost($dir,array($guest,ok($f)),'https://gofile.io/d/AbC123xy?ds_diag=1');
$r=$h->GetDownloadInfo();
check($r['downloadurl']==='https://gofile.io/d/AbC123xy' && strpos($r['filename'],'GF030-PHP')===0 && strpos($r['filename'],'DOWNLOAD_HANDOFF_READY')!==false && !isset($r['cookiepath']),'diagnostic success hands off only public HTML marker, no cookie');
check(!glob($dir.'/gf030_cookie_*') && is_file($dir.'/session.json'),'diagnostic cookie cleaned and guest retained');
check(strpos($r['filename'],'mock-token-example')===false && strpos($r['filename'],$f['name'])===false,'diagnostic filename has no token or payload filename');
$h=testHost($dir,array(array('status'=>'error-notPremium')),'https://gofile.io/d/AbC123xy?ds_diag=1');
$r=$h->GetDownloadInfo(); check(strpos($r['filename'],'GUEST_WEB_ACCESS_REJECTED')!==false && strpos($r['filename'],'CONTENT_STATUS_NOT_PREMIUM')!==false && count($h->calls)===1,'diagnostic maps explicit server rejection without retry');
$h=testHost($dir,array(array('status'=>'secret-remote-value')),'https://gofile.io/d/AbC123xy?ds_diag=1');
$r=$h->GetDownloadInfo(); check(strpos($r['filename'],'CONTENT_STATUS_OTHER')!==false && strpos($r['filename'],'secret-remote-value')===false,'diagnostic does not echo unknown remote status');
$h=testHost($dir,array(false),'https://gofile.io/d/AbC123xy?ds_diag=1');
$r=$h->GetDownloadInfo(); check(strpos($r['filename'],'NETWORK_OR_RESPONSE_FAILED')!==false && !isset($r['cookiepath']),'diagnostic maps request failure');
$h=new ExceptionHost('https://gofile.io/d/AbC123xy?ds_diag=1','','',array()); $h->dir=$dir;
$r=$h->GetDownloadInfo(); check(strpos($r['filename'],'RUNTIME_EXCEPTION')!==false && strpos($r['filename'],'secret')===false,'diagnostic handles exception without leaking message');
$dir=makeDir(); $dirs[]=$dir;
$h=testHost($dir,array(false),'https://gofile.io/d/AbC123xy?ds_diag=1');
$r=$h->GetDownloadInfo(); check(strpos($r['filename'],'GUEST_SESSION_FAILED')!==false && strpos($r['filename'],'GUEST_RESPONSE_INVALID')!==false,'diagnostic guest initialization failure');
$h=testHost($dir,array($guest,ok($f)),'https://gofile.io/d/AbC123xy?ds_diag=1');
$r=$h->GetDownloadInfo(); check(strpos($r['filename'],'SESSION_COOLDOWN')!==false && !$h->calls,'diagnostic respects existing cooldown');
$h=testHost($dir,array(),'https://example.test/d/AbC123xy?ds_diag=1'); check($h->GetDownloadInfo()===array('error'=>116) && !$h->calls,'no diagnostic carrier for foreign input');
// Simulate the documented INFO_NAME helper without assuming its presence.
define('INFO_NAME','name');
$dir=makeDir(); $dirs[]=$dir;
$h=new TestHost('https://gofile.io/d/AbC123xy?ds_cookie=group_guest','','',array('name'=>'gofile')); $h->dir=$dir; $h->responses=array($guest,ok($f));
$r=$h->GetDownloadInfo(); check(isset($r['name']) && $r['name']==='gofile' && $r['downloadurl']===$f['link'],'optional native INFO_NAME handoff');
// v0.2.3: stage-specific, no-API local-only diagnostic.
$dir=makeDir(); $dirs[]=$dir;
$h=new StorageProbeHost('https://gofile.io/d/AbC123xy?ds_localdiag=1','','',array()); $h->dir=$dir;
$r=$h->GetDownloadInfo();
check(strpos($r['filename'],'GF030-PHP')===0 && strpos($r['filename'],'LOCAL_CHECKS_PASSED-IO_OK-TMP_NOT_RUN')!==false && !$h->calls && !isset($r['cookiepath']) && !glob($dir.'/*'),'local report success and no account/cookie/network calls');
$h=new LocalProbeHost('https://gofile.io/d/AbC123xy?ds_localdiag=1','','',array()); $h->ext=false;
$r=$h->GetDownloadInfo(); check(strpos($r['filename'],'LOCAL_EXTENSION_FAILED')!==false && !$h->calls,'local report missing extensions');
class FailedStorageReport extends TestHost {
    protected function extensionsReady() { return true; }
    protected function stateDirectory() { return false; }
    protected function checkStorageFile($dir,$prefix) { return false; }
}
$h=new FailedStorageReport('https://gofile.io/d/AbC123xy?ds_localdiag=1','','',array());
$r=$h->GetDownloadInfo(); check(strpos($r['filename'],'LOCAL_STORAGE_FAILED')!==false && !$h->calls && !isset($r['cookiepath']),'local failure is distinct without guest calls');
$h=new StorageProbeHost('https://gofile.io/d/AbC123xy?ds_probe=dir','','',array()); $h->dir=$dir;
check($h->GetDownloadInfo()===array('error'=>114) && !$h->calls,'directory-only fallback probe');
$h->dir=false; check($h->GetDownloadInfo()===array('error'=>116) && !$h->calls,'directory-only failure');
$h=new StorageProbeHost('https://gofile.io/d/AbC123xy?ds_probe=tmp','','',array());
check($h->GetDownloadInfo()===array('error'=>114) && !$h->calls,'literal /tmp fallback probe');
$h=new StorageProbeHost('https://gofile.io/d/AbC123xy?ds_localdiag=1','','',array()); $h->dir=$dir.'/missing';
$r=$h->GetDownloadInfo(); check(strpos($r['filename'],'IO_PATH_FALLBACK')!==false || strpos($r['filename'],'IO_TEMP_CREATE_FAIL')!==false,'failed temp directory or fallback reported');
check(strpos($r['filename'],'TMP_OK')!==false && !$h->calls,'independent /tmp diagnostic reports success');
$alias=$dir.'/../'.basename($dir); $h->dir=$alias;
$r=$h->GetDownloadInfo(); check(strpos($r['filename'],'IO_PATH_ALIAS')!==false || strpos($r['filename'],'IO_OK')!==false,'canonical path alias distinguished if tempnam normalizes');
$h=new StorageProbeHost('https://example.test/d/AbC123xy?ds_localdiag=1','','',array());
check($h->GetDownloadInfo()===array('error'=>116) && !$h->calls,'local report rejects foreign URL');
// v0.2.5: size checks use decimal strings, not 32-bit integers.
$dir=makeDir(); $dirs[]=$dir;
$h=testHost($dir,array($guest,ok($f))); $r=$h->GetDownloadInfo();
check(count($h->probes)===1 && $h->probes[0]===array($f['link'],$r['cookiepath']),'probe uses exactly the cookie file and URL handed to DSM');
check(in_array('EXPECTED_BYTES_24600000000',$h->events,true) && in_array('TRANSFER_RANGE_OK',$h->events,true),'large file range validated');
$cases=array(
 array(array('http'=>302),'TRANSFER_REDIRECT'),
 array(array('http'=>403),'TRANSFER_ACCESS_REJECTED'),
 array(array('http'=>200,'type'=>'text/html','length'=>'3407'),'TRANSFER_NOT_BINARY'),
 array(array('type'=>'application/json'),'TRANSFER_NOT_BINARY'),
 array(array('range'=>'bytes 0-0/3407'),'TRANSFER_SIZE_MISMATCH'),
 array(array('range'=>'bytes 1-1/24600000000'),'TRANSFER_SIZE_MISMATCH'),
 array(array('length'=>'2'),'TRANSFER_SIZE_MISMATCH'),
 array(array('seen'=>false),'TRANSFER_EMPTY'),
 array(array('errno'=>60),'TRANSFER_TRANSPORT_FAILED'),
 array(array('headersOk'=>false),'TRANSFER_NOT_BINARY'),
 array(array('http'=>200,'length'=>'3407','stopped'=>true,'errno'=>23),'TRANSFER_SIZE_MISMATCH'),
 array(array('http'=>206,'stopped'=>true,'errno'=>23),'TRANSFER_TRANSPORT_FAILED')
);
foreach($cases as $case) {
    $h=testHost($dir,array(ok($f))); $h->probeResponse=array_merge($h->probeResponse,$case[0]);
    $before=glob($dir.'/gf030_cookie_*'); $r=$h->GetDownloadInfo();
    check($r===array('error'=>116) && in_array($case[1],$h->events,true) && $before===glob($dir.'/gf030_cookie_*'),'reject '.$case[1].' and remove rejected cookie');
}
$h=testHost($dir,array(ok($f))); $h->probeResponse=array_merge($h->probeResponse,array('http'=>200,'length'=>'24600000000','stopped'=>true,'errno'=>23,'bytes'=>0));
check(isset($h->GetDownloadInfo()['cookiepath']) && in_array('TRANSFER_LENGTH_OK',$h->events,true),'range ignored: exact full length plus deliberate body abort');
$bad=$f; unset($bad['size']); $h=testHost($dir,array(ok($bad)));
check($h->GetDownloadInfo()===array('error'=>116) && !$h->probes && in_array('TRANSFER_SIZE_UNKNOWN',$h->events,true),'missing expected size fails closed before transfer');
$h=testHost($dir,array(ok($f)),'https://gofile.io/d/AbC123xy?ds_diag=1'); $h->probeResponse['http']=302; $r=$h->GetDownloadInfo();
check(strpos($r['filename'],'TRANSFER_REDIRECT')!==false && strpos($r['filename'],'EXPECTED_BYTES_24600000000')!==false && !isset($r['cookiepath']),'GUI diagnostic includes redirect and size, never cookie');
$h=testHost($dir,array(ok($f))); $h->probeResponse['http']=429;
check($h->GetDownloadInfo()===array('error'=>116) && in_array('TRANSFER_RATE_LIMIT',$h->events,true),'transfer rate limit stops');
$h=testHost($dir,array(ok($f))); check($h->GetDownloadInfo()===array('error'=>116) && !$h->calls && !$h->probes,'transfer rate limit cooldown, no new guest');
// Retired public echo-service probes never invoke API or handoff.
$dir=makeDir(); $dirs[]=$dir;
foreach(array('https://gofile.io/d/DSProbe6?ds_handoff=control','https://gofile.io/d/DSProbe6?ds_handoff=cookie','https://gofile.io/d/DSProbe6?ds_handoff=ua','https://gofile.io/d/DSProbe7','https://gofile.io/d/DSProbe8?ds_handoff=group','https://gofile.io/d/DSProbe8?ds_cleanup=1','https://gofile.io/d/AbC123xy?ds_handoff=cookie') as $url) {
    $h=testHost($dir,array(),$url); check($h->GetDownloadInfo()===array('error'=>116) && !$h->calls && !$h->probes && !glob($dir.'/*'),'retired echo or old cleanup URL rejected');
}
// v0.3.0: install-selected 0644 compatibility; exact legacy choices still supported.
$dir=makeDir(); $dirs[]=$dir;
foreach(array('?ds_cookie=0644','?ds_cookie=public_guest&other=1','?ds_cookie=group_guest#fragment') as $suffix) {
    $h=testHost($dir,array($guest,ok($f)),'https://gofile.io/d/AbC123xy'.$suffix);
    check($h->GetDownloadInfo()===array('error'=>116) && !$h->calls && !$h->probes && !glob($dir.'/*'),'unapproved or ambiguous mode rejected before network');
}
$h=testHost($dir,array($guest,ok($f)),'https://gofile.io/d/AbC123xy?ds_cookie=group_guest');
$r=$h->GetDownloadInfo(); $groupJar=$r['cookiepath'];
check((fileperms($groupJar)&0777)===0640 && $h->probeModes===array(0600),'explicit group handoff; preflight remains private');
$h=testHost($dir,array(ok($f)),'https://gofile.io/d/AbC123xy?ds_cookie=public_guest');
$r=$h->GetDownloadInfo(); $publicJar=$r['cookiepath'];
check((fileperms($publicJar)&0777)===0644 && $h->probeModes===array(0600) && count($h->calls)===1,'explicit public handoff; reuse guest and private preflight');
check((fileperms($dir.'/session.json')&0777)===0600,'cached session never broadened');
check(strpos(file_get_contents($publicJar),"store-1.gofile.io\tFALSE\t/\tTRUE\t")!==false && strpos(file_get_contents($publicJar),'ignored-personal-token')===false,'host-only root-path guest cookie, no supplied account credentials');
check(strpos($r['downloadurl'],'mock-token-example')===false,'credential never placed in download URL');
$h=testHost($dir,array(ok($f)),'https://gofile.io/d/AbC123xy?ds_cookie=public_guest'); $h->probeResponse['http']=302;
$before=glob($dir.'/gf030_cookie_*');
check($h->GetDownloadInfo()===array('error'=>116) && $h->probeModes===array(0600) && $before===glob($dir.'/gf030_cookie_*'),'public mode failure deletes private preflight jar');
class FailedModeHost extends TestHost { protected function setHandoffMode($path,$mode) { return false; } }
$h=new FailedModeHost('https://gofile.io/d/AbC123xy?ds_cookie=public_guest','','',array()); $h->dir=$dir; $h->responses=array(ok($f));
check($h->GetDownloadInfo()===array('error'=>116) && $before===glob($dir.'/gf030_cookie_*'),'permission change failure stops and cleans up');
$h=testHost($dir,array(ok($f)),'https://gofile.io/d/AbC123xy');
$r=$h->GetDownloadInfo(); $normalJar=$r['cookiepath'];
check($r['downloadurl']===$f['link'] && $r['filename']===$f['name'] && (fileperms($normalJar)&0777)===0644 && $h->probeModes===array(0600),'ordinary URL uses install-selected compatibility with private preflight');
check(count($h->calls)===1 && $h->calls[0][1]==='GET' && (fileperms($dir.'/session.json')&0777)===0600,'normal URL reuses private cached guest');
$h=testHost($dir,array(ok($f)),'https://gofile.io/d/AbC123xy?ds_diag=1'); $r=$h->GetDownloadInfo();
check(!isset($r['cookiepath']) && strpos($r['filename'],'GF030-PHP')===0 && $h->probeModes===array(0600),'diagnostics never broaden or hand off token');
$synthetic=$dir.'/gf028_cookie_old'; file_put_contents($synthetic,'old version marker');
file_put_contents($dir.'/unrelated','preserve me');
symlink($dir.'/unrelated',$dir.'/gf030_cookie_symlink');
link($dir.'/unrelated',$dir.'/gf030_cookie_hardlink');
$h=testHost($dir,array(),'https://gofile.io/d/DSProbe9?ds_cleanup=1'); $r=$h->GetDownloadInfo();
check($r['filename']==='GF030-CLEANUP-REMOVED3-SKIPPED2.html' && !$h->calls && !$h->probes,'explicit cleanup removes only own regular versioned handoff jars');
check(!file_exists($groupJar) && !file_exists($publicJar) && !file_exists($normalJar) && is_file($synthetic) && is_file($dir.'/session.json') && file_get_contents($dir.'/unrelated')==='preserve me' && is_link($dir.'/gf030_cookie_symlink'),'cleanup preserves state, old version jars, symlinks and unrelated data');
foreach(array('https://gofile.io/d/DSProbe9?ds_cleanup=1&x=1','https://gofile.io/d/DSProbe8?ds_handoff=group#x','https://gofile.io/d/AbC123xy?ds_cleanup=1') as $url) {
    $h=testHost($dir,array(),$url); check($h->GetDownloadInfo()===array('error'=>116) && !$h->calls,'cleanup requires exact synthetic URL');
}
echo "$n checks passed\n";
