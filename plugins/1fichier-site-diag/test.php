<?php
require __DIR__.'/host.php';
class SiteTest extends Syno1FichierSiteDiag {
    protected function readOnlyProbe(){return false;} // historical R1-R5 flow regression only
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
// R2: simulate transport outcomes while exercising the real fallback controller,
// private CA file creation, fingerprint validation and cleanup. No live HTTP.
class TlsTest extends Syno1FichierSiteDiag {
    protected function continuationEnabled(){return false;}
    protected function readOnlyProbe(){return false;} // historical R1-R5 flow regression only
    public $responses=array(); public $calls=array(); public $events=array(); public $failCa=false; public $badPem=false;
    protected function rootPem(){return $this->badPem?'invalid certificate':parent::rootPem();}
    protected function prepareRootCa(){return $this->failCa?false:parent::prepareRootCa();}
    protected function diagnostic($s){$this->events[]=$s;}
    protected function resolve($host){return '8.8.8.8';}
    protected function requestOnce($url,$post=null,$metadata=false,$caFile=null){
        $this->calls[]=array('url'=>$url,'post'=>$post,'metadata'=>$metadata,'ca'=>$caFile,
            'hash'=>$caFile===null?null:hash_file('sha256',$caFile),'mode'=>$caFile===null?null:(fileperms($caFile)&0777));
        $r=array_shift($this->responses); if($r instanceof Exception)throw $r; return $r;
    }
    public function pem(){return $this->rootPem();}
}
function tlsSite($responses){$h=new TlsTest('https://1fichier.com/?AbCd123456&af=12345','','',array());$h->responses=$responses;return $h;}
$e60=array('error'=>'CURL_ERRNO_60','http'=>0,'verify'=>20);
$h=tlsSite(array(response($meta.$form),response($anchor)));$r=$h->GetDownloadInfo();
check($r['downloadurl']===$link&&count($h->calls)===2&&$h->calls[0]['ca']===null&&$h->calls[1]['ca']===null,'default trusted transport unchanged');
$h=tlsSite(array($e60,response($meta.$form),response($anchor)));$r=$h->GetDownloadInfo();$ca=$h->calls[1]['ca'];
check($r['downloadurl']===$link&&count($h->calls)===3&&$h->calls[0]['ca']===null&&$ca!==null&&$h->calls[1]['post']===null&&$h->calls[2]['ca']===$ca,'one pre-HTTP TLS fallback and same CA for normal POST');
check($h->calls[1]['hash']==='dcc1a6246e13880ca5b73ef547e082dd0401e4d8837b6d211be82f7be791ac65'&&$h->calls[1]['mode']===0600&&!file_exists($ca),'private exact PEM and cleanup on success');
check(openssl_x509_fingerprint($h->pem(),'sha256')==='4fa3126d8d3a11d1c4855a4f807cbad6cf919d3a5a88b03bea2c6372d93c40c9','R46 DER fingerprint matches CCADB');
$h=tlsSite(array($e60,array('error'=>'CURL_ERRNO_60','http'=>0,'verify'=>21)));$r=$h->GetDownloadInfo();
check(diag($r,'TLS_R46_FAIL')&&diag($r,'TLS_R46_VERIFY_21')&&diag($r,'CURL_ERRNO_60')&&count($h->calls)===2&&!file_exists($h->calls[1]['ca']),'alternate TLS failure stops and cleans up');
$h=tlsSite(array($e60,response('unknown markup')));$r=$h->GetDownloadInfo();
check(diag($r,'TLS_R46-')&&diag($r,'UNKNOWN_FORM')&&count($h->calls)===2&&!file_exists($h->calls[1]['ca']),'alternate HTTP success identified even when parser stops');
$h=tlsSite(array($e60,response('',429,'','120')));$r=$h->GetDownloadInfo();
check(diag($r,'TLS_R46-')&&diag($r,'WAIT_REQUIRED_S120')&&count($h->calls)===2,'no further request after real wait');
$h=tlsSite(array($e60));$h->failCa=true;$r=$h->GetDownloadInfo();check(diag($r,'TLS_CA_FILE_FAILED')&&count($h->calls)===1,'unavailable CA file fails closed');
$h=tlsSite(array($e60));$h->badPem=true;$r=$h->GetDownloadInfo();check(diag($r,'TLS_CA_FILE_FAILED')&&count($h->calls)===1,'tampered CA PEM fails closed');
$h=tlsSite(array(response($meta.$form),$e60));$r=$h->GetDownloadInfo();check(diag($r,'CURL_ERRNO_60')&&count($h->calls)===2&&$h->calls[1]['ca']===null,'no replay of POST after TLS error');
$h=tlsSite(array(array('error'=>'CURL_ERRNO_60','http'=>200,'verify'=>20)));$r=$h->GetDownloadInfo();check(diag($r,'TLS_DEFAULT')&&count($h->calls)===1,'no fallback after any HTTP response');
$h=tlsSite(array(array('error'=>'CURL_ERRNO_6','http'=>0)));check(diag($h->GetDownloadInfo(),'CURL_ERRNO_6')&&count($h->calls)===1,'no fallback for DNS failure');
$h=tlsSite(array($e60,new RuntimeException('SECRET')));$r=$h->GetDownloadInfo();check(diag($r,'RUNTIME_ERROR')&&strpos($r['filename'],'SECRET')===false&&!file_exists($h->calls[1]['ca']),'exception path removes CA without leaking details');
// R3: same-share action without af, and bounded structural stop evidence.
foreach(array('https://1fichier.com/?AbCd123456','/?AbCd123456','?AbCd123456') as $a){
    $h=site(array(response($meta.str_replace('action=""','action="'.$a.'"',$form)),response($anchor)));$r=$h->GetDownloadInfo();
    check($r['downloadurl']===$link&&count($h->calls)===2&&$h->calls[1][0]==='https://1fichier.com/?AbCd123456&af=12345'&&in_array('FORM_ACTION_NO_AF',$h->events,true),'canonical action for same share accepted, POST preserves original af');
}
foreach(array('https://1fichier.com/?Other12345'=>'ACTION_OTHER_ID','/?AbCd123456&lg=en'=>'ACTION_SAME_ID_PARAMS','/?AbCd123456&af=54321'=>'ACTION_SAME_ID_PARAMS','https://evil.test/?AbCd123456'=>'ACTION_ABS_OTHER','//evil.test/?AbCd123456'=>'ACTION_ABS_OTHER','/'=>'ACTION_ROOT','/?AbCd123456#fragment'=>'ACTION_OTHER') as $a=>$reason){
    $h=site(array(response($meta.str_replace('action=""','action="'.htmlspecialchars($a,ENT_QUOTES,'UTF-8').'"',$form))));$r=$h->GetDownloadInfo();
    check(diag($r,'UNKNOWN_FORM')&&diag($r,$reason)&&count($h->calls)===1,'reject unapproved action and classify: '.$reason);
}
foreach(array(
    array('<p>No form</p>','P0-O0-F0-NO_FORM'),
    array('<form method="post">','P0-O1-F0-UNCLOSED'),
    array('<form><button>Download</button></form>','METHOD_MISSING'),
    array('<form method="get"><button>Download</button></form>','METHOD_OTHER'),
    array('<form method="post" method="get"><button>Download</button></form>','FORM_ATTR'),
    array(str_replace('name="adz"','name="unknownSECRET"',$form),'HIDDEN_OTHER_C2_SU'),
    array(str_replace('value="a.12"','value="unsafe value"',$form),'HIDDEN_VALUE'),
    array(str_replace('value="Download"','value="Access to download"',$form),'LABEL_ACCESS'),
    array(str_replace('value="Download"','value="privateSECRET"',$form),'LABEL_OTHER'),
    array(str_replace('name="submit"','name="unknownSECRET"',$form),'SUBMIT_NAME'),
    array('<form method="post"><input type="hidden" name="adz" value="a.12"></form>','NO_SUBMIT'),
    array(str_replace('method="post"','method="post" onsubmit="privateSECRET()"',$form),'FORM_JS'),
    array(str_replace('value="a.12"','value="a.12" disabled formaction="https://evil.test/SECRET"',$form),'CONTROL_OVERRIDE'),
    array($form.$form,'V2-F1_OK_C2_AS-F2_OK_C2_AS')
) as $c){
    $h=site(array(response($meta.$c[0])));$r=$h->GetDownloadInfo();
    check(diag($r,'A2-DIAG-R8-TLS_DEFAULT-UNKNOWN_FORM-')&&diag($r,$c[1])&&count($h->calls)===1&&strlen($r['filename'])<=240&&strpos($r['filename'],'SECRET')===false&&strpos($r['filename'],'AbCd123456')===false,'bounded private form evidence: '.$c[1]);
}
$h=site(array(response($meta.$form),response('<form method="post"><button>Show the download link</button></form>')));$r=$h->GetDownloadInfo();
check(diag($r,'UNKNOWN_FORM-P1-')&&diag($r,'NO_T_C1_SB')&&count($h->calls)===2,'phase-one rejection distinguished without extra POST');
$h=site(array(response(str_repeat('<form method="get"><button>Search</button></form>',10).'<form method="post"><input type="hidden" name="privateSECRET" value="privateTOKEN"><button>Download</button></form>')));$r=$h->GetDownloadInfo();
check(diag($r,'O11-F11-V0-F11_HIDDEN_OTHER_C2_SUB')&&count($h->calls)===1&&strlen($r['filename'])<=240&&strpos(json_encode(array($r,$h->events)),'private')===false,'POST candidates prioritized over unrelated GET forms; no secrets');
$h=tlsSite(array($e60,response($meta.str_replace('name="adz"','name="secretFIELD"',$form))));$r=$h->GetDownloadInfo();
check(diag($r,'A2-DIAG-R8-TLS_R46-UNKNOWN_FORM-P0-')&&diag($r,'HIDDEN_OTHER')&&count($h->calls)===2&&!file_exists($h->calls[1]['ca']),'R46 success retained with precise form rejection and no POST');
// R4: classify the page, not its private contents; no extra HTTP requests.
function pageResponse($body,$ct='text/html; charset=UTF-8',$ce='') {
    $r=response($body); $r['content_type']=$ct; $r['content_encoding']=$ce; return $r;
}
foreach(array(
    array('', 'text/html', '', 'K_EMPTY', 'B0-V0'),
    array(" \t\n", 'text/html', '', 'K_SPACE', 'B3-V0'),
    array('plain diagnostic text', '', '', 'K_TEXTLIKE', 'CT_NONE'),
    array('{"message":"PRIVATESECRET"}', 'application/json', '', 'K_JSONLIKE', 'CT_JSON'),
    array('<!doctype html><html><title>1fichier</title><body><p>Enable JavaScript to download</p><script src="/PRIVATESECRET.js"></script></body></html>', 'text/html; charset=UTF-8', '', 'K_HTML-RF0-A0-S1-I0-BT0-IF0-M00', 'H_JDS'),
    array('<html><title>Checking your browser</title><script src="/cdn-cgi/challenge-platform/PRIVATESECRET"></script></html>', 'text/html', '', 'K_HTML', 'H_C'),
    array('<p>Unusual usage detected - downloading blocked</p>', 'text/html', '', 'K_HTML', 'H_R'),
    array('<p>VPN detected</p>', 'text/html', '', 'K_HTML', 'H_R'),
    array('<p>Veuillez attendre avant de continuer</p>', 'text/html', '', 'K_HTML', 'H_W'),
    array('<p>Login to continue</p>', 'text/html', '', 'K_HTML', 'H_L'),
    array('<p>Maintenance in progress</p>', 'text/html', '', 'K_HTML', 'H_E'),
    array('<meta http-equiv="refresh" content="0;url=https://evil.test/PRIVATESECRET">', 'text/html', '', 'K_HTML', 'H_M'),
    array('<script>window.location="https://evil.test/PRIVATESECRET"</script>', 'text/html', '', 'K_HTML-RF0-A0-S1', 'H_N'),
    array('<script>document.write("<form>PRIVATESECRET</form>")</script>', 'text/html', '', 'K_HTML-RF1-A0-S1', 'H_N'),
    array('<!-- <form>PRIVATESECRET</form> -->', 'text/html', '', 'RF1-A0-S0', 'O0-F0-NO_FORM'),
    array('<html><a href="/PRIVATESECRET">Download options</a><button>Continue</button><input type="text"><iframe src="/PRIVATESECRET"></iframe></html>', 'application/xhtml+xml', 'identity', 'RF0-A1-S0-I1-BT1-IF1', 'CT_XHTML-ENC_IDENTITY'),
    array($meta, 'text/html', '', 'M11', 'RF0'),
    array('<p>PRIVATESECRET</p>', 'text/PRIVATESECRET', 'PRIVATESECRET', 'CT_OTHER-ENC_OTHER', 'H_NONE'),
    array(str_repeat('<a>z</a>',110), 'text/html', '', 'A99', 'H_NONE'),
    array('<form method="post">', 'text/html', '', 'O1-F0-UNCLOSED', 'RF1')
) as $c) {
    $h=site(array(pageResponse($c[0],$c[1],$c[2]))); $r=$h->GetDownloadInfo();
    check(diag($r,'A2-DIAG-R8-TLS_DEFAULT-UNKNOWN_FORM-')&&diag($r,$c[3])&&diag($r,$c[4])&&diag($r,'HTTP_200-B')&&count($h->calls)===1&&strlen($r['filename'])<=240&&strpos(json_encode(array($r,$h->events)),'PRIVATESECRET')===false,'bounded page profile: '.$c[3].' / '.$c[4]);
}
$h=site(array(pageResponse("\x1f\x8b\xff",'text/html','gzip')));$r=$h->GetDownloadInfo();
check(diag($r,'INVALID_PAGE_ENCODING')&&diag($r,'B3-VX-RXX-CLX-CT_HTML-ENC_GZIP-K_NON_UTF8')&&count($h->calls)===1,'invalid encoded body reported without decoding or new request');
$h=tlsSite(array($e60,pageResponse('<html><p>1fichier download options</p></html>')));$r=$h->GetDownloadInfo();
check(diag($r,'A2-DIAG-R8-TLS_R46-UNKNOWN_FORM-P0-O0-F0-NO_FORM-HTTP_200')&&diag($r,'H_DS')&&count($h->calls)===2&&!file_exists($h->calls[1]['ca']),'R3 NAS-shaped case: R46 and P0 profile; no POST');
$h=site(array(response($meta.$form),pageResponse('<p>Download options</p>')));$r=$h->GetDownloadInfo();
check(diag($r,'UNKNOWN_FORM-P1-O0-F0-NO_FORM-HTTP_200')&&count($h->calls)===2,'second-stage missing form profile, no additional POST');
$h=site(array(response($meta.$form),response($form2),pageResponse('<p>Download options</p>')));$r=$h->GetDownloadInfo();
check(diag($r,'NO_DIRECT_URL-P1-O0-F0-NO_FORM-HTTP_200')&&count($h->calls)===3,'final missing direct link profile, no third POST');
$h=site(array(pageResponse(str_repeat('x',Syno1FichierSiteDiag::MAX_BODY))));$r=$h->GetDownloadInfo();
check(diag($r,'B524288-V524288')&&strlen($r['filename'])<=240&&count($h->calls)===1,'maximum bounded body and filename');
$h=site(array(pageResponse('<p>VPN detected</p> <script>window.location="https://evil.test/PRIVATESECRET"</script><meta http-equiv="refresh" content="0;url=/PRIVATESECRET"><p>wait login maintenance download 1fichier enable javascript captcha</p>')));$r=$h->GetDownloadInfo();
check(diag($r,'H_CRWJLEDSMN')&&strlen($r['filename'])<=240&&count($h->calls)===1&&strpos($r['filename'],'PRIVATESECRET')===false,'all fixed hints bounded and do not trigger follow-up requests');
// R4 browser-observed countdown layout: entirely synthetic markup and IDs.
$timerJs='<script>var ct = 60; function tick(){ if(ct > 0){ ct--; setTimeout(tick,1000); } else { $("#dlw").removeAttr("disabled"); $("#f1").submit(); } }</script>';
$timerForm='<form id="f1" method="post" action="https://1fichier.com/?AbCd123456"><span class="tier-name">Synthetic &amp; file.zip</span><span class="tier-feat">4.55 GB</span><input type="checkbox" name="dl_no_ssl"><input type="checkbox" name="dlinline"><button id="dlw" disabled>Free download</button></form>';
$timed=$timerJs.$timerForm;
$h=site(array(pageResponse($timed)));$r=$h->GetDownloadInfo();
check(diag($r,'COUNTDOWN_S60_P0')&&diag($r,'M11')&&diag($r,'RF1')&&count($h->calls)===1&&$h->calls[0][1]===null,'observed countdown form stops before any POST; tier metadata recognized');
$h=site(array(pageResponse(str_replace('var ct = 60;','var ct = 75;',$timed))));$r=$h->GetDownloadInfo();
check(diag($r,'COUNTDOWN_S75_P0')&&count($h->calls)===1,'countdown comes from page, not fixed 60 seconds');
foreach(array(
    str_replace('var ct = 60;','var ct = 0;',$timed),
    str_replace('var ct = 60;','var ct = 999999;',$timed),
    str_replace('var ct = 60;','var ct = other();',$timed),
    str_replace('disabled>Free download','>Free download',$timed),
    str_replace('id="f1"','id="other"',$timed),
    str_replace('id="dlw"','id="other"',$timed),
    str_replace('method="post"','method="get"',$timed),
    str_replace('?AbCd123456','?DifferentID123',$timed),
    str_replace('https://1fichier.com/','https://evil.test/',$timed),
    $timed.$timerForm, $timerJs.$timed,
    $timerJs.$meta.$form
) as $html) {
    $h=site(array(pageResponse($html)));$r=$h->GetDownloadInfo();
    check(diag($r,'COUNTDOWN_LAYOUT_OTHER_P0')&&count($h->calls)===1,'ambiguous countdown layout never posts');
}
$h=site(array(pageResponse(str_replace('Synthetic &amp; file.zip','../privateSECRET',$timed))));$r=$h->GetDownloadInfo();
check(diag($r,'COUNTDOWN_S60_P0')&&diag($r,'M01')&&strpos($r['filename'],'privateSECRET')===false&&count($h->calls)===1,'unsafe countdown filename never leaves diagnostic');
$h=site(array(pageResponse(str_replace('4.55 GB','unknown',$timed))));$r=$h->GetDownloadInfo();
check(diag($r,'COUNTDOWN_S60_P0')&&diag($r,'M10')&&count($h->calls)===1,'countdown metadata size is diagnostic only');
$h=site(array(pageResponse($timed.'<p>You must wait 30 minutes</p>')));$r=$h->GetDownloadInfo();
check(diag($r,'WAIT_REQUIRED_S1800')&&count($h->calls)===1,'site restriction takes precedence over countdown');
$h=site(array(pageResponse($timed.'<div class="g-recaptcha"></div>')));$r=$h->GetDownloadInfo();
check(diag($r,'CAPTCHA_REQUIRED')&&count($h->calls)===1,'captcha takes precedence over countdown');
$h=site(array(response($meta.$form),pageResponse($timed)));$r=$h->GetDownloadInfo();
check(diag($r,'COUNTDOWN_S60_P1')&&count($h->calls)===2,'post-response countdown also stops before another POST');
$h=tlsSite(array($e60,pageResponse($timed)));$r=$h->GetDownloadInfo();
check(diag($r,'A2-DIAG-R8-TLS_R46-COUNTDOWN_S60_P0')&&count($h->calls)===2&&$h->calls[1]['post']===null&&!file_exists($h->calls[1]['ca']),'verified TLS fallback and countdown stop preserved');
$rr=pageResponse('');$rr['received_bytes']=13343.0;$rr['content_length']='13343';$h=site(array($rr));$r=$h->GetDownloadInfo();
check(diag($r,'B0-V0-RX13343-CL13343')&&diag($r,'K_EMPTY')&&count($h->calls)===1,'received bytes and callback body mismatch observable');
$rr=pageResponse('plain text','text/html','gzip');$rr['received_bytes']=30.0;$rr['content_length']='30';$h=site(array($rr));$r=$h->GetDownloadInfo();
check(diag($r,'B10-V10-RX30-CL30-CT_HTML-ENC_GZIP')&&count($h->calls)===1,'decoded and transport lengths reported separately');
foreach(array(array('SECRET','PRIVATESECRET'),array(INF,'99999999'),array(-1,'-1')) as $pair){
    $rr=pageResponse('');$rr['received_bytes']=$pair[0];$rr['content_length']=$pair[1];$h=site(array($rr));$r=$h->GetDownloadInfo();
    check(diag($r,'RXX-CLX')&&strpos($r['filename'],'SECRET')===false&&count($h->calls)===1,'invalid transfer length suppressed');
}
// R5: synthetic request metadata only; raw headers never reach reports.
class RequestTest extends SiteTest {
    public function inspect($url,$post,$effective,$header,$ua,$source) { return $this->inspectRequest($url,$post,$effective,$header,$ua,$source); }
}
$u='https://1fichier.com/?AbCd123456&af=12345';
$target='/?AbCd123456&af=12345';
$ua='Synthetic-User-Agent-PRIVATESECRET';
$hdr="GET $target HTTP/1.1\r\nHost: 1fichier.com\r\nUser-Agent: $ua\r\n\r\n";
$h=new RequestTest($u,'','',array());
foreach(array(
    array($u,$hdr,'DS','E1-Q1-H1-UA_DS-CK0',false),
    array($u,$hdr,'FB','E1-Q1-H1-UA_FB-CK0',false),
    array($u,str_replace('HTTP/1.1','HTTP/2',$hdr),'DS','E1-Q1-H1-UA_DS-CK0',false),
    array($u,str_replace("\r\n\r\n","\r\nCookie: PRIVATECOOKIE=SECRETVALUE\r\n\r\n",$hdr),'DS','E1-Q1-H1-UA_DS-CK1',false),
    array($u,str_replace('1fichier.com','1FICHIER.COM:443',$hdr),'DS','E1-Q1-H1-UA_DS-CK0',false),
    array('https://1fichier.com/',$hdr,'DS','E0-Q1-H1-UA_DS-CK0',true),
    array($u,str_replace($target,'/',$hdr),'DS','E1-Q0-H1-UA_DS-CK0',true),
    array($u,str_replace('GET ','POST ',$hdr),'DS','E1-Q0-H1-UA_DS-CK0',true),
    array($u,str_replace('Host: 1fichier.com','Host: foreign.test',$hdr),'DS','E1-Q1-H0-UA_DS-CK0',true),
    array($u,str_replace('Host: 1fichier.com',"Host: 1fichier.com\r\nHost: foreign.test",$hdr),'DS','E1-Q1-H0-UA_DS-CK0',true),
    array($u,str_replace($ua,'UNEXPECTEDSECRET',$hdr),'DS','E1-Q1-H1-UA_OTHER-CK0',false),
    array($u,str_replace("User-Agent: $ua\r\n",'',$hdr),'DS','E1-Q1-H1-UA_X-CK0',false),
    array($u,str_replace("Host: 1fichier.com\r\n",'',$hdr),'DS','E1-Q1-HX-UA_DS-CK0',false),
    array($u,'unrecognized PRIVATESECRET','DS','E1-QX-HX-UA_X-CKX',false),
    array(null,null,'DS','EX-QX-HX-UA_X-CKX',false),
    array($u,str_repeat('x',32769),'DS','E1-QX-HX-UA_X-CKX',false)
) as $c) {
    $v=$h->inspect($u,false,$c[0],$c[1],$ua,$c[2]);
    check($v['code']===$c[3]&&$v['mismatch']===$c[4]&&strpos(json_encode($v),'SECRET')===false&&strpos(json_encode($v),'AbCd123456')===false,'fixed request evidence: '.$c[3]);
}
foreach(array(
    array('<option value="/?AbCd123456&amp;lg=en">English</option>','ID1-LG_S'),
    array('<option value="/?Other12345&amp;lg=en">English</option>','ID0-LG_O'),
    array('<option value="/?AbCd123456&amp;lg=en">English</option><option value="/?Other12345&amp;lg=fr">French</option>','ID1-LG_M'),
    array('<p>AbCd123456</p>','ID1-LG_N'),
    array('<p>PrefixAbCd123456Suffix</p>','ID0-LG_N'),
    array('<option value="https://evil.test/?AbCd123456&amp;lg=en">English</option>','ID1-LG_N'),
    array('<p>PRIVATESECRET</p>','ID0-LG_N')
) as $c) {
    $rr=pageResponse($c[0]);$rr['request_evidence']='E1-Q1-H1-UA_DS-CK0';$rr['cookie']=true;
    $h=site(array($rr),$u);$r=$h->GetDownloadInfo();
    check(diag($r,'E1-Q1-H1-UA_DS-CK0-SC1-'.$c[1].'-LP0')&&count($h->calls)===1&&strlen($r['filename'])<=240&&strpos(json_encode(array($r,$h->events)),'AbCd123456')===false&&strpos(json_encode(array($r,$h->events)),'PRIVATESECRET')===false,'response association fixed code: '.$c[1]);
}
$rr=response($meta.$form);$rr['request_evidence']='E1-Q0-H1-UA_DS-CK0';$rr['request_mismatch']=true;
$h=site(array($rr),$u);$r=$h->GetDownloadInfo();check(diag($r,'REQUEST_MISMATCH')&&diag($r,'Q0')&&count($h->calls)===1,'mismatched actual request stops before POST');
$rr=response('<p>PRIVATESECRET</p>');$rr['request_evidence']='PRIVATESECRET';$h=site(array($rr),$u);$r=$h->GetDownloadInfo();check(diag($r,'EX-QX-HX-UA_X-CKX')&&strpos($r['filename'],'PRIVATESECRET')===false,'unrecognized transport diagnostic suppressed');
foreach(array('https://1fichier.com/?AbCd123456&lg=en','https://1fichier.com/?AbCd123456&af=12345&lg=en') as $lu) {
    $h=site(array(pageResponse($timed)),$lu);$r=$h->GetDownloadInfo();
    check(diag($r,'COUNTDOWN_S60_P0')&&diag($r,'LP1')&&count($h->calls)===1&&$h->calls[0][0]===$lu&&$h->calls[0][1]===null,'explicit English query preserved and countdown remains read-only');
    $h=site(array(pageResponse($meta.$form)),$lu);$r=$h->GetDownloadInfo();check(diag($r,'LANGUAGE_PROBE')&&diag($r,'LP1')&&count($h->calls)===1,'language probe cannot POST even on known legacy form');
    $h=site(array(pageResponse($meta.$anchor)),$lu);$r=$h->GetDownloadInfo();check(diag($r,'LANGUAGE_PROBE')&&count($h->calls)===1,'language probe cannot hand off site direct link');
    $h=site(array(response('',429,'','60')),$lu);$r=$h->GetDownloadInfo();check(diag($r,'WAIT_REQUIRED_S60')&&count($h->calls)===1,'language probe honors service wait; no alternate request');
}
foreach(array('&lg=fr','&lg=EN','&lg=en&lg=en','&lg=en&af=123','&af=123&lg=en&other=1','&lg=en#x','&lg=en&auth=1') as $tail) {
    $h=site(array(),'https://1fichier.com/?AbCd123456'.$tail);$r=$h->GetDownloadInfo();check(isset($r['error'])&&count($h->calls)===0,'reject unsupported/repeated language or other query');
}
// R6: exercise the production read-only decision, not the legacy test override.
class R6Probe extends Syno1FichierSiteDiag {
    protected function continuationEnabled(){return false;}
    public $responses=array(); public $calls=array(); public $events=array();
    protected function request($url,$post=null,$metadata=false){$this->calls[]=array($url,$post,$metadata);return array_shift($this->responses);}
    protected function diagnostic($s){$this->events[]=$s;}
    public function ua(){return $this->userAgent();}
    public function kind($ua){return $this->configuredAgentKind($ua);}
    public function proof($url,$header){return $this->inspectRequest($url,false,$url,$header,$this->userAgent(),'PLUGIN');}
}
function r6site($response,$u){$h=new R6Probe($u,'','',array());$h->responses=array($response);return $h;}
$probe=r6site(response(''),$u);
check($probe->ua()===Syno1FichierSiteDiag::DIAG_UA&&strpos($probe->ua(),'DownloadStation-Plugins/0.0.8')===0,'R6 uses honest product identity');
foreach(array(array(null,'NONE'),array('','UNKNOWN'),array('Mozilla/4.0 (compatible; MSIE 6.1; Windows XP)','IE61'),array('MSIE 8.0; Windows NT 5.1','LEGACY'),array('Modern-PRIVATESECRET','OTHER')) as $c)check($probe->kind($c[0])===$c[1],'fixed installed UA classification '.$c[1]);
$proof=$probe->proof($u,"GET $target HTTP/1.1\r\nHost: 1fichier.com\r\nUser-Agent: ".$probe->ua()."\r\n\r\n");
check($proof['code']==='E1-Q1-H1-UA_PLUGIN-CK0'&&!$proof['mismatch'],'outgoing product UA proof');
foreach(array(array($meta.$form,'UA_PROBE'),array($meta.$anchor,'UA_PROBE'),array($form,'UA_PROBE'),array('<html>PRIVATESECRET</html>','UA_PROBE'),array($timed,'COUNTDOWN_S60_P0'),array('<p>You must wait 60 seconds</p>','WAIT_REQUIRED_S60'),array('<div class="g-recaptcha"></div>'.$form,'CAPTCHA_REQUIRED'),array('<p>Only premium users</p>','ACCESS_RESTRICTED')) as $c){
    $rr=pageResponse($c[0]);$rr['request_evidence']=$proof['code'];$h=r6site($rr,$u);$r=$h->GetDownloadInfo();
    check(diag($r,$c[1])&&diag($r,'UA_PLUGIN')&&diag($r,'DUA_NONE')&&count($h->calls)===1&&$h->calls[0]===array($u,null,false)&&strlen($r['filename'])<=240&&strpos(json_encode(array($r,$h->events)),'PRIVATESECRET')===false,'production probe is GET-only: '.$c[1]);
}
$h=r6site(response('',302,$link),$u);check(diag($h->GetDownloadInfo(),'SHARE_REDIRECT_OR_UNEXPECTED_STATUS')&&count($h->calls)===1,'R6 does not follow or hand off initial redirects');
$rr=response($meta.$form);$rr['request_evidence']='E1-Q0-H1-UA_PLUGIN-CK0';$rr['request_mismatch']=true;$h=r6site($rr,$u);check(diag($h->GetDownloadInfo(),'REQUEST_MISMATCH')&&count($h->calls)===1,'R6 request mismatch remains fail closed');
class R6TlsProbe extends TlsTest {protected function readOnlyProbe(){return true;}}
$h=new R6TlsProbe($u,'','',array());$h->responses=array($e60,pageResponse($meta.$form));$r=$h->GetDownloadInfo();check(diag($r,'A2-DIAG-R8-TLS_R46-UA_PROBE')&&count($h->calls)===2&&$h->calls[0]['post']===null&&$h->calls[1]['post']===null&&!file_exists($h->calls[1]['ca']),'R6 verified fallback without any POST or site handoff');
// R7: independently constructed, synthetic referral bootstrap fixture.
$afJs=<<<'JS'
if (window.top != window.self || window.innerWidth < 300 || window.innerHeight < 300) {
    document.cookie = "AF=1; expires=Fri, 01 Jan 2027 00:00:00 +0000; path=/";
    window.open("https://1fichier.com", 'test', 'location=yes');
    if (confirm("Synthetic message") == true) { top.window.location.href = 'https://1fichier.com'; }
} else { document.cookie = "AF=12345; expires=Fri, 01 Jan 2027 00:00:00 +0000; path=/"; window.location.reload(); }
JS;
$afHtml='<html><head><script type="text/javascript">'.$afJs.'</script></head><body><div class="bloc3">Welcome !</div></body></html>';
class AffiliateProbe extends R6Probe {
    public $cookies=array(), $wireCookies=array(), $foreignCheck=null;
    protected function request($url,$post=null,$metadata=false) {
        $c=$this->affiliateRequestCookie($url,$post,$metadata); $this->cookies[]=$c;
        $r=parent::request($url,$post,$metadata);
        if (isset($r['body'])) {
            $wire=$this->wireCookies?array_shift($this->wireCookies):$c;
            $header="GET ".substr($url,strlen('https://1fichier.com'))." HTTP/1.1\r\nHost: 1fichier.com\r\nUser-Agent: ".$this->ua()."\r\n".($wire!==null?"Cookie: ".$wire."\r\n":'')."\r\n";
            $proof=$this->inspectRequest($url,false,$url,$header,$this->ua(),'PLUGIN');
            if (!isset($r['request_evidence'])) $r['request_evidence']=$proof['code'];
            if (!isset($r['request_mismatch'])) $r['request_mismatch']=$proof['mismatch'];
            $r['affiliate_cookie_proof']=$proof['affiliate_cookie_proof'];
            if ($c!==null) $this->foreignCheck=array($this->affiliateRequestCookie('https://1fichier.com/?Other12345&af=12345'),$this->affiliateRequestCookie('https://evil.test/?AbCd123456&af=12345'),$this->affiliateRequestCookie($url,array()),$this->affiliateRequestCookie($url,null,true));
        }
        return $r;
    }
    public function pending($url){return $this->affiliateRequestCookie($url);}
}
function afSite($responses,$url='https://1fichier.com/?AbCd123456&af=12345'){$h=new AffiliateProbe($url,'','',array());$h->responses=$responses;return $h;}
$h=afSite(array(pageResponse($afHtml),pageResponse($timed)));$r=$h->GetDownloadInfo();
check(diag($r,'A2-DIAG-R8-TLS_DEFAULT-COUNTDOWN_S60_P0')&&diag($r,'AF_DONE_C1')&&diag($r,'M11')&&diag($r,'CK1')&&count($h->calls)===2&&$h->calls[0]===array($u,null,false)&&$h->calls[1]===$h->calls[0]&&$h->cookies===array(null,'AF=12345'),'recognized referral initialization: same URL, exact AF, one reload, countdown stop');
check($h->foreignCheck===array(false,false,false,false)&&$h->pending($u)===null,'affiliate cookie cannot leave exact GET scope; cleared after invocation');
check(strlen($r['filename'])<=240&&strpos($r['filename'],'12345')===false&&strpos(json_encode($h->events),'12345')===false&&strpos($r['filename'],'AbCd123456')===false,'affiliate value and share identifier not exposed');
foreach(array(
    array(str_replace('AF=12345;','AF=54321;',$afHtml),'AF_INIT_OTHER'),
    array(str_replace('path=/"; window.location.reload','path=/other"; window.location.reload',$afHtml),'AF_INIT_OTHER'),
    array(str_replace('path=/"; window.location.reload','path=/; domain=evil.test"; window.location.reload',$afHtml),'AF_INIT_OTHER'),
    array(str_replace('window.location.reload();','window.location.reload(); alert(1);',$afHtml),'AF_INIT_OTHER'),
    array(str_replace('window.top != window.self','someUnknownCondition',$afHtml),'AF_INIT_OTHER'),
    array(str_replace('window.open("https://1fichier.com"','window.open("https://evil.test"',$afHtml),'AF_INIT_OTHER'),
    array(str_replace('Welcome !','Access denied',$afHtml),'AF_INIT_OTHER'),
    array(str_replace('</body>','<form method="post"></form></body>',$afHtml),'AF_INIT_OTHER'),
    array(str_replace('</head>','<script>'.$afJs.'</script></head>',$afHtml),'AF_INIT_OTHER'),
    array(str_replace('<script type="text/javascript">','<script src="https://evil.test/anything">',$afHtml),'AF_INIT_OTHER'),
    array(str_replace('<script type="text/javascript">','<!-- <script type="text/javascript">',str_replace('</script>','</script> -->',$afHtml)),'UA_PROBE'),
    array(str_replace('</body>','<p>VPN detected</p></body>',$afHtml),'AF_INIT_OTHER'),
    array($afHtml.'<p>You must wait 30 minutes</p>','WAIT_REQUIRED_S1800'),
    array($afHtml.'<div class="g-recaptcha"></div>','CAPTCHA_REQUIRED'),
    array($afHtml.'<p>Only premium users</p>','ACCESS_RESTRICTED')
) as $c){$h=afSite(array(pageResponse($c[0])));$r=$h->GetDownloadInfo();check(diag($r,$c[1])&&count($h->calls)===1&&$h->cookies===array(null),'no referral reload for ambiguous or blocked page: '.$c[1]);}
foreach(array('https://1fichier.com/?AbCd123456','https://1fichier.com/?AbCd123456&af=12345&lg=en') as $bare){$h=afSite(array(pageResponse($afHtml)),$bare);$r=$h->GetDownloadInfo();check(diag($r,strpos($bare,'lg=en')!==false?'LANGUAGE_PROBE':'UA_PROBE')&&count($h->calls)===1&&$h->cookies===array(null),'no inferred affiliate or automatic localization retry');}
$rr=response($afHtml,200,'','',true);$h=afSite(array($rr));check(diag($h->GetDownloadInfo(),'AF_EXISTING_COOKIE')&&count($h->calls)===1,'ambiguous initial server cookie prevents synthetic AF replacement');
$h=afSite(array(pageResponse($afHtml)));$h->wireCookies=array('OTHER=private');check(diag($h->GetDownloadInfo(),'AF_EXISTING_COOKIE')&&count($h->calls)===1,'initial outgoing cookie prevents an ambiguous AF reload');
$h=afSite(array(pageResponse($afHtml),pageResponse($afHtml)));check(diag($h->GetDownloadInfo(),'AF_INIT_REPEATED')&&count($h->calls)===2,'repeat initialization stops; no loop');
$h=afSite(array(pageResponse($afHtml),response('',429,'','60')));check(diag($h->GetDownloadInfo(),'WAIT_REQUIRED_S60')&&count($h->calls)===2,'reload quota wait stops');
$h=afSite(array(pageResponse($afHtml),response('',302,'https://evil.test/PRIVATESECRET')));check(diag($h->GetDownloadInfo(),'SHARE_REDIRECT_OR_UNEXPECTED_STATUS')&&count($h->calls)===2,'reload redirect never followed');
$h=afSite(array(pageResponse($afHtml),pageResponse($meta.$anchor)));check(diag($h->GetDownloadInfo(),'UA_PROBE')&&count($h->calls)===2,'reload direct link still diagnostic only');
foreach(array(null,'AF=54321','AF=12345; AF=12345','OTHER=12345') as $cookie){$h=afSite(array(pageResponse($afHtml),pageResponse($timed)));$h->wireCookies=array(null,$cookie);check(diag($h->GetDownloadInfo(),'AF_COOKIE_NOT_SENT')&&count($h->calls)===2,'missing/wrong/duplicate AF wire proof stops');}
$h=afSite(array(pageResponse($afHtml),pageResponse($timed)));$h->wireCookies=array(null,'AF=12345; OTHER=x');check(diag($h->GetDownloadInfo(),'AF_DONE_C1')&&count($h->calls)===2,'exact AF wire proof with another cookie name');
$rr=pageResponse($afHtml);$rr['request_mismatch']=true;$h=afSite(array($rr));check(diag($h->GetDownloadInfo(),'REQUEST_MISMATCH')&&count($h->calls)===1,'initial request mismatch blocks referral reload');
class AffiliateTlsProbe extends R6TlsProbe {
    public $afCookies=array();
    protected function requestOnce($url,$post=null,$metadata=false,$caFile=null){$this->afCookies[]=$this->affiliateRequestCookie($url,$post,$metadata);return parent::requestOnce($url,$post,$metadata,$caFile);}
}
$rr=pageResponse($timed);$rr['request_evidence']='E1-Q1-H1-UA_PLUGIN-CK1';$rr['affiliate_cookie_proof']='1';
$h=new AffiliateTlsProbe($u,'','',array());$h->responses=array($e60,pageResponse($afHtml),$rr);$r=$h->GetDownloadInfo();check(diag($r,'TLS_R46-COUNTDOWN_S60_P0')&&diag($r,'AF_DONE_C1')&&count($h->calls)===3&&$h->afCookies===array(null,null,'AF=12345')&&$h->calls[1]['ca']===$h->calls[2]['ca']&&!file_exists($h->calls[1]['ca']),'verified R46 fallback preserved across AF reload; exact request count and cleanup');
$h=new AffiliateTlsProbe($u,'','',array());$h->responses=array(pageResponse($afHtml),$e60);$r=$h->GetDownloadInfo();check(diag($r,'CURL_ERRNO_60')&&count($h->calls)===2&&$h->calls[1]['ca']===null,'no second TLS trust attempt after first HTTP response');
// R8: exercise the new installed-path controller across independent objects.
// The transport is synthetic; actual time and network are not advanced here.
class R8Probe extends Syno1FichierSiteDiag {
    public $responses=array(),$calls=array(),$events=array(),$clock=1000000,$dir,$dns=true,$failCa=false,$wireOverride=null;
    protected function waitDirectory(){return $this->dir;}
    protected function now(){return $this->clock;}
    protected function diagnostic($s){$this->events[]=$s;}
    protected function resolve($host){return $this->dns?'8.8.8.8':false;}
    protected function prepareRootCa(){return $this->failCa?false:parent::prepareRootCa();}
    protected function requestOnce($url,$post=null,$metadata=false,$caFile=null){
        $c=$this->affiliateRequestCookie($url,$post,$metadata);
        $this->calls[]=array('url'=>$url,'post'=>$post,'meta'=>$metadata,'cookie'=>$c,'ca'=>$caFile);
        if ($c===false) return array('error'=>'AF_COOKIE_SCOPE_REJECTED');
        $r=array_shift($this->responses); if($r instanceof Exception)throw $r;
        if (!is_array($r)) throw new Exception('Unexpected test request');
        if (isset($r['body'])) {
            $wire=$this->wireOverride===null?$c:$this->wireOverride;
            $method=$post===null?'GET':'POST';
            $header=$method.' '.substr($url,strlen('https://1fichier.com'))." HTTP/1.1\r\nHost: 1fichier.com\r\nUser-Agent: ".$this->userAgent()."\r\n".($wire!==null?'Cookie: '.$wire."\r\n":'')."\r\n";
            $p=$this->inspectRequest($url,$post!==null,$url,$header,$this->userAgent(),'PLUGIN');
            if(!isset($r['request_evidence']))$r['request_evidence']=$p['code'];
            if(!isset($r['request_mismatch']))$r['request_mismatch']=$p['mismatch'];
            if(!isset($r['affiliate_cookie_proof']))$r['affiliate_cookie_proof']=$p['affiliate_cookie_proof'];
        }
        return $r;
    }
}
function r8dir(){ $p=tempnam(sys_get_temp_dir(),'r8-test-'); if(!$p||!unlink($p)||!mkdir($p,0700))throw new Exception('test directory'); register_shutdown_function(function()use($p){foreach(glob($p.'/*') as $f)@unlink($f);@unlink($p.'/.lock');@rmdir($p);});return $p; }
function r8site($dir,$clock,$responses,$url='https://1fichier.com/?AbCd123456&af=12345'){$h=new R8Probe($url,'','',array());$h->dir=$dir;$h->clock=$clock;$h->responses=$responses;return $h;}
function r8wait($r,$seconds){return isset($r['count'],$r['isqueryagain'],$r['isparalleldownload'])&&$r['count']===$seconds&&$r['isqueryagain']===1&&$r['isparalleldownload']===0&&!isset($r['downloadurl']);}
$r8timer='<script>var ct = 60; function ctt(){ if(ct > 0) { ct--; $("#dlw").html("Waiting &#x23F3; " + ct); if(ct > 0) { setTimeout("ctt()", 1000); } else { $("#dlw").html("Start download"); $("#dlw").removeAttr("disabled").click(function() { $("#f1").submit(); }); }}}; </script>';
$r8form=str_replace('4.55 GB','1 KB',$timerForm);
$r8page=$r8timer.$r8form;
$r8direct='<p>Guest, with limited speed.</p><a class="ok btn-general btn-orange" href="'.$link.'">Start your download</a>';
$d=r8dir(); $t=1000000;
$h=r8site($d,$t,array($e60,pageResponse($afHtml),pageResponse($r8page)));$r=$h->GetDownloadInfo();
check(r8wait($r,61)&&count($h->calls)===3&&$h->calls[2]['cookie']==='AF=12345'&&$h->calls[2]['post']===null,'R8 native wait after verified AF/R46, no early POST');
$state=json_decode(file_get_contents($d.'/pending.json'),true);check((fileperms($d.'/pending.json')&0777)===0600&&$state['phase']==='PENDING'&&$state['tls']==='R46'&&$state['af']===true&&$state['due']===$t+61&&strpos(file_get_contents($d.'/pending.json'),'AbCd123456')===false&&strpos(file_get_contents($d.'/pending.json'),'12345')===false,'R8 private bounded state, input hash, no raw URL or AF value');
$h=r8site($d,$t+15,array());check(r8wait($h->GetDownloadInfo(),46)&&!$h->calls,'R8 early reentry remains native waiting, no network');
$h=r8site($d,$t+61,array(pageResponse($r8direct)));$r=$h->GetDownloadInfo();
check($r['downloadurl']===$link&&$r['filename']==='Synthetic & file.zip'&&$r['isparalleldownload']===0&&count($h->calls)===1&&$h->calls[0]['url']==='https://1fichier.com/?AbCd123456'&&$h->calls[0]['post']===array()&&$h->calls[0]['cookie']==='AF=12345'&&$h->calls[0]['ca']!==null&&!file_exists($h->calls[0]['ca'])&&!isset($r['cookiepath']),'R8 fresh-instance elapsed continuation, canonical empty POST, exact AF and R46, native handoff without CDN prefetch');
check(json_decode(file_get_contents($d.'/pending.json'),true)['name']==='spent','R8 tombstone drops filename');
$h=r8site($d,$t+62,array());check(diag($h->GetDownloadInfo(),'WAIT_ALREADY_CONSUMED')&&!$h->calls,'R8 duplicate cannot replay POST');
$h=r8site($d,$t+962,array());check(diag($h->GetDownloadInfo(),'WAIT_STATE_EXPIRED')&&!$h->calls&&!file_exists($d.'/pending.json'),'R8 expiration clears without network restart');
$d=r8dir();$plain='https://1fichier.com/?AbCd123456';$h=r8site($d,$t,array(pageResponse($r8page)),$plain);check(r8wait($h->GetDownloadInfo(),61)&&count($h->calls)===1&&$h->calls[0]['cookie']===null,'R8 non-affiliate initial wait');
$h=r8site($d,$t+61,array(pageResponse($r8direct)),$plain);check($h->GetDownloadInfo()['downloadurl']===$link&&count($h->calls)===1&&$h->calls[0]['cookie']===null&&$h->calls[0]['ca']===null,'R8 non-affiliate empty POST and default trust');
foreach(array(
    array(str_replace('1 KB','4.55 GB',$r8page),'WAIT_SMALL_TEST_REQUIRED'),
    array(str_replace('1 KB','unknown',$r8page),'WAIT_SMALL_TEST_REQUIRED'),
    array(str_replace('Synthetic &amp; file.zip','../evil',$r8page),'WAIT_SMALL_TEST_REQUIRED'),
    array(str_replace('name="dlinline"','name="dlinline" checked',$r8page),'WAIT_FORM_UNCONFIRMED'),
    array(str_replace('name="dlinline"','name="unrecognized"',$r8page),'WAIT_FORM_UNCONFIRMED'),
    array(str_replace('</form>','<input type="hidden" name="extra" value="x"></form>',$r8page),'WAIT_FORM_UNCONFIRMED'),
    array(str_replace('id="f1"','id="f1" onsubmit="x()"',$r8page),'WAIT_FORM_UNCONFIRMED'),
    array(str_replace('id="dlw"','id="dlw" name="submit"',$r8page),'WAIT_FORM_UNCONFIRMED'),
    array(str_replace('method="post"','method="get"',$r8page),'WAIT_FORM_UNCONFIRMED'),
    array(str_replace('https://1fichier.com/?AbCd123456','https://evil.test/?AbCd123456',$r8page),'WAIT_FORM_UNCONFIRMED'),
    array(str_replace('ctt()', 'tick()', $r8page),'WAIT_FORM_UNCONFIRMED'),
    array(str_replace('var ct = 60;','var ct = 1801;',$r8page),'WAIT_FORM_UNCONFIRMED'),
    array($r8page.'<div class="g-recaptcha"></div>','CAPTCHA_REQUIRED'),
    array($r8page.'<p>You must wait 30 minutes</p>','WAIT_REQUIRED_S1800')
) as $c){$d=r8dir();$h=r8site($d,$t,array(pageResponse($c[0])),$plain);check(diag($h->GetDownloadInfo(),$c[1])&&count($h->calls)===1&&!file_exists($d.'/pending.json'),'R8 initial stop: '.$c[1]);}
$d=r8dir();$h=r8site($d,$t,array(response($r8page,200,'','',true)),$plain);check(diag($h->GetDownloadInfo(),'WAIT_SESSION_UNCONFIRMED')&&!file_exists($d.'/pending.json'),'R8 unexpected server cookies stop before wait');
$d=r8dir();$h=r8site($d,$t,array(pageResponse($r8page)));check(diag($h->GetDownloadInfo(),'WAIT_AF_UNCONFIRMED')&&!file_exists($d.'/pending.json'),'R8 does not invent affiliate state');
$d=r8dir();$rr=pageResponse($r8page);$rr['request_evidence']='EX-QX-HX-UA_X-CKX';$h=r8site($d,$t,array($rr),$plain);check(diag($h->GetDownloadInfo(),'WAIT_WIRE_UNCONFIRMED'),'R8 unknown GET wire evidence stops');
$d=r8dir();$h=r8site($d,$t,array(pageResponse($r8page)),$plain.'&lg=en');check(diag($h->GetDownloadInfo(),'COUNTDOWN_S60_P0')&&count($h->calls)===1&&!file_exists($d.'/pending.json'),'R8 language probe remains read-only');
$d=r8dir();$h=r8site($d,$t,array(pageResponse($r8page)),$plain);$h->GetDownloadInfo();
$h=r8site($d,$t+1,array(),'https://1fichier.com/?Other12345');check(diag($h->GetDownloadInfo(),'WAIT_OTHER_TASK')&&!$h->calls,'R8 other task cannot overwrite pending state');
$h=r8site($d,$t-1,array(),$plain);check(diag($h->GetDownloadInfo(),'WAIT_CLOCK_CHANGED')&&!$h->calls,'R8 clock rollback stops');
for($j=1;$j<=3;$j++){$h=r8site($d,$t+$j,array(),$plain);check(r8wait($h->GetDownloadInfo(),61-$j)&&!$h->calls,'R8 bounded early reentry '.$j);}
$h=r8site($d,$t+4,array(),$plain);check(diag($h->GetDownloadInfo(),'WAIT_EARLY_LIMIT')&&!$h->calls,'R8 excessive early reentry consumes state');
$h=r8site($d,$t+61,array(),$plain);check(diag($h->GetDownloadInfo(),'WAIT_ALREADY_CONSUMED')&&!$h->calls,'R8 exhausted state cannot later POST');
$d=r8dir();file_put_contents($d.'/pending.json','bad');chmod($d.'/pending.json',0600);$h=r8site($d,$t,array(),$plain);check(diag($h->GetDownloadInfo(),'WAIT_STATE_INVALID')&&!$h->calls,'R8 corrupted state fails closed');
$d=r8dir();$lock=fopen($d.'/.lock','c+');flock($lock,LOCK_EX);$h=r8site($d,$t,array(),$plain);check(diag($h->GetDownloadInfo(),'WAIT_STATE_BUSY')&&!$h->calls,'R8 concurrent invocation fails closed');flock($lock,LOCK_UN);fclose($lock);
$d=r8dir();chmod($d,0755);$h=r8site($d,$t,array(),$plain);check(diag($h->GetDownloadInfo(),'WAIT_STATE_DIRECTORY')&&!$h->calls,'R8 private directory required');chmod($d,0700);
foreach(array(
    array(response('',403),'ACCESS_RESTRICTED'),
    array(response('',429,'','90'),'WAIT_REQUIRED_S90'),
    array(response('<p>You must wait 30 minutes</p>'),'WAIT_REQUIRED_S1800'),
    array(array('error'=>'CURL_ERRNO_60','http'=>0),'CURL_ERRNO_60'),
    array(response('',302,$link),'WAIT_POST_UNEXPECTED_STATUS'),
    array(pageResponse($r8page),'WAIT_POST_COUNTDOWN_AGAIN'),
    array(pageResponse('<html>No link</html>'),'WAIT_POST_LINK_UNCONFIRMED'),
    array(pageResponse(str_replace($link,'https://evil.test/PRIVATESECRET',$r8direct)),'WAIT_POST_LINK_UNCONFIRMED'),
    array(pageResponse($r8direct.$r8direct),'WAIT_POST_LINK_UNCONFIRMED'),
    array(pageResponse(str_replace('href=','onclick="x()" href=',$r8direct)),'WAIT_POST_LINK_UNCONFIRMED'),
    array(response($r8direct,200,'','',true),'WAIT_POST_SESSION_UNCONFIRMED')
) as $c){$d=r8dir();$h=r8site($d,$t,array(pageResponse($r8page)),$plain);$h->GetDownloadInfo();$h=r8site($d,$t+61,array($c[0]),$plain);$r=$h->GetDownloadInfo();check(diag($r,$c[1])&&count($h->calls)===1&&strpos($r['filename'],'PRIVATESECRET')===false,'R8 post stop without replay: '.$c[1]);$h=r8site($d,$t+62,array(),$plain);check(diag($h->GetDownloadInfo(),'WAIT_ALREADY_CONSUMED')&&!$h->calls,'R8 failed POST cannot replay');}
$d=r8dir();$h=r8site($d,$t,array(pageResponse($afHtml),pageResponse($r8page)));$h->GetDownloadInfo();$h=r8site($d,$t+61,array(pageResponse($r8direct)));$h->wireOverride='AF=999';check(diag($h->GetDownloadInfo(),'WAIT_POST_WIRE_UNCONFIRMED')&&count($h->calls)===1,'R8 wrong outgoing AF blocks handoff');
$d=r8dir();$h=r8site($d,$t,array(pageResponse($r8page)),$plain);$h->GetDownloadInfo();$h=r8site($d,$t+61,array(pageResponse($r8direct)),$plain);$h->dns=false;check(diag($h->GetDownloadInfo(),'DIRECT_DNS_OR_ADDRESS_REJECTED')&&count($h->calls)===1,'R8 direct host must resolve to public IP before handoff');
$d=r8dir();$h=r8site($d,$t,array($e60,pageResponse($r8page)),$plain);$h->GetDownloadInfo();$h=r8site($d,$t+61,array(),$plain);$h->failCa=true;check(diag($h->GetDownloadInfo(),'TLS_CA_FILE_FAILED')&&!$h->calls,'R8 CA reconstruction failure cannot POST');

define('DOWNLOAD_STATION_USER_AGENT','Mozilla/4.0 (compatible; MSIE 6.1; Windows XP)');
$rr=pageResponse('<html>PRIVATESECRET</html>');$rr['request_evidence']=$proof['code'];$h=r6site($rr,$u);$r=$h->GetDownloadInfo();check($h->ua()===Syno1FichierSiteDiag::DIAG_UA&&diag($r,'DUA_IE61')&&diag($r,'UA_PLUGIN')&&strpos($r['filename'],'Mozilla')===false,'legacy installed constant classified without transmitting or exposing it');
// Confirm framework constants rather than hard-coded fallback keys.
define('DOWNLOAD_URL','DS_URL');define('DOWNLOAD_FILENAME','DS_FILENAME');define('DOWNLOAD_ISPARALLELDOWNLOAD','DS_PARALLEL');define('INFO_NAME','DS_NAME');
$h=new SiteTest('https://1fichier.com/?AbCd123456','','',array('DS_NAME'=>'diag'));$h->responses=array(response($meta.$form),response($anchor));$r=$h->GetDownloadInfo();check($r['DS_URL']===$link&&$r['DS_PARALLEL']===0&&$r['DS_NAME']==='diag','uses injected DSM constant keys and host name');
