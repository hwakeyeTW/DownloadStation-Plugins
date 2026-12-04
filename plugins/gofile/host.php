<?php
/** Gofile.io for Synology Download Station, v0.3.0 Guest (opt-in installation of DSM6 0644 compatibility build). */
class SynoFileHostingGofile
{
    private $url;
    private $token;
    // Community-observed browser protocol, NOT a supported public integration API.
    const USER_AGENT = 'Synology-Gofile-Host/0.2.0';
    const LANGUAGE = 'en-US';
    const WEBSITE_SALT = '12af056dacea0b';
    private $hostInfo;
    private $trace = array();
    private $failure = '';

    public function __construct($Url, $Username, $Password, $HostInfo)
    {
        $this->url = is_string($Url) ? $Url : '';
        $this->token = ''; // Never use a personal account token.
        $this->hostInfo = $HostInfo;
        $this->recordStage('MODULE_CONSTRUCTED');
    }

    private function tokenValid()
    {
        return preg_match('/\A[A-Za-z0-9._~+\/-]{8,2048}={0,2}\z/D', $this->token) === 1;
    }

    private function key($name, $fallback)
    {
        return defined($name) ? constant($name) : $fallback;
    }

    private function errorResult($name, $fallback)
    {
        return array($this->key('DOWNLOAD_ERROR', 'error') => $this->key($name, $fallback));
    }

    private function isContentId($id)
    {
        return is_string($id) && preg_match('/\A(?:[A-Za-z0-9]{6}|[A-Za-z0-9]{8}|[A-Fa-f0-9]{8}(?:-[A-Fa-f0-9]{4}){3}-[A-Fa-f0-9]{12})\z/D', $id) === 1;
    }

    private function contentId()
    {
        if (preg_match('/[\x00-\x20\x7f\\\\]/', $this->url)) return false;
        $p = parse_url($this->url);
        if (!is_array($p) || !isset($p['scheme'], $p['host'], $p['path']) ||
            strtolower($p['scheme']) !== 'https' ||
            !in_array(strtolower($p['host']), array('gofile.io', 'www.gofile.io'), true) ||
            isset($p['user']) || isset($p['pass']) || isset($p['port'])) return false;
        if (!preg_match('~\A/d/([^/]+)/?\z~D', $p['path'], $m)) return false;
        return $this->isContentId($m[1]) ? $m[1] : false;
    }

    // HTTPS, bounded response, no redirects or automatic retries.
    protected function requestApi($path, $method = 'GET', $headers = array())
    {
        if (!function_exists('curl_init')) { $this->recordStage('CURL_UNAVAILABLE'); return false; }
        if (($method === 'POST' && $path !== '/accounts') ||
            ($method !== 'POST' && ($method !== 'GET' || strpos($path, '/contents/') !== 0))) return false;
        $stage = $method === 'POST' ? 'GUEST_HTTP_' : 'CONTENT_HTTP_';
        $this->recordStage($method === 'POST' ? 'GUEST_REQUEST' : 'CONTENT_REQUEST');
        $ch = curl_init('https://api.gofile.io' . $path);
        if ($ch === false) return false;
        $body = '';
        $limit = 1024 * 1024;
        $options = array(
            CURLOPT_HTTPHEADER => array_merge(array('Accept: application/json', 'Origin: https://gofile.io', 'Referer: https://gofile.io/'), $headers),
            CURLOPT_USERAGENT => self::USER_AGENT,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_WRITEFUNCTION => function ($handle, $chunk) use (&$body, $limit) {
                if (strlen($body) + strlen($chunk) > $limit) return 0;
                $body .= $chunk;
                return strlen($chunk);
            }
        );
        if ($method === 'POST') {
            $options[CURLOPT_POST] = true;
            $options[CURLOPT_POSTFIELDS] = '{}';
        }
        if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTPS')) $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
        if (!curl_setopt_array($ch, $options)) { curl_close($ch); return false; }
        $ok = curl_exec($ch);
        $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $errno = (int)curl_errno($ch);
        curl_close($ch);
        $this->recordStage($stage . $http);
        if ($ok === false) $this->recordStage('CURL_ERRNO_' . $errno);
        if ($http === 429) return array('status' => 'error-rateLimit');
        if ($ok === false || $http < 200 || $http >= 500 || ($http >= 300 && $http < 400)) { $this->recordStage('API_HTTP_OR_TRANSPORT_FAILED'); return false; }
        $j = json_decode($body, true, 32, JSON_BIGINT_AS_STRING);
        if (!is_array($j) || !isset($j['status']) || !is_string($j['status'])) { $this->recordStage('INVALID_API_JSON'); return false; }
        if ($j['status'] === 'ok' && ($http >= 300 || !isset($j['data']) || !is_array($j['data']))) return false;
        return $j;
    }

