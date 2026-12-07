<?php
/** M0 A1, diagnostic only. No 1fichier network access. PHP 5.6. */
class Syno1FichierWaitDiag
{
    const MARKER = 'https://raw.githubusercontent.com/hwakeyeTW/DownloadStation-Plugins/f6beec39ac2f2ecf4ad8d821268a1d8f340e0006/LICENSE';
    private $url;
    private $hostInfo;
    public function __construct($Url, $Username, $Password, $HostInfo) {
        $this->url = $Url; $this->hostInfo = $HostInfo;
    }
    private function key($k, $fallback) { return defined($k) ? constant($k) : $fallback; }
    public function Verify($ClearCookie = true) { return $this->key('USER_IS_FREE', 5); }
    protected function now() { return time(); }
    protected function directory() { return '/tmp/ds-1fichier-wait-diag-r1'; }
    private function result($url, $name) {
        $r = array($this->key('DOWNLOAD_URL','downloadurl')=>$url,
            $this->key('DOWNLOAD_FILENAME','filename')=>$name,
            $this->key('DOWNLOAD_ISPARALLELDOWNLOAD','isparalleldownload')=>0);
        if (defined('INFO_NAME') && is_array($this->hostInfo) && isset($this->hostInfo[constant('INFO_NAME')]))
            $r[constant('INFO_NAME')] = $this->hostInfo[constant('INFO_NAME')];
        return $r;
    }
    private function report($label) { return $this->result(self::MARKER, 'A1-' . $label . '.txt'); }
    private function waitResult($seconds, $variant) {
        $r = array($this->key('DOWNLOAD_COUNT','count')=>$seconds,
            $this->key('DOWNLOAD_ISQUERYAGAIN','isqueryagain')=>1,
            $this->key('DOWNLOAD_ISPARALLELDOWNLOAD','isparalleldownload')=>0);
        if ($variant !== 'plain') $r[$this->key('DOWNLOAD_FILENAME','filename')] = 'A1-WAIT-PENDING.txt';
        if ($variant === 'url') $r[$this->key('DOWNLOAD_URL','downloadurl')] = 'https://wait-diag.invalid/no-download';
        if (defined('INFO_NAME') && is_array($this->hostInfo) && isset($this->hostInfo[constant('INFO_NAME')]))
            $r[constant('INFO_NAME')] = $this->hostInfo[constant('INFO_NAME')];
        return $r;
    }
    public function GetDownloadInfo() {
        // Reserved test URLs only; fresh run IDs are mandatory for distinct tasks.
        if (!is_string($this->url) || !preg_match('~\Ahttps://(?:wait-diag\.invalid|example\.com)/ds-1fichier/(plain|name|url)/(15|60|1800)/([a-z0-9]{8,32})\z~D', $this->url, $m))
            return array($this->key('DOWNLOAD_ERROR','error')=>$this->key('ERR_NOT_SUPPORT_TYPE',116));
        $dir = $this->directory(); $now = $this->now();
        if (!is_dir($dir)) @mkdir($dir, 0700);
        clearstatcache(true, $dir);
        if (is_link($dir) || !is_dir($dir) || (fileperms($dir)&0777)!==0700 ||
            (function_exists('posix_geteuid') && fileowner($dir)!==posix_geteuid())) return $this->report('STATE_DIRECTORY_ERROR');
        // One directory-wide nonblocking lock serializes cleanup and state updates.
        $lockpath = $dir . '/.lock';
        if (is_link($lockpath)) return $this->report('STATE_LOCK_ERROR');
        $old = umask(0077); $lock = @fopen($lockpath, 'c+'); umask($old);
        if (!$lock) return $this->report('STATE_LOCK_ERROR');
        if (!flock($lock, LOCK_EX|LOCK_NB)) { fclose($lock); return $this->report('STATE_BUSY'); }
        try { $result = $this->runLocked($dir, $m[1], (int)$m[2], $m[3], $now); }
        catch (Exception $e) { $result = $this->report('STATE_ERROR'); }
        flock($lock, LOCK_UN); fclose($lock);
        return $result;
    }
    private function runLocked($dir, $variant, $seconds, $run, $now) {
        $file = $dir . '/' . $run . '.json';
        $files = glob($dir . '/*.json');
        if ($files === false) return $this->report('STATE_LIMIT');
        $remaining = count($files);
        foreach ($files as $p) {
            if ($p !== $file && !is_link($p) && is_file($p) && filemtime($p) < $now-14400 && @unlink($p)) $remaining--;
        }
        if (is_link($file)) return $this->report('STATE_ERROR');
        clearstatcache(true, $file);
        if (!file_exists($file)) {
            if ($remaining >= 128) return $this->report('STATE_LIMIT');
            $s = array('start'=>$now,'seconds'=>$seconds,'variant'=>$variant,'url'=>$this->url,'calls'=>1,'done'=>false);
            if (!$this->save($dir,$file,$s)) return $this->report('STATE_SAVE_ERROR');
            return $this->waitResult($seconds,$variant);
        }
        if (!is_file($file) || filesize($file)>512) return $this->report('STATE_ERROR');
        $s = json_decode(@file_get_contents($file),true);
        if (!is_array($s) || !isset($s['start'],$s['seconds'],$s['variant'],$s['url'],$s['calls'],$s['done']) ||
            !is_int($s['start']) || !is_int($s['calls']) || !is_bool($s['done']) ||
            $s['seconds']!==$seconds || $s['variant']!==$variant || $s['url']!==$this->url || $s['calls']<1 || $s['calls']>4)
            return $this->report('STATE_MISMATCH');
        $elapsed = $now - $s['start'];
        if ($elapsed<0 || $elapsed>$seconds+3600) return $this->report('STATE_EXPIRED');
        if ($s['done']) return $this->report('RUN_ALREADY_DONE');
        if ($elapsed<$seconds && $s['calls']>=3) {
            $s['done']=true;
            if (!$this->save($dir,$file,$s)) return $this->report('STATE_SAVE_ERROR');
            return $this->report('EARLY_REENTRY_LIMIT');
        }
        $s['calls']++;
        if ($elapsed >= $seconds) $s['done']=true;
        if (!$this->save($dir,$file,$s)) return $this->report('STATE_SAVE_ERROR');
        if (!$s['done']) return $this->waitResult($seconds-$elapsed,$variant);
        return $this->report('WAIT_OK-' . $run . '-' . $variant . '-REQ' . $seconds . '-ELAPSED' . $elapsed . '-CALLS' . $s['calls']);
    }
    private function save($dir,$path,$state) {
        $tmp = @tempnam($dir,'write-');
        if ($tmp===false || dirname($tmp)!==$dir) { if ($tmp!==false) @unlink($tmp); return false; }
        $data = json_encode($state);
        $ok = @chmod($tmp,0600) && @file_put_contents($tmp,$data)===strlen($data) && @rename($tmp,$path);
        if (!$ok) @unlink($tmp);
        return $ok;
    }
}
