# DS Local Transfer Diagnostic T1 v0.0.1

獨立暫用 `.host`：只研究 DSM 6 原生傳輸狀態的可見性及跨呼叫同步，不是正式下載外掛或排隊控制器。對應 Issue #4 [Q3-T1 規格](https://github.com/hwakeyeTW/DownloadStation-Plugins/issues/4#issuecomment-7499228236)。不修改 1fichier R2 的狀態、程式或下載任務。不需要 NAS SSH、DSM 帳密、額外套件或常駐服務。

## GUI 操作（先完成所有正式下載）

1. 匯入 `ds-transfer-diag.host`，確認 `DS Local Transfer Diagnostic T1` v0.0.1。僅攔截 `ds-transfer-diag.invalid` 的精確合成網址；若 DSM 拒絕該保留網域，回報 GUI 狀態，不自行替換網域。
2. 新增 `https://ds-transfer-diag.invalid/q3-t1/cap/run00001/leader`，觀察原生等待 30 秒後自動重查，取得 `T1-CAP-...txt`。不手動重新啟動。
3. 新增 `https://ds-transfer-diag.invalid/q3-t1/cap/run00001/peer`，取得 `T1-CAP-PEER-...txt`。兩份的 `G` 世代碼應相同；先 leader 再 peer 時，leader 的 `SHARE0` 屬正常，peer 應有 `SHARE1-REENTRY1`。這只證明不同合成任務讀取同一狀態，不是原生傳輸完成證據。
4. 若 CAP 成功，且所有正式任務已停止，暫時允許至少兩個 HTTP 任務槽；若 GUI 支援速度上限，先記下原設定，暫定 16 KiB/s（約 171 秒下載窗口，GUI 單位以實際設定為準）。不要在正式 1fichier 任務中改設定或刻意誘發限制。
5. 新增 `https://ds-transfer-diag.invalid/q3-t1/observe/run00001/sample001`，取得空閒基準標記。此處「空閒」由 Owner 的 GUI 觀察提供，外掛不自行宣稱 idle。
6. 基準取樣後至少 30 秒，新增 `https://ds-transfer-diag.invalid/q3-t1/start/run00001`。正常交接的檔名為 `T1-PAYLOAD-run00001.tar.xz`。不要開啟或執行其中內容。
7. 在 GUI 顯示目標傳輸且進度增加時，新增 `https://ds-transfer-diag.invalid/q3-t1/observe/run00001/sample002`。記下目標任務當時的狀態、時間、大小和進度。觀察任務自身的 marker 交接發生在取樣之後；若它直到目標完成才執行，不能算傳輸中觀測。
8. 如仍有觀測窗口，可在上一筆取樣至少 30 秒後使用 `sample003` 再觀察。目標完成後，以另一個未使用的 sample ID（例如 `sample004`）取得結束後標記，核對實際檔案大小及 SHA-256。每個 run 共最多六個取樣（含基準），每次用新 sample ID；無自動快速輪詢。
9. 提供 CAP/PEER、BASE、傳輸中與結束後的診斷檔（僅檔名及固定 LICENSE 內容），以及 GUI 的簡短觀察紀錄。恢復原 GUI 速度/任務槽設定並停用或移除診斷模組。第二個 run 可使用 `run00002`；不要重用舊 run ID。若無法同時執行觀察任務，回報限制，不強制重試。

## 固定測試資源