    protected function now() { return time(); }

    protected function websiteToken($token, $timestamp)
    {
        return hash('sha256', implode('::', array(self::USER_AGENT, self::LANGUAGE, $token,
            (string)floor($timestamp / 14400), self::WEBSITE_SALT)));
    }

    // DSM 6.2.4 / PHP 5.6.11 real-NAS evidence: the default temporary
    // base failed tempnam(), while a literal /tmp file passed chmod, lock,
    // write, flush and read. Use /tmp without changing global PHP settings.
    // Protected seam is used only for isolated local storage regression tests.
    protected function stateBase() { return '/tmp'; }

    // A private per-service-user directory, independent of module extraction path.
    // Do not trust a pre-existing symlink or a directory owned by another user.
    protected function stateDirectory()
    {
        $this->recordStage('SD_TEMP_BASE');
        $base = $this->stateBase();
        if (!is_string($base) || $base === '' || !is_dir($base)) { $this->recordStage('SD_TEMP_BASE_FAIL'); return false; }
        $this->recordStage('SD_TEMP_CREATE');
        $probe = @tempnam($base, 'gofile_uid_');
        if ($probe === false) { $this->recordStage('SD_TEMP_CREATE_FAIL'); return false; }
        // tempnam can silently fall back to a different base; do not use it.
        if (dirname($probe) !== $base) {
            @unlink($probe);
            $this->recordStage('SD_TEMP_PATH_MISMATCH');
            return false;
        }
        $this->recordStage('SD_FILEOWNER');
        $uid = @fileowner($probe);
        @unlink($probe);
        if ($uid === false) { $this->recordStage('SD_FILEOWNER_FAIL'); return false; }
        $dir = $base . '/gofile_ds_guest_v2_' . $uid;
        $this->recordStage('SD_MKDIR');
        if (!file_exists($dir) && !is_link($dir)) @mkdir($dir, 0700);
        clearstatcache(true, $dir);
        if (is_link($dir)) { $this->recordStage('SD_DIR_SYMLINK'); return false; }
        if (!is_dir($dir)) { $this->recordStage('SD_MKDIR_FAIL'); return false; }
        $this->recordStage('SD_DIR_OWNER');
        if (@fileowner($dir) !== $uid) { $this->recordStage('SD_DIR_OWNER_FAIL'); return false; }
        $this->recordStage('SD_DIR_MODE');
        $mode = @fileperms($dir);
        if ($mode === false || ($mode & 0777) !== 0700) { $this->recordStage('SD_DIR_MODE_FAIL'); return false; }
        $this->recordStage('SD_DIR_OK');
        return $dir;
    }

    // Reuse one guest identity; serialize initialization, never rotate on denial.
    // A failed account creation is throttled too. No secrets in messages/logs.
    protected function guestSession()
    {
        $dir = $this->stateDirectory();
        if ($dir === false) { $this->recordStage('STATE_DIRECTORY_FAILED'); return false; }
        $path = $dir . '/session.json';
        if (is_link($path) || (file_exists($path) && !is_file($path))) return false;
        $oldMask = umask(0077);
        $fp = @fopen($path, 'c+b');
        umask($oldMask);
        if ($fp === false) { $this->recordStage('STATE_OPEN_FAILED'); return false; }
        if (!@chmod($path, 0600) || !flock($fp, LOCK_EX | LOCK_NB)) { $this->recordStage('STATE_LOCK_FAILED'); fclose($fp); return false; }
        $state = stream_get_contents($fp, 4097);
        if ($state === false || strlen($state) > 4096) { $this->recordStage('STATE_READ_FAILED'); fclose($fp); return false; }
        $j = $state === '' ? array() : json_decode($state, true);
        if (!is_array($j)) { $this->recordStage('STATE_FORMAT_FAILED'); fclose($fp); return false; }
        if (isset($j['retryAfter']) && $j['retryAfter'] > $this->now()) { $this->recordStage('SESSION_COOLDOWN'); fclose($fp); return false; }
        if (isset($j['token'])) {
            $this->token = is_string($j['token']) ? $j['token'] : '';
            $this->recordStage('SESSION_REUSED');
            fclose($fp);
            if (!$this->tokenValid()) { $this->recordStage('GUEST_TOKEN_INVALID'); return false; }
            return $this->token;
        }
        // Record cooldown BEFORE sending the POST; never rapidly repeat creation.
        if (!$this->saveState($fp, array('retryAfter' => $this->now() + 900))) { $this->recordStage('STATE_SAVE_FAILED'); fclose($fp); return false; }
        $r = $this->requestApi('/accounts', 'POST', array('Content-Type: application/json'));
        if (!is_array($r) || !isset($r['status']) || $r['status'] !== 'ok' || !isset($r['data']['token']) || !is_string($r['data']['token'])) {
            $this->recordStage('GUEST_RESPONSE_INVALID'); fclose($fp); return false;
        }
        if (isset($r['data']['tier']) && $r['data']['tier'] !== 'guest') {
            $this->recordStage('GUEST_TIER_UNSUPPORTED'); fclose($fp); return false;
        }
        $this->token = $r['data']['token'];
        $valid = $this->tokenValid();
        $ok = $valid && $this->saveState($fp, array('token' => $this->token));
        if ($ok) $this->recordStage('SESSION_CREATED');
        else $this->recordStage($valid ? 'STATE_SAVE_FAILED' : 'GUEST_TOKEN_INVALID');
        fclose($fp);
        return $ok ? $this->token : false;
    }

