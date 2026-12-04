<?php
require __DIR__ . '/host.php';
class NativeStorageHost extends SynoFileHostingGofile {
    public $calls = 0;
    public $events = array();
    public $baseOverride = null;
    protected function extensionsReady() { return true; }
    protected function diagnostic($stage) { $this->events[] = $stage; }
    protected function requestApi($path,$method='GET',$headers=array()) {
        $this->calls++;
        throw new RuntimeException('unexpected API call');
    }
    protected function stateBase() {
        return $this->baseOverride === null ? parent::stateBase() : $this->baseOverride;
    }
    public function baseForTest() { return $this->stateBase(); }
    public function directoryForTest() { return $this->stateDirectory(); }
}
$n = 0;
function checkNative($value, $message) {
    global $n;
    if (!$value) { fwrite(STDERR, 'FAIL: '.$message."\n"); exit(1); }
    $n++; echo 'PASS: '.$message."\n";
}
$base = getenv('GF_TEST_BASE');
if (!is_string($base) || strpos(basename($base), 'gf030-native-') !== 0 || !is_dir($base) || count(scandir($base)) !== 2) exit(2);
$h = new NativeStorageHost('https://gofile.io/d/AbC123xy?ds_localdiag=1','','',array());
checkNative($h->baseForTest()==='/tmp', 'production state base explicitly /tmp, independent of TMPDIR');
$h->baseOverride=$base;
$r = $h->GetDownloadInfo();
checkNative(strpos($r['filename'], 'GF030-PHP')===0 && strpos($r['filename'], 'LOCAL_CHECKS_PASSED-IO_OK-TMP_NOT_RUN') !== false && !$h->calls, 'isolated real private directory and IO check');
$dir = $h->directoryForTest();
checkNative(is_dir($dir) && dirname($dir)===$base && (fileperms($dir)&0777)===0700 && count(scandir($dir))===2, 'private directory mode and probe cleanup');
chmod($dir, 0755);
$r = $h->GetDownloadInfo();
checkNative(strpos($r['filename'], 'LOCAL_STORAGE_FAILED-SD_DIR_MODE_FAIL-TMP_OK') !== false && !$h->calls, 'incorrect directory mode refused, plain /tmp still usable');
checkNative((fileperms($dir)&0777)===0755, 'existing unsafe directory not silently changed');
rmdir($dir);
symlink($base,$dir);
$r=$h->GetDownloadInfo();
checkNative(strpos($r['filename'],'SD_DIR_SYMLINK')!==false && !$h->calls,'symlink directory refused');
unlink($dir);
$h->baseOverride=$base.'/absent';
$r=$h->GetDownloadInfo();
checkNative(strpos($r['filename'],'SD_TEMP_BASE_FAIL')!==false && !$h->calls,'missing base fails closed');
checkNative(count(scandir($base))===2,'no leftovers in isolated test directory');
echo "$n native storage checks passed\n";