- Marker: `https://raw.githubusercontent.com/hwakeyeTW/DownloadStation-Plugins/f6beec39ac2f2ecf4ad8d821268a1d8f340e0006/LICENSE`，1066 bytes，SHA-256 `1253d3ec3d678b08e7e0e81f333b425a292ea13d460cb1297491f02751285edb`。已核對既有來源檔及 Git blob `b62ace9ce18950d13f2514a149d04080d91f8e3b`。
- Payload: curl 8.18.0 的不可變公開 Release 資產，`https://github.com/curl/curl/releases/download/curl-8_18_0/curl-8.18.0.tar.xz`，2,801,444 bytes，SHA-256 `40df79166e74aa20149365e11ee4c798a46ad57c34e4f68fd13100e2c9a91946`。預期值來自 [上游官方 GitHub Release API](https://api.github.com/repos/curl/curl/releases/tags/curl-8_18_0) 的 immutable=true、同名資產 size/digest/browser_download_url。開發環境 DNS 無法連線，未獨立下載資產原始位元組；以 NAS 實際下載的大小及 SHA-256 驗證。第三方原始碼不內嵌、不重新散布於本工程套件；curl 授權依 [上游 COPYING](https://github.com/curl/curl/blob/curl-8_18_0/COPYING)。測試只傳輸及比對，不安裝、不執行。
- PHP 不發出外部 HTTP、DNS 探測、API 請求或檔案下載。只有透過固定 `DOWNLOAD_URL` 讓原生引擎傳輸 marker 或 payload。原生引擎 HTTPS、重新導向、是否支援 GitHub Release、實際並行能力仍待實機確認。此診斷專用 `DOWNLOAD_ISPARALLELDOWNLOAD=1` 不影響 R2。

## 診斷代碼

| 欄位 | 說明 |
|---|---|
| `TMP1-LOCK1-REENTRY1` | 自有狀態寫入/讀回及鎖成功，經過要求時間重新呼叫；若有手動操作則不採認原生重查 |
| `SHARE1-G...` | 另一個合成任務讀取同一世代；G 是合成狀態識別片段，不是 DSM task ID |
| `P5611/P56/POTHER` | PHP 版本類別；`ROOT/NONROOT/UIDX` 是執行身分類別 |
| `OB0/OB1/OBX` | open_basedir 未設定/存在/不可得，不輸出設定值 |
| `HI0/HI1`, `HN0/HN1` | HostInfo array 與既有 INFO_NAME 欄位的存在性 |
| `TASK0/TASKP` | 少數候選 task ID 欄位未見/存在；不讀其值、不證明欄位語義或自身身分 |
| `Fxyz` | opendir/readdir/closedir、fread、readlink 的可用性 |
| `SELF`, `PROC`, `FD`, `N4`, `N6` | 自身 stat、可見 PID 枚舉、候選 fd、TCPv4、TCPv6 的可見性；OK=此次可見範圍完成，DENY=不可讀/不存在/拒絕，NA=函式不可用，PART=部分/變動/截斷，NONE=沒有穩定候選 |
| `P#-K...-PS#-PZ#` | 候選程序數、名稱類別 W=wget、C=curl、S=synodownload/synodl/synodlman、D=downloadstation/DownloadStation、Z=無；PS/PZ 為停止/殭屍或退出狀態的候選數 |
| `S#-L#-E#` | 重新檢查後的候選 socket inode 數、與可讀 TCP 表有對應的數、其中 remote port 443 且 ESTABLISHED 的數；若任一 TCP 表不完整則 L/E=0 代表未採認而非沒有連線 |
| `NEW#-GONE#` / `DELTA_UNKNOWN` | 候選程序身分對 pre-handoff 基準的差異；PID+starttime 僅在本地以每 run 雜湊比較，不輸出 PID/地址；掃描不完整則不比對 |
| `OBS-BASE/AFTER-UNKNOWN` | 基準/交接後樣本；皆未證成真實任務狀態 |
| `EP_UNBOUND-TERM0` | 尚無核准且可靠的受控 endpoint/任務綁定及正向終止來源；不允許將觀察當作解鎖證據 |

`PROCOK` 只表示可見 PID 範圍，不能保證全部 NAS 程序皆可見。候選名稱是假設，可能不是 DSM 實際下載引擎；Socket 對應只是程序層級，不代表特定檔案。GitHub 的共享 CDN、原生轉址及並行工作造成不可辨識性。本版不進行 DNS/endpoint 猜測，故不會回傳 `ACTIVE_MATCH` 或 `TERMINAL_CONFIRMED`。若之後取得明確且經授權的任務狀態來源，再另行設計綁定。本版的 `UNKNOWN` 不能作為後續任務放行條件。

## 狀態及測試

僅使用 `/tmp/ds-transfer-diag`（0700）、自有 lock/state（0600）與受限 `/proc` 讀取。非阻塞鎖、原子寫入、最多 8 個 run、4 小時 lazy expiry、每 run 6 樣本/30 秒；不同模式與合成 URL 驗證。每 snapshot 軟性 3 秒預算、512 可見 PID、最多 8 候選、每候選 64 fd（同一描述符可重驗）、TCP 表各 128 KiB（另 1 byte 判截斷）。只在候選程序讀取 fd link，立即捨棄非 socket，禁止 cmdline/environ/mem、私有 DB 或其他資料目錄。已明確限制，不保證 Linux 內核 I/O 可被中斷。任何重用、失效、資料不完整均為診斷停止或 UNKNOWN；不會修改正式下載狀態或解除保留權。

```sh
php -l plugins/ds-transfer-diag/host.php
php -l plugins/ds-transfer-diag/test.php
php plugins/ds-transfer-diag/test.php
python3 tools/build.py ds-transfer-diag
```

本地 PHP 8.4.24：模擬時間與 `/proc`，自有臨時目錄使用實際檔案測試；不代表 NAS PHP 5.6.11 或 DSM 實際權限、傳輸狀態通過。詳見 [研究與驗收](../../docs/research/ds-transfer-diag.md)。
