<?php
require __DIR__.'/host.php';
class SiteTest extends Syno1FichierSiteDiag {
    public $responses=array(); public $calls=array(); public $events=array(); public $dns=true;
    protected function request($url,$post=null,$metadata=false){$this->calls[]=array($url,$post,$metadata);return array_shift($this->responses);}
    protected function resolve($host){return $this->dns?'8.8.8.8':false;}
    protected function diagnostic($s){$this->events[]=$s;}
}
$n=0;
function check($yes,$message){global $n;if(!$yes){fwrite(STDERR,"FAIL: $message\n");exit(1);}echo 'PASS '.(++$n).': '.$message."\n";}
function response($html,$code=200,$location='',$retry='',$cookie=false){return array('code'=>$code,'body'=>$html,'location'=>$location,'retry'=>$retry,'cookie'=>$cookie);}
function site($responses,$url='https://1fichier.com/?AbCd123456&af=12345'){$h=new SiteTest($url,'ignored','ignored-secret',array());$h->responses=$responses;return $h;}
function diag($r,$s){return isset($r['downloadurl'],$r['filename'])&&$r['downloadurl']===Syno1FichierSiteDiag::MARKER&&strpos($r['filename'],$s)!==false;}
$meta='<table><tr><td>File name:</td><td>測試 &amp; file.zip</td></tr><tr><td>Size :</td><td>24600000000 bytes</td></tr></table>';
$form='<form method="post" action=""><input type="hidden" name="adz" value="a.12"><input type="submit" name="submit" value="Download"></form>';
$form2='<form method="post"><input type="hidden" name="t" value="12345678"><input type="checkbox" name="save"><button type="submit">Show the download link</button></form>';
$link='https://a-b.1fichier.com/MockDirect123';$anchor='<a href="'.$link.'">Click here to download</a>';
$h=site(array(response($meta.$form,200,'','',true),response($anchor)));$r=$h->GetDownloadInfo();
check($r['downloadurl']===$link&&$r['filename']==='測試 & file.zip'&&$r['isparalleldownload']===0,'historic form, Unicode and large size, native handoff');
check(count($h->calls)===2&&$h->calls[0][0]==='https://1fichier.com/?AbCd123456&af=12345'&&$h->calls[1][1]===array('adz'=>'a.12','submit'=>'Download'),'original affiliate query and observed POST fields');
check(in_array('SESSION_COOKIE_SEEN',$h->events,true)&&in_array('HANDOFF_WITHOUT_COOKIE_TRIAL',$h->events,true)&&!isset($r['cookiepath']),'anonymous in-memory session, explicit cookie-less trial');
check(!in_array($link,array_column($h->calls,0),true),'no HEAD/Range/GET of direct URL');
$h=site(array(response($meta.'<form method="POST"><button>Free Download</button></form>'),response($form2),response($anchor)),'https://1fichier.com/?AbCd123456');$r=$h->GetDownloadInfo();
check($r['downloadurl']===$link&&$h->calls[1][1]===array()&&$h->calls[2][1]===array('t'=>'12345678'),'normal two-stage form, no guessed or optional save field');
$h=site(array(response($meta.$form),response('',302,$link)));check($h->GetDownloadInfo()['downloadurl']===$link&&count($h->calls)===2,'known redirect handed off without fetch');
$h=site(array(response($form),response('https://1fichier.com/?AbCd123456;Large.zip;24600000000;OK'),response($anchor)));$r=$h->GetDownloadInfo();check($r['filename']==='Large.zip'&&$h->calls[1][0]==='https://1fichier.com/check_links.pl','bounded metadata fallback, no integer conversion');
$h=site(array(response($form),response('https://1fichier.com/?WrongID;Large.zip;1;OK')));check(diag($h->GetDownloadInfo(),'UNKNOWN_METADATA')&&count($h->calls)===2,'metadata must bind to share');
foreach(array('http://1fichier.com/?AbCd123456','https://1fichier.com.evil.test/?AbCd123456','https://1fichier.com@evil.test/?AbCd123456','https://1fichier.com:443/?AbCd123456','https://1fichier.com/?AbCd123456&af=1&af=2','https://1fichier.com/?AbCd123456&other=1','https://1fichier.com/?AbCd123456#x','https://1fichier.com/?abc%20def') as $u){$h=site(array(),$u);check(isset($h->GetDownloadInfo()['error'])&&!$h->calls,'reject malformed or untrusted URL');}
foreach(array(array(response('<p>You must wait 30 minutes</p>'),'WAIT_REQUIRED_S1800'),array(response('<p>Vous devez attendre encore 4 minutes</p>'),'WAIT_REQUIRED_S240'),array(response('<script>var count = 15;</script>'.$form),'WAIT_REQUIRED_S15'),array(response('<div class="g-recaptcha"></div>'.$form),'CAPTCHA_REQUIRED'),array(response('<input type="password">'.$form),'ACCESS_RESTRICTED'),array(response('<p>Only premium users</p>'),'ACCESS_RESTRICTED'),array(response('<p>IP Locked</p>'),'RATE_LIMIT_OR_WAIT'),array(response('',429,'','90'),'WAIT_REQUIRED_S90'),array(response('',429),'RATE_LIMIT'),array(response('',404),'FILE_NOT_FOUND'),array(response('',403),'ACCESS_RESTRICTED'),array(response('',503),'HTTP_503'),array(response('unknown html'),'UNKNOWN_FORM'),array(response('<!--'.$form.'-->'),'UNKNOWN_FORM'),array(response('<script>'.json_encode($form).'</script>'),'UNKNOWN_FORM'),array(response($meta.str_replace('action=""','action="https://evil.test/"',$form)),'UNKNOWN_FORM'),array(response($meta.str_replace('name="adz"','name="unknown"',$form)),'UNKNOWN_FORM'),array(response($meta.str_replace('name="adz"','name="adz" name="t"',$form)),'UNKNOWN_FORM'),array(response($meta.$form.$form),'UNKNOWN_FORM'),array(array('error'=>'CURL_ERRNO_6'),'CURL_ERRNO_6'),array(array('error'=>'CURL_ERRNO_60'),'CURL_ERRNO_60'),array(array('error'=>'NON_HTML_RESPONSE'),'NON_HTML_RESPONSE'),array(array('error'=>'PAGE_TOO_LARGE'),'PAGE_TOO_LARGE')) as $c){$h=site(array($c[0]));$r=$h->GetDownloadInfo();check(diag($r,$c[1])&&count($h->calls)===1,'stop safely: '.$c[1]);}
foreach(array('https://evil.test/x','https://a-b.1fichier.com.evil.test/x','http://a-b.1fichier.com/x','https://a-b.1fichier.com:443/x','https://a-b.1fichier.com/x?token=bad','https://a-b.1fichier.com@127.0.0.1/x') as $u){$h=site(array(response($meta.$form),response('',302,$u)));check(diag($h->GetDownloadInfo(),'UNKNOWN_REDIRECT')&&count($h->calls)===2,'unknown redirect rejected');}
$h=site(array(response($meta.$form),response($anchor)));$h->dns=false;check(diag($h->GetDownloadInfo(),'DIRECT_DNS_OR_ADDRESS_REJECTED'),'unsafe direct address stops');
$h=site(array(response(str_replace('測試 &amp; file.zip','../evil.zip',$meta).$form),response('AbCd123456;../evil.zip;123;OK')));check(diag($h->GetDownloadInfo(),'UNKNOWN_METADATA'),'unsafe filename not handed off');
$h=site(array(response($meta.$form),response('<p>You must wait 12 minutes</p>')));$r=$h->GetDownloadInfo();check(diag($r,'WAIT_REQUIRED_S720')&&count($h->calls)===2,'wait after POST stops; no automatic retry');
$h=site(array(response($meta.$form),response($form2),response($form2)));check(diag($h->GetDownloadInfo(),'NO_DIRECT_URL')&&count($h->calls)===3,'form transitions bounded');
$h=site(array(response($meta.$form),response('<a href="https://unknown.test/SECRET">Click here to download</a>')));$r=$h->GetDownloadInfo();check(diag($r,'UNKNOWN_DOWNLOAD_HOST_OR_LINK')&&strpos(json_encode(array($r,$h->events)),'SECRET')===false&&strpos(json_encode(array($r,$h->events)),'AbCd123456')===false,'diagnostics do not leak identifiers or target');
$h=new Syno1FichierSiteDiag('https://1fichier.com/?AbCd123456','','',array());if(!function_exists('curl_init'))check(diag($h->GetDownloadInfo(),'CURL_UNAVAILABLE'),'real runtime missing cURL reported without network');
$h=site(array(response("\xff".$form)));check(diag($h->GetDownloadInfo(),'INVALID_PAGE_ENCODING'),'invalid encoding rejected');
$h=site(array(response($meta.str_replace('method="post"','method="post" onsubmit="return verify();"',$form))));check(diag($h->GetDownloadInfo(),'UNKNOWN_FORM')&&count($h->calls)===1,'unknown JavaScript form submission not simulated');
$h=site(array(response($meta.str_replace('value="Download"','value="Download" onclick="verify();"',$form))));check(diag($h->GetDownloadInfo(),'UNKNOWN_FORM')&&count($h->calls)===1,'unknown interactive button not simulated');
// Confirm framework constants rather than hard-coded fallback keys.
define('DOWNLOAD_URL','DS_URL');define('DOWNLOAD_FILENAME','DS_FILENAME');define('DOWNLOAD_ISPARALLELDOWNLOAD','DS_PARALLEL');define('INFO_NAME','DS_NAME');
$h=new SiteTest('https://1fichier.com/?AbCd123456','','',array('DS_NAME'=>'diag'));$h->responses=array(response($meta.$form),response($anchor));$r=$h->GetDownloadInfo();check($r['DS_URL']===$link&&$r['DS_PARALLEL']===0&&$r['DS_NAME']==='diag','uses injected DSM constant keys and host name');