    private function pauseSession()
    {
        $dir = $this->stateDirectory();
        if ($dir === false) return;
        $path = $dir . '/session.json';
        if (is_link($path) || !is_file($path)) return;
        $fp = @fopen($path, 'r+b');
        if ($fp === false) return;
        if (flock($fp, LOCK_EX | LOCK_NB)) {
            $j = json_decode(stream_get_contents($fp, 4096), true);
            if (is_array($j) && isset($j['token']) && $j['token'] === $this->token) {
                $j['retryAfter'] = $this->now() + 900;
                $this->saveState($fp, $j);
            }
        }
        fclose($fp);
    }

    private function saveState($fp, $data)
    {
        $raw = json_encode($data);
        return is_string($raw) && rewind($fp) && ftruncate($fp, 0) &&
            fwrite($fp, $raw) === strlen($raw) && fflush($fp);
    }

    public function Verify($ClearCookie = true)
    {
        // authentication=no; no account validation or network request needed.
        return $this->key('USER_IS_FREE', 5);
    }

    private function recordStage($stage)
    {
        if (preg_match('/\A[A-Z0-9_]{1,64}\z/D', $stage) && count($this->trace) < 48) {
            $this->trace[] = $stage;
        }
        $this->diagnostic($stage);
    }

    // Local-only checks: no account request and no network connection.
    // Protected methods allow tests to simulate an old NAS without loading cURL.
    protected function extensionsReady()
    {
        return function_exists('curl_init') && function_exists('curl_exec') &&
            function_exists('json_decode') && function_exists('json_encode') &&
            function_exists('hash') && function_exists('flock');
    }

    protected function storageReady()
    {
        $dir = $this->stateDirectory();
        if ($dir === false) return false;
        return $this->checkStorageFile($dir, 'IO');
    }

    // Diagnostic file only: same checks as v0.2.2; never writes a token.
    protected function checkStorageFile($dir, $prefix)
    {
        $this->recordStage($prefix . '_TEMP_CREATE');
        $path = @tempnam($dir, 'gfprobe_');
        if ($path === false) { $this->recordStage($prefix . '_TEMP_CREATE_FAIL'); return false; }
        if (dirname($path) !== $dir) {
            // Distinguish a canonicalized path from a fallback to another directory.
            $same = function_exists('realpath') && @realpath(dirname($path)) !== false && @realpath(dirname($path)) === @realpath($dir);
            $this->recordStage($prefix . ($same ? '_PATH_ALIAS' : '_PATH_FALLBACK'));
            @unlink($path);
            return false;
        }
        $this->recordStage($prefix . '_OPEN');
        $fp = @fopen($path, 'r+b');
        $ok = false;
        if ($fp === false) $this->recordStage($prefix . '_OPEN_FAIL');
        else {
            $this->recordStage($prefix . '_CHMOD');
            if (!@chmod($path, 0600)) $this->recordStage($prefix . '_CHMOD_FAIL');
            else {
                $this->recordStage($prefix . '_LOCK');
                if (!@flock($fp, LOCK_EX | LOCK_NB)) $this->recordStage($prefix . '_LOCK_FAIL');
                else {
                    $this->recordStage($prefix . '_WRITE');
                    if (@fwrite($fp, 'ok') !== 2) $this->recordStage($prefix . '_WRITE_FAIL');
                    elseif (!@fflush($fp)) $this->recordStage($prefix . '_FLUSH_FAIL');
                    elseif (!@rewind($fp)) $this->recordStage($prefix . '_REWIND_FAIL');
                    elseif (@fread($fp, 2) !== 'ok') $this->recordStage($prefix . '_READ_FAIL');
                    else { $ok = true; $this->recordStage($prefix . '_OK'); }
                }
            }
            fclose($fp);
        }
        @unlink($path);
        return $ok;
    }

