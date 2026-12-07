<?php
require __DIR__.'/host.php';
// Offline controller/transport tests, synthetic time, share identifiers and HTML.
class M1Probe extends SynoFileHosting1Fichier {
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
        $r=array_shift($this->responses); if ($r instanceof Exception) throw $r;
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
$n=0;
function check($yes,$message){global $n;if(!$yes){fwrite(STDERR,"FAIL: $message\n");exit(1);}echo 'PASS '.(++$n).': '.$message."\n";}
function response($body='',$code=200,$retry='',$cookie=false,$location=''){return array('code'=>$code,'body'=>$body,'location'=>$location,'retry'=>$retry,'cookie'=>$cookie);}
function tempDir(){ $p=tempnam(sys_get_temp_dir(),'m1-test-'); if(!$p||!unlink($p)||!mkdir($p,0700))throw new Exception('test directory'); register_shutdown_function(function()use($p){foreach(glob($p.'/*') as $f)@unlink($f);@unlink($p.'/.lock');@rmdir($p);});return $p; }
function task($dir,$clock,$responses=array(),$url='https://1fichier.com/?AbCd123456'){$h=new M1Probe($url,'','',array());$h->dir=$dir;$h->clock=$clock;$h->responses=$responses;return $h;}
function waiting($r,$seconds){return isset($r['count'],$r['isqueryagain'],$r['isparalleldownload'])&&$r['count']===$seconds&&$r['isqueryagain']===1&&$r['isparalleldownload']===0&&!isset($r['downloadurl'])&&!isset($r['error']);}
function stopped($h,$r,$reason){return isset($r['error'])&&!isset($r['downloadurl'])&&!isset($r['count'])&&in_array($reason,$h->events,true);}
function stored($dir){return json_decode(file_get_contents($dir.'/state.json'),true);}
function rowFor($dir,$id='AbCd123456'){ $s=stored($dir); return $s['records'][hash('sha256',$id)]; }
function page($id='AbCd123456',$size='1 KB',$name='Synthetic &amp; file.zip',$seconds=60){
    return '<script>var ct = '.$seconds.'; function ctt(){ if(ct > 0) { ct--; $("#dlw").html("Waiting &#x23F3; " + ct); if(ct > 0) { setTimeout("ctt()", 1000); } else { $("#dlw").html("Start download"); $("#dlw").removeAttr("disabled").click(function() { $("#f1").submit(); }); }}}; </script>'.
    '<form id="f1" method="post" action="https://1fichier.com/?'.$id.'"><span class="tier-name">'.$name.'</span><span class="tier-feat">'.$size.'</span><input type="checkbox" name="dl_no_ssl"><input type="checkbox" name="dlinline"><button id="dlw" disabled>Free download</button></form>';
}
$afJs=<<<'JS'
if (window.top != window.self || window.innerWidth < 300 || window.innerHeight < 300) {
    document.cookie = "AF=1; expires=Fri, 01 Jan 2027 00:00:00 +0000; path=/";
    window.open("https://1fichier.com", 'test', 'location=yes');
    if (confirm("Synthetic message") == true) { top.window.location.href = 'https://1fichier.com'; }
} else { document.cookie = "AF=12345; expires=Fri, 01 Jan 2027 00:00:00 +0000; path=/"; window.location.reload(); }
JS;
$afHtml='<html><head><script type="text/javascript">'.$afJs.'</script></head><body><div class="bloc3">Welcome !</div></body></html>';
$t=1000000;$a='https://1fichier.com/?AbCd123456';$b='https://1fichier.com/?Other12345';$af=$a.'&af=12345';$link='https://a-b.1fichier.com/MockDirect123';
$direct='<p>Guest, with limited speed.</p><a class="ok btn-general btn-orange" href="'.$link.'">Start your download</a>';
$e60=array('error'=>'CURL_ERRNO_60','http'=>0,'verify'=>20);
// M1-A: normal, exact R8 wire/CA/form boundary.
$d=tempDir();$h=task($d,$t,array($e60,response($afHtml),response(page('AbCd123456','4.55 GB','測試 &amp; file.zip'))),$af);$r=$h->GetDownloadInfo();
check(waiting($r,61)&&count($h->calls)===3&&$h->calls[2]['cookie']==='AF=12345'&&$h->calls[1]['ca']===$h->calls[2]['ca']&&!file_exists($h->calls[1]['ca']),'AF+R46 verified normal flow, large Unicode metadata, no premature POST');
$s=rowFor($d);check($s['phase']==='COUNTDOWN'&&$s['due']===$t+61&&$s['tls']==='R46'&&$s['af']&&$s['retries']===0,'countdown reservation stored separately from retry');
check((fileperms($d.'/state.json')&0777)===0600&&(fileperms($d)&0777)===0700&&strpos(file_get_contents($d.'/state.json'),'AbCd123456')===false&&strpos(file_get_contents($d.'/state.json'),'AF=')===false,'private state, no raw share URL or cookie');
$h=task($d,$t+15,array(),$af);check(waiting($h->GetDownloadInfo(),46)&&!$h->calls,'early countdown reentry no HTTP');
$h=task($d,$t+61,array(response($direct)),$af);$r=$h->GetDownloadInfo();check($r['downloadurl']===$link&&$r['filename']==='測試 & file.zip'&&$r['isparalleldownload']===0&&count($h->calls)===1&&$h->calls[0]['url']===$a&&$h->calls[0]['post']===array()&&$h->calls[0]['cookie']==='AF=12345'&&$h->calls[0]['ca']!==null&&!file_exists($h->calls[0]['ca'])&&!isset($r['cookiepath']),'elapsed single canonical POST, verified R46/AF, native handoff without prefetch');
check(rowFor($d)['phase']==='STOP'&&rowFor($d)['name']===''&&stored($d)['cooldown']===$t+121,'consume form, erase filename, shared dispatch spacing');
$h=task($d,$t+62,array(),$af);check(stopped($h,$h->GetDownloadInfo(),'STATE_TERMINAL')&&!$h->calls,'duplicate cannot replay or reuse direct URL');
foreach(array('http://1fichier.com/?AbCd123456','https://1fichier.com.evil.test/?AbCd123456','https://1fichier.com@evil.test/?AbCd123456','https://1fichier.com:443/?AbCd123456',$a.'&af=1&af=2',$a.'&lg=en',$a.'#x','https://1fichier.com/?abc%20def') as $url){$h=task(tempDir(),$t,array(),$url);check(stopped($h,$h->GetDownloadInfo(),'URL_REJECTED')&&!$h->calls,'reject malformed/nonproduct URL');}
foreach(array('0 B','0.000 GB','-1 KB','abc','1,5 GB','9999999999999999999 GB','1 XB') as $size){$h=task(tempDir(),$t,array(response(page('AbCd123456',$size))));check(stopped($h,$h->GetDownloadInfo(),'METADATA_UNCONFIRMED')&&count($h->calls)===1,'reject invalid/ambiguous size '.$size);}
foreach(array('1 B','1 byte','1 KB','4.55 GB','16.2 TB','999999999999999999 bytes') as $size){$h=task(tempDir(),$t,array(response(page('AbCd123456',$size))));check(waiting($h->GetDownloadInfo(),61),'positive size without integer conversion '.$size);}
foreach(array('../evil','bad/part','bad\\file','bad:part','file.','&#x202E;evil') as $name){$h=task(tempDir(),$t,array(response(page('AbCd123456','1 KB',$name))));check(stopped($h,$h->GetDownloadInfo(),'METADATA_UNCONFIRMED'),'unsafe filename stopped');}
foreach(array(str_replace('name="dlinline"','name="dlinline" checked',page()),str_replace('name="dlinline"','name="unknown"',page()),str_replace('</form>','<input type="hidden" name="extra" value="x"></form>',page()),str_replace('id="f1"','id="f1" onsubmit="x()"',page()),str_replace('id="dlw"','id="dlw" name="submit"',page()),str_replace('method="post"','method="get"',page()),str_replace($a,'https://evil.test/?AbCd123456',page()),str_replace('ctt()','tick()',page()),'<html>Unknown</html>') as $html){$h=task(tempDir(),$t,array(response($html)));check(stopped($h,$h->GetDownloadInfo(),'COUNTDOWN_FORM_UNCONFIRMED')&&count($h->calls)===1,'unknown/unsafe form not submitted');}
$h=task(tempDir(),$t,array(response(page(),200,'',true)));check(stopped($h,$h->GetDownloadInfo(),'SESSION_UNCONFIRMED'),'unknown server cookie stops');
$h=task(tempDir(),$t,array(response(page())),$af);check(stopped($h,$h->GetDownloadInfo(),'AF_UNCONFIRMED'),'no invented affiliate state');
$h=task(tempDir(),$t,array(response(str_replace('AF=12345','AF=54321',$afHtml))),$af);check(stopped($h,$h->GetDownloadInfo(),'SESSION_UNCONFIRMED')&&count($h->calls)===1,'AF value mismatch no reload');
$h=task(tempDir(),$t,array(response($afHtml),response($afHtml)),$af);check(stopped($h,$h->GetDownloadInfo(),'AF_RELOAD_UNCONFIRMED')&&count($h->calls)===2,'repeated AF initialization no loop');
$h=task(tempDir(),$t,array($e60,$e60),$af);check(stopped($h,$h->GetDownloadInfo(),'TRANSPORT_FAILED')&&count($h->calls)===2,'TLS error not auto-retried; only verified root fallback');
$h=task(tempDir(),$t,array(response($afHtml),$e60),$af);check(stopped($h,$h->GetDownloadInfo(),'TRANSPORT_FAILED')&&count($h->calls)===2,'no alternate trust retry after first HTTP');
$rr=response(page());$rr['request_evidence']='EX-QX-HX-UA_X-CKX';$h=task(tempDir(),$t,array($rr));check(stopped($h,$h->GetDownloadInfo(),'REQUEST_UNCONFIRMED'),'unknown wire proof stops');
// M1-B: two queued shares; no overlapping parser reservation, shared spacing.
$d=tempDir();$h=task($d,$t,array(response(page())));check(waiting($h->GetDownloadInfo(),61),'A begins countdown');
$h=task($d,$t+1,array(),$b);check(waiting($h->GetDownloadInfo(),60)&&!$h->calls&&rowFor($d,'Other12345')['retries']===0,'B queues without site request or retry charge');
$h=task($d,$t+2,array(),$af);check(stopped($h,$h->GetDownloadInfo(),'SHARE_INPUT_CONFLICT')&&!$h->calls,'same ID different URL cannot resume reservation');
$h=task($d,$t+61,array(),$b);check(waiting($h->GetDownloadInfo(),60)&&!$h->calls,'B cannot steal elapsed but unconsumed A reservation');
$h=task($d,$t+61,array(response($direct)));check($h->GetDownloadInfo()['downloadurl']===$link&&count($h->calls)===1,'A hands off once');
$h=task($d,$t+120,array(),$b);check(waiting($h->GetDownloadInfo(),1)&&!$h->calls,'B observes dispatch spacing');
$h=task($d,$t+121,array(response(page('Other12345'))),$b);check(waiting($h->GetDownloadInfo(),61)&&count($h->calls)===1&&rowFor($d,'Other12345')['retries']===0,'B starts fresh GET after A; local queue not retry');
$h=task($d,$t+182,array(response($direct)),$b);check($h->GetDownloadInfo()['downloadurl']===$link&&$h->calls[0]['post']===array(),'B can complete after A');
// Explicit long waits, shared across tasks, exact deadline and chunking.
$d=tempDir();$h=task($d,$t,array(response('<p>You must wait 60 minutes</p>')));check(waiting($h->GetDownloadInfo(),1800)&&stored($d)['cooldown']===$t+3601&&rowFor($d)['phase']==='RETRY','explicit hour wait retained; native chunk 1800');
$h=task($d,$t+1,array(),$b);check(waiting($h->GetDownloadInfo(),1800)&&!$h->calls,'B shares A cooldown');
$h=task($d,$t+1800);check(waiting($h->GetDownloadInfo(),1800)&&!$h->calls&&rowFor($d)['retries']===0,'first wait chunk not network or retry');
$h=task($d,$t+3600);check(waiting($h->GetDownloadInfo(),1)&&!$h->calls,'rounding protection before explicit deadline');
$h=task($d,$t+3601,array(response(page())));check(waiting($h->GetDownloadInfo(),61)&&$h->calls[0]['post']===null&&rowFor($d)['retries']===1,'one fresh GET at server deadline, retry counted');
$h=task($d,$t+3662,array(response($direct)));check($h->GetDownloadInfo()['downloadurl']===$link,'retry completes normal countdown, not prior POST replay');
// HTTP delta/date, conflicts and invalid/over-budget waits.
foreach(array(array(response('',429,'90'),91),array(response('',503,gmdate('D, d M Y H:i:s',$t+777).' GMT'),777),array(response('Vous devez attendre encore 4 minutes'),241),array(response('You must wait 9 minutes',429,'900'),901),array(response('You must wait 10 minutes',503,'30'),601),array(response('',429,'0'),1)) as $case){$d=tempDir();$h=task($d,$t,array($case[0]));check(waiting($h->GetDownloadInfo(),$case[1])&&stored($d)['cooldown']===$t+$case[1],'explicit Retry-After or page time, later deadline wins');}
$d=tempDir();$rr=response('',429);$rr['retry_values']=array('10','100');$h=task($d,$t,array($rr));check(waiting($h->GetDownloadInfo(),101),'multiple valid headers use latest');
foreach(array(response('',429,'-5'),response('',503,'nonsense'),response('',429,'999999999999999999999'),response('You must wait 2 days'),response('You must wait 1 hour and 15 minutes'),response('You must wait 1.5 minutes')) as $rr){$d=tempDir();$h=task($d,$t,array($rr));check(stopped($h,$h->GetDownloadInfo(),'INVALID_RETRY_DEADLINE')&&stored($d)['hard']===$t+86400,'invalid/ambiguous time fails closed, shared hold');}
$d=tempDir();$h=task($d,$t,array(response('',429,'172800')));check(stopped($h,$h->GetDownloadInfo(),'RETRY_BUDGET_EXHAUSTED')&&stored($d)['cooldown']===$t+172801,'over-budget explicit wait never truncated');
$h=task($d,$t+2,array(),$b);check(stopped($h,$h->GetDownloadInfo(),'QUEUE_BUDGET_EXHAUSTED')&&!$h->calls,'other task cannot shorten over-budget server deadline');
// Backoff: exactly six fresh retries, no local early invocations charged.
$d=tempDir();$now=$t;$delays=array(300,600,1200,1800,1800,1800);
for($i=0;$i<6;$i++){
    $h=task($d,$now,array(response('You can only download one file at a time')));$r=$h->GetDownloadInfo();
    check(waiting($r,$delays[$i])&&count($h->calls)===1&&rowFor($d)['retries']===$i,'backoff step '.($i+1));
    $h=task($d,$now+1);check(waiting($h->GetDownloadInfo(),$delays[$i]-1)&&!$h->calls&&rowFor($d)['retries']===$i,'early requery no network/budget use');
    $now+=$delays[$i];
}
$h=task($d,$now,array(response('',503)));check(stopped($h,$h->GetDownloadInfo(),'RETRY_BUDGET_EXHAUSTED')&&rowFor($d)['retries']===6&&count($h->calls)===1,'six actual retries then terminal result');
$h=task($d,$now+1801);check(stopped($h,$h->GetDownloadInfo(),'STATE_TERMINAL')&&!$h->calls,'exhausted task not automatically resumed');
foreach(array(array('error'=>'CURL_ERRNO_7','http'=>0),array('error'=>'CURL_ERRNO_28','http'=>0)) as $rr){$h=task(tempDir(),$t,array($rr));check(waiting($h->GetDownloadInfo(),300)&&count($h->calls)===1,'bounded pre-POST transient network retry');}
foreach(array(array('error'=>'DNS_OR_ADDRESS_REJECTED'),array('error'=>'CURL_ERRNO_28','http'=>200),array('error'=>'PAGE_TOO_LARGE'),array('error'=>'NON_HTML_RESPONSE')) as $rr){$h=task(tempDir(),$t,array($rr));check(stopped($h,$h->GetDownloadInfo(),'TRANSPORT_FAILED'),'noneligible network/parser failure stops');}
// Hard restrictions override wait hint, stop already queued tasks.
$d=tempDir();$h=task($d,$t,array(response('You must wait 2 seconds')));$h->GetDownloadInfo();$h=task($d,$t+1,array(),$b);$h->GetDownloadInfo();
$h=task($d,$t+3,array(response('IP Locked. You must wait 5 minutes',429,'30')));check(stopped($h,$h->GetDownloadInfo(),'PROVIDER_RESTRICTED')&&stored($d)['hard']===$t+304&&rowFor($d,'Other12345')['phase']==='STOP','hard restriction overrides wait and stops queued shares');
$h=task($d,$t+305,array(),$b);check(stopped($h,$h->GetDownloadInfo(),'STATE_TERMINAL')&&!$h->calls,'queued stopped task cannot automatically resume after hold');
foreach(array(array('unusual usage detected','PROVIDER_RESTRICTED'),array('Daily traffic limit reached','PROVIDER_RESTRICTED'),array('Download quota exceeded','PROVIDER_RESTRICTED'),array('<div class="g-recaptcha"></div>','CAPTCHA_REQUIRED'),array('Only premium users','PREMIUM_REQUIRED'),array('<input type="password">','ACCESS_RESTRICTED'),array('File not found','FILE_NOT_FOUND'),array('File is private','ACCESS_RESTRICTED')) as $c){$h=task(tempDir(),$t,array(response($c[0].'<p>You must wait 15 minutes</p>')));check(stopped($h,$h->GetDownloadInfo(),$c[1]),'hard/permanent reason wins over wait: '.$c[1]);}
// POST rejection allows fresh GET; uncertain POST never repeated.
$d=tempDir();$h=task($d,$t,array(response(page())));$h->GetDownloadInfo();$h=task($d,$t+61,array(response('You must wait 10 minutes')));check(waiting($h->GetDownloadInfo(),601)&&count($h->calls)===1&&$h->calls[0]['post']===array()&&rowFor($d)['phase']==='RETRY'&&rowFor($d)['name']==='','explicit POST rejection consumes prior form and schedules fresh GET');
$h=task($d,$t+661);check(waiting($h->GetDownloadInfo(),1)&&!$h->calls,'POST rejection wait cannot be shortened');
$h=task($d,$t+662,array(response(page())));check(waiting($h->GetDownloadInfo(),61)&&$h->calls[0]['post']===null,'POST retry starts GET, not old POST');
foreach(array(array(array('error'=>'CURL_ERRNO_28','http'=>0),'POST_OUTCOME_UNCERTAIN'),array(response('unknown'),'POST_LINK_UNCONFIRMED'),array(response($direct,200,'',true),'POST_SESSION_OR_COUNTDOWN'),array(response($direct.$direct),'POST_LINK_UNCONFIRMED'),array(response(str_replace($link,'https://evil.test/MockDirect123',$direct)),'POST_LINK_UNCONFIRMED'),array(response(str_replace('href=','onclick="x()" href=',$direct)),'POST_LINK_UNCONFIRMED'),array(response(page()),'POST_SESSION_OR_COUNTDOWN'),array(response('',302,'',false,$link),'HTTP_FAILURE'),array(response($direct.'<p>You must wait 30 minutes</p>'),'AMBIGUOUS_RESTRICTION'),array(response('unexpected',503),'POST_OUTCOME_UNCERTAIN')) as $case){$d=tempDir();$h=task($d,$t,array(response(page())));$h->GetDownloadInfo();$h=task($d,$t+61,array($case[0]));check(stopped($h,$h->GetDownloadInfo(),$case[1])&&count($h->calls)===1,'POST failure stops: '.$case[1]);$h=task($d,$t+62);check(stopped($h,$h->GetDownloadInfo(),'STATE_TERMINAL')&&!$h->calls,'no replay after failed POST');}
$d=tempDir();$h=task($d,$t,array(response(page())));$h->GetDownloadInfo();$h=task($d,$t+61,array(response($direct)));$h->dns=false;check(stopped($h,$h->GetDownloadInfo(),'DIRECT_DNS_OR_ADDRESS_REJECTED'),'public DNS validation before handoff');
$d=tempDir();$h=task($d,$t,array($e60,response(page())));$h->GetDownloadInfo();$h=task($d,$t+61);$h->failCa=true;check(stopped($h,$h->GetDownloadInfo(),'TLS_CA_FILE_FAILED')&&!$h->calls,'CA reconstruction failure before POST');
$d=tempDir();$h=task($d,$t,array(response($afHtml),response(page())),$af);$h->GetDownloadInfo();$h=task($d,$t+61,array(response($direct)),$af);$h->wireOverride='AF=12345; OTHER=secret';check(stopped($h,$h->GetDownloadInfo(),'REQUEST_UNCONFIRMED'),'reject unverified additional cookie');
// Long countdown chunks are distinct from retries; early calls bounded.
$d=tempDir();$h=task($d,$t,array(response(page('AbCd123456','1 KB','file.zip',7200))));check(waiting($h->GetDownloadInfo(),1800),'long normal countdown chunk');
for($j=1;$j<=4;$j++){$h=task($d,$t+1800*$j);check(waiting($h->GetDownloadInfo(),$j===4?1:1800)&&!$h->calls&&rowFor($d)['early']===0,'legitimate countdown chunk not early');}
$h=task($d,$t+7201,array(response($direct)));check($h->GetDownloadInfo()['downloadurl']===$link,'long countdown one POST only after full deadline');
$d=tempDir();$h=task($d,$t,array(response(page())));$h->GetDownloadInfo();for($j=1;$j<=3;$j++){$h=task($d,$t+$j);check(waiting($h->GetDownloadInfo(),61-$j)&&!$h->calls,'bounded early countdown call');}$h=task($d,$t+4);check(stopped($h,$h->GetDownloadInfo(),'COUNTDOWN_EARLY_LIMIT')&&!$h->calls,'too many early calls consume reservation');
// State integrity, expiry, crash and locking.
$d=tempDir();$h=task($d,$t,array(response(page())));$h->GetDownloadInfo();$h=task($d,$t-1);check(stopped($h,$h->GetDownloadInfo(),'CLOCK_CHANGED')&&!$h->calls,'clock rollback fails closed');
$h=task($d,$t+961);check(stopped($h,$h->GetDownloadInfo(),'STATE_EXPIRED')&&!$h->calls,'expired countdown cannot POST');
$h=task($d,$t+962,array(response(page())));check(waiting($h->GetDownloadInfo(),61)&&$h->calls[0]['post']===null,'subsequent deliberate new task starts fresh GET');
$d=tempDir();$h=task($d,$t,array(response(page())));$h->GetDownloadInfo();$h=task($d,$t+61,array(new Exception('simulated crash')));check(stopped($h,$h->GetDownloadInfo(),'RUNTIME_ERROR')&&rowFor($d)['phase']==='STOP','crash before completed POST return preserves tombstone');$h=task($d,$t+62);check(stopped($h,$h->GetDownloadInfo(),'STATE_TERMINAL')&&!$h->calls,'crashed POST never replayed');
$d=tempDir();file_put_contents($d.'/state.json','bad');chmod($d.'/state.json',0600);$h=task($d,$t);check(stopped($h,$h->GetDownloadInfo(),'STATE_INVALID')&&!$h->calls,'corrupt JSON fails closed');
$d=tempDir();chmod($d,0755);$h=task($d,$t);check(stopped($h,$h->GetDownloadInfo(),'STATE_DIRECTORY')&&!$h->calls,'private directory required');chmod($d,0700);
$d=tempDir();$lock=fopen($d.'/.lock','c+');chmod($d.'/.lock',0600);flock($lock,LOCK_EX);$h=task($d,$t);check(waiting($h->GetDownloadInfo(),60)&&!$h->calls,'lock contention defers without request');flock($lock,LOCK_UN);fclose($lock);
$d=tempDir();symlink('/dev/null',$d.'/state.json');$h=task($d,$t);check(stopped($h,$h->GetDownloadInfo(),'STATE_INVALID')&&!$h->calls,'state symlink rejected');
$d=tempDir();$h=task($d,$t,array(response(page())));$h->GetDownloadInfo();chmod($d.'/state.json',0644);$h=task($d,$t+61);check(stopped($h,$h->GetDownloadInfo(),'STATE_INVALID')&&!$h->calls,'state with incorrect mode rejected');
// Further limits: multiple queued tasks and cooldown extension, terminal evidence,
// state capacity and same-ID input conflict do not contact the site.
$d=tempDir();$h=task($d,$t,array(response('You must wait 1 second')));$h->GetDownloadInfo();
$h=task($d,$t+1,array(),$b);$h->GetDownloadInfo();$h=task($d,$t+2,array(response('',429,'600')));check(waiting($h->GetDownloadInfo(),601)&&stored($d)['cooldown']===$t+603,'later restriction extends provider cooldown');
$h=task($d,$t+3,array(),$b);check(waiting($h->GetDownloadInfo(),600)&&!$h->calls,'queued share observes extended cooldown');
$d=tempDir();$h=task($d,$t,array(response('IP Locked')));$h->GetDownloadInfo();$h=task($d,$t+1,array(),$b);check(stopped($h,$h->GetDownloadInfo(),'PROVIDER_HOLD')&&!$h->calls&&rowFor($d,'Other12345')['phase']==='STOP','new share denied during provider hold without request');
$d=tempDir();$h=task($d,$t,array(response('Only premium users',429,'300')));check(stopped($h,$h->GetDownloadInfo(),'PREMIUM_REQUIRED')&&stored($d)['cooldown']===$t+301,'terminal access error still preserves server cooldown');
$d=tempDir();$h=task($d,$t,array(response(page())));$h->GetDownloadInfo();$h=task($d,$t+61,array(response('<p>You must wait 15 minutes</p><a href="/unknown-ticket">Link</a>')));check(stopped($h,$h->GetDownloadInfo(),'AMBIGUOUS_RESTRICTION')&&stored($d)['cooldown']===$t+962,'POST with unverified link stops; cooldown preserved');
$d=tempDir();$h=task($d,$t,array(response('',429,'120')));$h->GetDownloadInfo();$h=task($d,$t+121,array(response('',503,'86300')));check(stopped($h,$h->GetDownloadInfo(),'RETRY_BUDGET_EXHAUSTED')&&stored($d)['cooldown']===$t+86422,'later wait extends past original retry budget, no early query');
$d=tempDir();$h=task($d,$t,array(response(page())));$h->GetDownloadInfo();for($j=1;$j<128;$j++){ $h=task($d,$t+1,array(),'https://1fichier.com/?Queue'.sprintf('%05d',$j)); if(!waiting($h->GetDownloadInfo(),60)||$h->calls)throw new Exception('queue capacity fixture'); }
$h=task($d,$t+1,array(),'https://1fichier.com/?Overflow1');check(stopped($h,$h->GetDownloadInfo(),'STATE_CAPACITY')&&!$h->calls&&count(stored($d)['records'])===128,'record capacity bounded, no untracked network request');
$d=tempDir();$h=task($d,$t,array(response(page())));$h->GetDownloadInfo();$s=stored($d);$s['records'][hash('sha256','AbCd123456')]['due']=$t+99999;file_put_contents($d.'/state.json',json_encode($s));$h=task($d,$t+61);check(stopped($h,$h->GetDownloadInfo(),'STATE_INVALID')&&!$h->calls,'corrupt deadline rejected');
$d=tempDir();$h=task($d,$t,array(response('',429,'90')));$h->GetDownloadInfo();$h=task($d,$t+90,array(),$af);check(stopped($h,$h->GetDownloadInfo(),'SHARE_INPUT_CONFLICT')&&!$h->calls,'same share different affiliate cannot take retry state');
$d=tempDir();$h=task($d,$t,array(array('error'=>'PAGE_TOO_LARGE','http'=>429,'retry_values'=>array('172800'))));check(stopped($h,$h->GetDownloadInfo(),'INCOMPLETE_LIMIT_RESPONSE')&&stored($d)['hard']===$t+172801,'incomplete HTTP 429 preserves longer known deadline without retry');
$d=tempDir();$rr=response('',503,'172800');$rr['request_evidence']='EX-QX-HX-UA_X-CKX';$h=task($d,$t,array($rr));check(stopped($h,$h->GetDownloadInfo(),'REQUEST_UNCONFIRMED')&&stored($d)['hard']===$t+172801,'unconfirmed wire limit response holds until longer header deadline');
$d=tempDir();$h=task($d,$t,array(response("\xff",429,'172800')));check(stopped($h,$h->GetDownloadInfo(),'INVALID_PAGE_ENCODING')&&stored($d)['hard']===$t+172801,'invalid encoding limit response preserves longer header deadline');
$d=tempDir();$rr=response('You must wait 1 hour and 15 minutes',429);$rr['retry_values']=array('bad','172800');$h=task($d,$t,array($rr));check(stopped($h,$h->GetDownloadInfo(),'INVALID_RETRY_DEADLINE')&&stored($d)['hard']===$t+172801,'invalid conflicting indication cannot shorten another valid longer deadline');
// Explicit DSM constant keys rather than guessing return field names.

// M1 R2: Q1 observed a recognized wait/busy hint on an otherwise exact GET
// countdown. A fresh GET after the later deadline, never the old form.
$busyPage=page('Other12345').'<p>You can only download one file at a time</p>';
$d=tempDir();$h=task($d,$t,array(response(page())));check(waiting($h->GetDownloadInfo(),61),'R2 A countdown');
$h=task($d,$t+1,array(),$b);check(waiting($h->GetDownloadInfo(),60)&&!$h->calls,'R2 B waits for A reservation');
$h=task($d,$t+61,array(response($direct)));check($h->GetDownloadInfo()['downloadurl']===$link,'R2 A hands off; native transfer may still be active');
$h=task($d,$t+121,array(response($busyPage)),$b);$r=$h->GetDownloadInfo();check(waiting($r,300)&&count($h->calls)===1&&$h->calls[0]['post']===null&&in_array('GET_COUNTDOWN_RESTRICTION',$h->events,true)&&rowFor($d,'Other12345')['phase']==='RETRY'&&rowFor($d,'Other12345')['name']===''&&rowFor($d,'Other12345')['retries']===0&&stored($d)['cooldown']===$t+421,'R2 B mixed GET becomes retry, no form saved or POST');
$c='https://1fichier.com/?Third12345';$h=task($d,$t+122,array(),$c);check(waiting($h->GetDownloadInfo(),299)&&!$h->calls,'R2 C shares extended cooldown');
$h=task($d,$t+420,array(),$b);check(waiting($h->GetDownloadInfo(),1)&&!$h->calls,'R2 no early request');
$h=task($d,$t+421,array(response($busyPage)),$b);check(waiting($h->GetDownloadInfo(),600)&&count($h->calls)===1&&$h->calls[0]['post']===null&&rowFor($d,'Other12345')['retries']===1,'R2 persistent mixed GET advances retry budget');
$h=task($d,$t+1021,array(response(page('Other12345'))),$b);check(waiting($h->GetDownloadInfo(),61)&&count($h->calls)===1&&$h->calls[0]['post']===null&&rowFor($d,'Other12345')['phase']==='COUNTDOWN','R2 restriction clears; new GET, new countdown');
$h=task($d,$t+1081,array(),$b);check(waiting($h->GetDownloadInfo(),1)&&!$h->calls,'R2 fresh countdown must fully elapse');
$h=task($d,$t+1082,array(response($direct)),$b);check($h->GetDownloadInfo()['downloadurl']===$link&&count($h->calls)===1&&$h->calls[0]['post']===array(),'R2 B one POST only after fresh countdown');
$h=task($d,$t+1083,array(),$b);check(stopped($h,$h->GetDownloadInfo(),'STATE_TERMINAL')&&!$h->calls,'R2 consumed form never replayed');
foreach(array(array('You must wait 10 seconds','',60,61),array('You must wait 10 minutes','900',60,901),array('You can only download one file at a time','',900,901),array('You must wait 1 hour','120',60,1800)) as $case){
    $d=tempDir();$h=task($d,$t,array(response(page('AbCd123456','1 KB','file.zip',$case[2]).'<p>'.$case[0].'</p>',200,$case[1])));check(waiting($h->GetDownloadInfo(),$case[3])&&count($h->calls)===1&&rowFor($d)['phase']==='RETRY','R2 later deadline or timer floor wins');
}
check(stored($d)['cooldown']===$t+3601,'R2 long server deadline not truncated by native wait chunk');
$d=tempDir();$h=task($d,$t,array(response(page().'<p>You must wait 48 hours</p>')));check(stopped($h,$h->GetDownloadInfo(),'RETRY_BUDGET_EXHAUSTED')&&stored($d)['cooldown']===$t+172801,'R2 mixed GET over budget retains provider deadline');
$d=tempDir();$now=$t;foreach(array(300,600,1200,1800,1800,1800) as $delay){$h=task($d,$now,array(response(page().'<p>already downloading</p>')));check(waiting($h->GetDownloadInfo(),$delay)&&count($h->calls)===1&&$h->calls[0]['post']===null,'R2 repeated mixed GET is bounded');$now+=$delay;}
$h=task($d,$now,array(response(page().'<p>already downloading</p>')));check(stopped($h,$h->GetDownloadInfo(),'RETRY_BUDGET_EXHAUSTED')&&rowFor($d)['retries']===6,'R2 retry cap unchanged');
$h=task($d,$now+1801,array());check(stopped($h,$h->GetDownloadInfo(),'STATE_TERMINAL')&&!$h->calls,'R2 no automatic restart after exhaustion');
$d=tempDir();$h=task($d,$t,array($e60,response($afHtml),response(page().'<p>already downloading</p>')),$af);check(waiting($h->GetDownloadInfo(),300)&&count($h->calls)===3&&$h->calls[2]['cookie']==='AF=12345'&&rowFor($d)['phase']==='RETRY','R2 R46 and AF reload may enter mixed GET retry');
$mix=page().'<p>You must wait 15 minutes</p>';
foreach(array(
 array(response($mix,200,'',true),'AMBIGUOUS_RESTRICTION'),
 array(response($mix,200,'',false,$a),'AMBIGUOUS_RESTRICTION'),
 array(response($mix.$direct),'AMBIGUOUS_RESTRICTION'),
 array(response($mix.'<meta http-equiv="refresh" content="0;url=/">'),'AMBIGUOUS_RESTRICTION'),
 array(response($mix.'<form></form>'),'AMBIGUOUS_RESTRICTION'),
 array(response(str_replace($a,$b,$mix)),'AMBIGUOUS_RESTRICTION'),
 array(response(str_replace('1 KB','0 KB',$mix)),'AMBIGUOUS_RESTRICTION'),
 array(response(str_replace('name="dlinline"','name="unknown"',$mix)),'AMBIGUOUS_RESTRICTION'),
 array(response($mix,429),'AMBIGUOUS_RESTRICTION'),
 array(response($mix,503),'AMBIGUOUS_RESTRICTION'),
 array(response($mix.'<p>IP Locked</p>'),'PROVIDER_RESTRICTED'),
 array(response($mix.'<div class="g-recaptcha"></div>'),'CAPTCHA_REQUIRED'),
 array(response($mix.'<p>Only premium users</p>'),'PREMIUM_REQUIRED'),
 array(response($mix.'<p>File is private</p>'),'ACCESS_RESTRICTED'),
 array(response($mix.'<p>You must wait 2 days</p>'),'INVALID_RETRY_DEADLINE')
) as $case){$d=tempDir();$h=task($d,$t,array($case[0]));check(stopped($h,$h->GetDownloadInfo(),$case[1])&&count($h->calls)===1&&rowFor($d)['phase']==='STOP','R2 mixed GET retains stop boundary: '.$case[1]);}
$d=tempDir();$h=task($d,$t,array(response(page())));$h->GetDownloadInfo();$h=task($d,$t+61,array(response($mix)));check(stopped($h,$h->GetDownloadInfo(),'AMBIGUOUS_RESTRICTION')&&count($h->calls)===1&&rowFor($d)['phase']==='STOP','R2 no relaxation of POST mixed form');

define('DOWNLOAD_COUNT','DS_COUNT');define('DOWNLOAD_ISQUERYAGAIN','DS_QUERY');define('DOWNLOAD_ISPARALLELDOWNLOAD','DS_PARALLEL');define('DOWNLOAD_URL','DS_URL');define('DOWNLOAD_FILENAME','DS_FILENAME');define('DOWNLOAD_ERROR','DS_ERROR');define('ERR_FILE_NO_EXIST',114);
$d=tempDir();$h=task($d,$t,array(response(page())));$r=$h->GetDownloadInfo();check($r['DS_COUNT']===61&&$r['DS_QUERY']===1&&$r['DS_PARALLEL']===0&&!isset($r['DS_URL']),'framework wait constant mapping');$h=task($d,$t+61,array(response($direct)));$r=$h->GetDownloadInfo();check($r['DS_URL']===$link&&$r['DS_FILENAME']==='Synthetic & file.zip'&&$r['DS_PARALLEL']===0,'framework native handoff constant mapping');
$h=task(tempDir(),$t,array(response('',404)));$r=$h->GetDownloadInfo();check($r===array('DS_ERROR'=>114),'framework terminal error mapping, no marker URL');
echo "TOTAL: $n passed\n";