    // Return a fixed diagnostic marker, not a guest download. No API requests.
    private function localReport($id)
    {
        $this->recordStage('LOCAL_START');
        $primary = 'LOCAL_UNKNOWN';
        try {
            $this->localProbe();
            $primary = $this->failure;
        } catch (Exception $e) {
            $primary = 'LOCAL_EXCEPTION';
        } catch (Throwable $e) {
            $primary = 'LOCAL_RUNTIME_ERROR';
        }
        $detail = 'NO_STORAGE_STAGE';
        foreach ($this->trace as $event) {
            if (preg_match('/\A(?:SD|IO)_[A-Z0-9_]+\z/D', $event)) $detail = $event;
        }
        // Independent diagnostic of a plain file in /tmp, to distinguish
        // private-directory failure from failure of the base itself.
        $tmp = 'TMP_NOT_RUN';
        if ($primary !== 'LOCAL_CHECKS_PASSED' && $primary !== 'LOCAL_EXTENSION_FAILED') {
            try {
                $this->checkStorageFile('/tmp', 'TMP');
                foreach ($this->trace as $event) {
                    if (preg_match('/\ATMP_[A-Z0-9_]+\z/D', $event)) $tmp = $event;
                }
            } catch (Exception $e) { $tmp = 'TMP_EXCEPTION'; }
            catch (Throwable $e) { $tmp = 'TMP_RUNTIME_ERROR'; }
        }
        $php = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '.' . PHP_RELEASE_VERSION;
        $name = 'GF030-PHP' . $php . '-' . $primary . '-' . $detail . '-' . $tmp . '.html';
        return $this->handoff('https://gofile.io/d/' . rawurlencode($id), $name);
    }

    private function localProbe()
    {
        if (!$this->extensionsReady()) return $this->fail('LOCAL_EXTENSION_FAILED', 'ERR_REQUIRED_PREMIUM', 115);
        if (!$this->storageReady()) return $this->fail('LOCAL_STORAGE_FAILED');
        return $this->fail('LOCAL_CHECKS_PASSED', 'ERR_FILE_NO_EXIST', 114);
    }

    // Explicit diagnostic task only. Download the already-public share HTML as a
    // harmless carrier for the fixed stage label in the saved filename. Never
    // deliver guest credentials or the actual file in this diagnostic mode.
    private function reportResult($id, $result)
    {
        $cookieKey = $this->key('DOWNLOAD_COOKIE', 'cookiepath');
        if (isset($result[$cookieKey]) && is_string($result[$cookieKey])) {
            @unlink($result[$cookieKey]); // created by this resolution only
        }
        $stage = $this->failure === '' ? 'DOWNLOAD_HANDOFF_READY' : $this->failure;
        $detail = array();
        foreach ($this->trace as $event) {
            if (preg_match('/\A(?:GUEST_HTTP_[0-9]+|CONTENT_HTTP_[0-9]+|CURL_ERRNO_[0-9]+|SESSION_COOLDOWN|SESSION_CREATED|SESSION_REUSED|STATE_DIRECTORY_FAILED|STATE_OPEN_FAILED|STATE_LOCK_FAILED|STATE_READ_FAILED|STATE_FORMAT_FAILED|STATE_SAVE_FAILED|GUEST_RESPONSE_INVALID|GUEST_TIER_UNSUPPORTED|GUEST_TOKEN_INVALID|CURL_UNAVAILABLE|INVALID_API_JSON|API_HTTP_OR_TRANSPORT_FAILED|CONTENT_STATUS_[A-Z0-9_]+|TRANSFER_[A-Z0-9_]+|EXPECTED_BYTES_[0-9]+|SD_[A-Z0-9_]+|IO_[A-Z0-9_]+)\z/D', $event)) {
                $detail[] = $event;
            }
        }
        // Keep final file name short. At most the last four supporting events.
        $detail = array_slice($detail, -4);
        $php = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '.' . PHP_RELEASE_VERSION;
        $name = 'GF030-PHP' . $php . '-' . $stage;
        if (count($detail)) $name .= '-' . implode('-', $detail);
        $name .= '.html';
        return $this->handoff('https://gofile.io/d/' . rawurlencode($id), $name);
    }

    private function handoff($url, $name, $cookie = false)
    {
        $result = array(
            $this->key('DOWNLOAD_URL', 'downloadurl') => $url,
            $this->key('DOWNLOAD_FILENAME', 'filename') => $name,
            $this->key('DOWNLOAD_ISPARALLELDOWNLOAD', 'isparalleldownload') => 0
        );
        if ($cookie !== false) $result[$this->key('DOWNLOAD_COOKIE', 'cookiepath')] = $cookie;
        if (defined('INFO_NAME') && is_array($this->hostInfo) && isset($this->hostInfo[constant('INFO_NAME')])) {
            $result[constant('INFO_NAME')] = $this->hostInfo[constant('INFO_NAME')];
        }
        return $result;
    }

    protected function diagnostic($stage)
    {
        // Only fixed labels and numeric status/errno, never URL, response or token.
        $message = 'Gofile DS Guest 0.3.0: ' . $stage;
        if (function_exists('error_log')) @error_log($message);
        if (function_exists('syslog') && defined('LOG_NOTICE')) @syslog(LOG_NOTICE, $message);
    }

    private function selectFile($j)
    {
        if (!isset($j['data']['type'])) return false;
        $d = $j['data'];
        if (isset($d['public']) && $d['public'] === false) return false;
        if ($d['type'] === 'file') return $d;
        if ($d['type'] !== 'folder' || !isset($d['children'], $d['childrenCount']) ||
            !is_array($d['children']) || count($d['children']) !== 1 ||
            !in_array($d['childrenCount'], array(1, '1'), true)) return false;
        if (isset($j['metadata']['hasNextPage']) && $j['metadata']['hasNextPage'] !== false) return false;
        if (isset($j['metadata']['totalCount']) && !in_array($j['metadata']['totalCount'], array(1, '1'), true)) return false;
        $f = reset($d['children']);
        return is_array($f) && isset($f['type']) && $f['type'] === 'file' && (!isset($f['public']) || $f['public'] !== false) ? $f : false;
    }

    private function downloadHost($url, $id)
    {
        if (!is_string($url) || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) return false;
        $p = parse_url($url);
        if (!is_array($p) || !isset($p['scheme'], $p['host'], $p['path']) ||
            strtolower($p['scheme']) !== 'https' || isset($p['user']) || isset($p['pass']) || isset($p['port']) || isset($p['fragment'])) return false;
        $h = strtolower($p['host']);
        // Only Gofile storage hosts; never send the account cookie to arbitrary origins.
        if (!preg_match('/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+gofile\.io\z/D', $h) ||
            in_array($h, array('api.gofile.io', 'www.gofile.io'), true)) return false;
        if (!preg_match('~\A/download/(?:web/)?([^/]+)/[^/]+\z~D', $p['path'], $m) || $m[1] !== $id) return false;
        return $h;
    }

    private function filename($name)
    {
        if (!is_string($name) || !preg_match('//u', $name)) return false;
        $name = preg_replace('~[\x00-\x1f\x7f/\\\\:*?"<>|]~u', '_', $name);
        $name = trim($name, " .\t\n\r\0\x0B");
        if ($name === '' || strlen($name) > 240) return false;
        if (preg_match('/\A(?:CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\.|\z)/i', $name)) $name = '_' . $name;
        return $name;
    }

    // Public Synology API documents a cookie file, not a custom header map.
    // Top-level /tmp follows its sample layout; keep the credential private.
    protected function cookieDirectory() { return '/tmp'; }

    // Use decimal strings, including on 32-bit PHP, for files > 2 GiB.
    protected function sizeString($value)
    {
        if (is_int($value)) $value = (string)$value;
        if (!is_string($value) || !preg_match('/\A[1-9][0-9]{0,19}\z/D', $value)) return false;
        return $value;
    }

    // Validate a response from an authenticated, non-redirecting Range probe.
    // Never treat an HTML landing page, redirect or unknown length as success.
    protected function transferStatus($r, $expected)
    {
        if (!is_array($r)) return 'TRANSFER_TRANSPORT_FAILED';
        $http = $r['http'];
        if ($http === 429) return 'TRANSFER_RATE_LIMIT';
        if ($http >= 300 && $http < 400) return 'TRANSFER_REDIRECT';
        if ($http === 401 || $http === 403) return 'TRANSFER_ACCESS_REJECTED';
        if ($http !== 200 && $http !== 206) return 'TRANSFER_HTTP_FAILED';
        if (!$r['headersOk'] || !isset($r['type']) || $r['type'] === '' ||
            preg_match('~(?:text/html|application/xhtml\+xml|application/json)~i', $r['type'])) return 'TRANSFER_NOT_BINARY';
        if ($r['errno'] !== 0 && !($http === 200 && $r['errno'] === 23 && $r['stopped'])) return 'TRANSFER_TRANSPORT_FAILED';
        if (!$r['seen']) return 'TRANSFER_EMPTY';
        if ($http === 206) {
            if ($r['stopped'] || $r['bytes'] !== 1 || !isset($r['range']) ||
                !preg_match('/\Abytes 0-0\/([1-9][0-9]{0,19})\z/iD', $r['range'], $m) || $m[1] !== $expected ||
                (isset($r['length']) && $r['length'] !== '1')) return 'TRANSFER_SIZE_MISMATCH';
            return 'TRANSFER_RANGE_OK';
        }
        // Some servers ignore Range. Accept only a confirmed full Content-Length
        // and abort after the first body callback (or a one-byte full file).
        if (!isset($r['length']) || $r['length'] !== $expected ||
            (!$r['stopped'] && ($expected !== '1' || $r['bytes'] !== 1))) return 'TRANSFER_SIZE_MISMATCH';
        return 'TRANSFER_LENGTH_OK';
    }

    protected function transferProbe($url, $cookie)
    {
        if (!function_exists('curl_init')) return false;
        $ch = curl_init($url);
        if ($ch === false) return false;
        $r = array('http'=>0, 'errno'=>0, 'headersOk'=>true, 'seen'=>false, 'stopped'=>false, 'bytes'=>0);
        $headerBytes = 0;
        $ua = defined('DOWNLOAD_STATION_USER_AGENT') ? constant('DOWNLOAD_STATION_USER_AGENT') : self::USER_AGENT;
        $options = array(
            CURLOPT_COOKIEFILE => $cookie,
            CURLOPT_USERAGENT => $ua,
            CURLOPT_RANGE => '0-0',
            CURLOPT_HTTPHEADER => array('Accept: */*', 'Accept-Encoding: identity'),
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HEADERFUNCTION => function ($handle, $line) use (&$r, &$headerBytes) {
                $headerBytes += strlen($line);
                if ($headerBytes > 32768) { $r['headersOk']=false; return 0; }
                if (preg_match('/\AHTTP\/[^ ]+ [0-9]{3}/i', $line)) {
                    unset($r['type'], $r['range'], $r['length']);
                } elseif (preg_match('/\A(Content-Type|Content-Range|Content-Length):\s*(.*?)\s*\r?\n\z/iD', $line, $m)) {
                    $keys = array('content-type'=>'type', 'content-range'=>'range', 'content-length'=>'length');
                    $k = $keys[strtolower($m[1])];
                    if (isset($r[$k])) { $r['headersOk']=false; return 0; }
                    $r[$k] = $m[2];
                }
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => function ($handle, $chunk) use (&$r) {
                $len = strlen($chunk);
                if ($len) $r['seen'] = true;
                if ($r['bytes'] + $len > 1) { $r['stopped'] = true; return 0; }
                $r['bytes'] += $len;
                return $len;
            }
        );
        if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTPS')) $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
        if (!curl_setopt_array($ch, $options)) { curl_close($ch); return false; }
        curl_exec($ch);
        $r['http'] = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $r['errno'] = (int)curl_errno($ch);
        curl_close($ch);
        $this->recordStage('TRANSFER_HTTP_' . $r['http']);
        if ($r['errno']) $this->recordStage('TRANSFER_ERRNO_' . $r['errno']);
        return $r;
    }

    protected function makeCookie($host)
    {
        if (!$this->tokenValid()) return false;
        $data = "# Netscape HTTP Cookie File\n" . $host . "\tFALSE\t/\tTRUE\t" . ($this->now() + 86400) . "\taccountToken\t" . $this->token . "\n";
        return $this->writeCookieJar($data, 'gf030_cookie_');
    }

    // The same file creation, mode, and lifetime as the real DSM handoff.
    private function writeCookieJar($data, $prefix = 'gf030_probe_')
    {
        $dir = $this->cookieDirectory();
        if ($dir === false) return false;
        $path = @tempnam($dir, $prefix);
        if ($path === false) return false;
        if (dirname($path) !== $dir) { @unlink($path); return false; }
        if (is_link($path) || !@chmod($path, 0600) || @file_put_contents($path, $data) !== strlen($data)) {
            @unlink($path);
            return false;
        }
        return $path;
    }

    // Installing this specifically labeled compatibility build opts into local
    // guest-token sharing for ordinary URLs. Diagnostics stay private.
    // Unknown modes never trigger API calls or credential sharing.
    private function selectedCookieMode($query)
    {
        if ($query === 'ds_diag=1') return 0600;
        if ($query === 'ds_cookie=group_guest') return 0640;
        if ($query === '' || $query === 'ds_cookie=public_guest') return 0644;
        return false;
    }

    protected function setHandoffMode($path, $mode)
    {
        if (!in_array($mode, array(0600, 0640, 0644), true) || is_link($path) || !is_file($path)) return false;
        if (!@chmod($path, $mode)) return false;
        clearstatcache(true, $path);
        $actual = @fileperms($path);
        return $actual !== false && ($actual & 0777) === $mode;
    }

    // Explicit post-download cleanup only. Removes only regular, single-link,
    // current-UID files using this version's dedicated real-cookie prefix.
    // Never run while downloads are active; cannot revoke tokens or remove
    // downloader copies. No guest API calls and no filesystem path in output.
    private function cleanupHandoff()
    {
        $dir = $this->cookieDirectory();
        $probe = $this->writeCookieJar("# Netscape HTTP Cookie File\n");
        if ($probe === false) return $this->fail('CLEANUP_IDENTITY_FAILED');
        $uid = @fileowner($probe);
        @unlink($probe);
        if ($uid === false) return $this->fail('CLEANUP_IDENTITY_FAILED');
        $paths = @glob($dir . '/gf030_cookie_*');
        if (!is_array($paths)) return $this->fail('CLEANUP_LIST_FAILED');
        $removed = 0; $skipped = 0;
        foreach ($paths as $path) {
            if (dirname($path) !== $dir || !preg_match('/\Agf030_cookie_[A-Za-z0-9]+\z/D', basename($path))) { $skipped++; continue; }
            clearstatcache(true, $path);
            $st = @lstat($path);
            if (!is_array($st) || ($st['mode'] & 0170000) !== 0100000 || $st['uid'] !== $uid || $st['nlink'] !== 1) { $skipped++; continue; }
            if (@unlink($path)) $removed++; else $skipped++;
        }
        return $this->handoff('https://gofile.io/', 'GF030-CLEANUP-REMOVED' . $removed . '-SKIPPED' . $skipped . '.html');
    }

    private function fail($stage, $code = 'ERR_NOT_SUPPORT_TYPE', $fallback = 116)
    {
        $this->failure = $stage;
        $this->recordStage($stage);
        // Never return the share URL or false on a known failure. DSM's handling
        // of DOWNLOAD_ERROR (including any fallback) still needs a real test.
        return $this->errorResult($code, $fallback);
    }

    public function GetDownloadInfo()
    {
        $this->trace = array();
        $this->failure = '';
        $this->recordStage('GET_DOWNLOAD_INFO_ENTER');
        $id = $this->contentId();
        if ($id === false) return $this->fail('INVALID_SHARE_URL');
        $parts = parse_url($this->url);
        $query = isset($parts['query']) ? $parts['query'] : '';
        // Retire external echo-service diagnostics. Reserve their synthetic IDs.
        if ($id === 'DSProbe9') {
            if ($this->url === 'https://gofile.io/d/DSProbe9?ds_cleanup=1') return $this->cleanupHandoff();
            return $this->fail('CLEANUP_INVALID_URL');
        }
        if (in_array($id, array('DSProbe6', 'DSProbe7', 'DSProbe8'), true) || strpos($query, 'ds_handoff=') !== false) {
            return $this->fail('HANDOFF_PROBE_RETIRED');
        }
        // Deliberately different documented GUI status than the v0.2.1 probe.
        if ($query === 'ds_probe=2') return $this->fail('DISPATCH_CONFIRMED', 'ERR_FILE_NO_EXIST', 114);
        if ($query === 'ds_localdiag=1') return $this->localReport($id);
        try {
            if ($query === 'ds_probe=local') return $this->localProbe();
            if ($query === 'ds_probe=dir') {
                return $this->stateDirectory() !== false ? $this->fail('DIR_PROBE_OK', 'ERR_FILE_NO_EXIST', 114) : $this->fail('DIR_PROBE_FAIL');
            }
            if ($query === 'ds_probe=tmp') {
                return $this->checkStorageFile('/tmp', 'TMP') ? $this->fail('TMP_PROBE_OK', 'ERR_FILE_NO_EXIST', 114) : $this->fail('TMP_PROBE_FAIL');
            }
            $result = $this->resolveDownload();
        } catch (Exception $e) {
            $result = $this->fail('RUNTIME_EXCEPTION');
        } catch (Throwable $e) {
            $result = $this->fail('RUNTIME_ERROR');
        }
        if ($query === 'ds_diag=1') return $this->reportResult($id, $result);
        return $result;
    }

    private function resolveDownload()
    {
        $id = $this->contentId();
        if ($id === false) return $this->fail('INVALID_SHARE_URL');
        $parts = parse_url($this->url);
        if (isset($parts['query']) && $parts['query'] === 'ds_probe=1') {
            // Local-only dispatch probe: no API call, account creation, cookie or download.
            return $this->fail('PROBE_REACHED');
        }
        $query = isset($parts['query']) ? $parts['query'] : '';
        $mode = $this->selectedCookieMode($query);
        if ($mode === false) return $this->fail('COOKIE_MODE_REQUIRED');
        // A fragment is not an explicit supported request mode.
        if (isset($parts['fragment'])) return $this->fail('INVALID_SHARE_URL');
        $this->recordStage('URL_ACCEPTED');
        $this->token = $this->guestSession();
        if (!is_string($this->token) || !$this->tokenValid()) return $this->fail('GUEST_SESSION_FAILED');
        $headers = array('Authorization: Bearer ' . $this->token,
            'X-Website-Token: ' . $this->websiteToken($this->token, $this->now()), 'X-BL: ' . self::LANGUAGE);
        $j = $this->requestApi('/contents/' . rawurlencode($id) . '?contentFilter=&page=1&pageSize=2&sortField=createTime&sortDirection=-1', 'GET', $headers);
        if (!is_array($j)) return $this->fail('NETWORK_OR_RESPONSE_FAILED');
        if (!isset($j['status']) || !is_string($j['status'])) return $this->fail('INVALID_API_STATUS');
        if ($j['status'] !== 'ok') {
            $statusLabels = array('error-notFound'=>'NOT_FOUND','error-notPremium'=>'NOT_PREMIUM','error-rateLimit'=>'RATE_LIMIT','error-passwordRequired'=>'PASSWORD_REQUIRED','error-password'=>'PASSWORD','error-notPublic'=>'NOT_PUBLIC','error-owner'=>'OWNER','error-notOwner'=>'NOT_OWNER','error-notAuthenticated'=>'NOT_AUTHENTICATED','error-token'=>'TOKEN');
            $this->recordStage('CONTENT_STATUS_' . (isset($statusLabels[$j['status']]) ? $statusLabels[$j['status']] : 'OTHER'));
            if ($j['status'] === 'error-notFound') return $this->fail('NOT_FOUND', 'ERR_FILE_NO_EXIST', 114);
            // Preserve the server-reported distinction; this does not prove Premium is needed.
            if ($j['status'] === 'error-notPremium') return $this->fail('GUEST_WEB_ACCESS_REJECTED', 'ERR_REQUIRED_PREMIUM', 115);
            if ($j['status'] === 'error-rateLimit') { $this->pauseSession(); return $this->fail('RATE_LIMIT_STOP'); }
            if (in_array($j['status'], array('error-passwordRequired', 'error-password', 'error-notPublic', 'error-owner', 'error-notOwner'), true)) return $this->fail('SHARE_ACCESS_RESTRICTED');
            return $this->fail('CONTENT_ACCESS_REJECTED');
        }
        $this->recordStage('CONTENT_RESPONSE_OK');
        $file = $this->selectFile($j);
        if ($file === false || !isset($file['id'], $file['name'], $file['link']) || !$this->isContentId($file['id'])) return $this->fail('UNSUPPORTED_CONTENT_STRUCTURE');
        $host = $this->downloadHost($file['link'], $file['id']);
        $name = $this->filename($file['name']);
        if ($host === false || $name === false) return $this->fail('INVALID_DOWNLOAD_METADATA');
        $expected = isset($file['size']) ? $this->sizeString($file['size']) : false;
        if ($expected === false) return $this->fail('TRANSFER_SIZE_UNKNOWN');
        $this->recordStage('EXPECTED_BYTES_' . $expected);
        $cookie = $this->makeCookie($host);
        if ($cookie === false) return $this->fail('COOKIE_CREATION_FAILED');
        $probe = $this->transferProbe($file['link'], $cookie);
        $status = $this->transferStatus($probe, $expected);
        if ($status !== 'TRANSFER_RANGE_OK' && $status !== 'TRANSFER_LENGTH_OK') {
            @unlink($cookie);
            if ($status === 'TRANSFER_RATE_LIMIT') $this->pauseSession();
            return $this->fail($status);
        }
        $this->recordStage($status);
        // Keep the jar 0600 during all network checks. Only broaden the
        // handoff jar after a successful probe, never the cached session.
        if (!$this->setHandoffMode($cookie, $mode)) {
            @unlink($cookie);
            return $this->fail('COOKIE_HANDOFF_MODE_FAILED');
        }
        $this->recordStage('DOWNLOAD_HANDOFF_READY');
        return $this->handoff($file['link'], $name, $cookie);
    }
}
