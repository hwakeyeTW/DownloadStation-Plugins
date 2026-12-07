# 1fichier M0 R1 — NAS GUI 測試指引

適用：DSM 6.2.4-25556 Update 8、Download Station 3.8.16-3566（PHP 5.6.11）。本次兩份 `.host` 為暫用診斷版 0.0.1，不是正式產品；不需 SSH、Docker、Premium 或帳號。兩階段依序測試。**任何 A1/A2 診斷標記均不是 1fichier 下載成功。**

## 0. 安裝與固定檔案基準

1. 下載兩份 `.host`，可先以 `SHA256SUMS.txt` 核對安裝檔。
2. Download Station → 設定 → 檔案空間服務 → 新增／匯入 `1fichier-wait-diag.host` 並啟用。若已有同站模組，只暫時停用衝突的模組，不刪除原設定。A1 使用測試網域，A2 使用 1fichier.com。
3. 先在 Download Station 新增下面固定公開檔案網址，確認 NAS 本身能下載 GitHub raw 內容。若失敗，後續 marker 也可能無法顯示；請回報此情況，不要將 marker 下載失敗視為 1fichier 失效。

固定基準：

```
https://raw.githubusercontent.com/hwakeyeTW/DownloadStation-Plugins/f6beec39ac2f2ecf4ad8d821268a1d8f340e0006/LICENSE
```

預期 `LICENSE` 1066 bytes，SHA-256：`1253d3ec3d678b08e7e0e81f333b425a292ea13d460cb1297491f02751285edb`。下載後可透過 File Station 看檔案大小，再下載到電腦驗證雜湊（Windows PowerShell `Get-FileHash .\LICENSE -Algorithm SHA256`），或確認其內容為專案 MIT License。所有 marker 都使用這份固定檔案；不會將分享網址、Token 或 Cookie 傳送到 GitHub。

## 1. A1 — 等待及重新查詢

先只新增一個任務；不要手動按重新下載，也不要重新貼相同 run ID。每一個新的測試任務必須使用新的 8–32 字元小寫英數 ID。記錄新增任務的時間、是否進入等待倒數、倒數結束時是否自動下載，及最終實際檔名。

| 順序 | URL | 用途 |
|---|---|---|
| 1 | `https://wait-diag.invalid/ds-1fichier/plain/15/run00001` | 原生 15 秒、首次不回傳 URL 或檔名 |
| 1a | `https://example.com/ds-1fichier/plain/15/run00002` | 僅在 `.invalid` 未派送時測試替代網域 |
| 1b | `https://example.com/ds-1fichier/name/15/run00003` | 無 URL 但有 placeholder 檔名；僅在 1/1a 不接受欄位時測 |
| 1c | `https://example.com/ds-1fichier/url/15/run00004` | 再加入不可能成功的 `.invalid` URL；僅在 1b 不接受時測 |
| 2 | `https://wait-diag.invalid/ds-1fichier/plain/60/run00005` | 15 秒通過後測 60 秒 |
| 3 | `https://wait-diag.invalid/ds-1fichier/plain/1800/run00006` | 需要確認長等待時才測 30 分鐘 |

若 1a/1b/1c 才成功，後續案例以成功的網域／variant 代替原例，使用新的 run ID。不要同時測全部 URL。`example.com` 是保留測試網域；若 DSM 把其頁面當成下載完成，也不是 PASS。

成功候選檔名範例：`A1-WAIT_OK-run00001-plain-REQ15-ELAPSED15-CALLS2.txt`。`ELAPSED` 需至少等於 `REQ`，`CALLS` 至少 2。必須觀察同一任務自動重查且檔案是上述固定 LICENSE 才可判定 A1 正例通過。若 GUI 保留舊名稱而無法看到最終 `WAIT_OK`，不要僅憑時間或下載完成判 PASS；回報實際名稱。`STATE_*`、`RUN_ALREADY_DONE`、`EARLY_REENTRY_LIMIT` 或其他非 WAIT_OK 名稱都是診斷錯誤／未證成，不是通過。狀態遺失會重新等待，不會假造成功。若一直等待或重複出錯，停止任務。

### 取消與多任務（基本 15 秒通過後）

- 新增 `https://wait-diag.invalid/ds-1fichier/plain/60/cancel0001`，看到倒數後按停止／取消；觀察超過 60 秒後是否出現任何下載或狀態變化。只觀察到沒有檔案，不足以獨立證明 PHP 從未重查，請記錄 GUI 事實即可。
- 新增兩個不同 ID 的 15 秒任務（例如 `parallel01`、`parallel02`），觀察是否同時倒數、是否順序或並行下載。請勿用同一 ID。旗標 0 不等於已證明全站串行。
- A1 本身不會存取 1fichier，也不消耗其下載額度。初期未測 mode 2（`DOWNLOAD_ISQUERYAGAIN=2`）；先釐清 mode 1。

## 2. A2 — 1fichier 正常匿名流程

匯入 `1fichier-site-diag.host` 並啟用；若有內建或舊 1fichier 模組暫時停用，確保使用本診斷版。請使用你有權下載、最好是自己上傳的小檔（已知內容或大小）。原始網址可直接貼入，不必移除 `&af=...`；請勿刻意測試大型未知檔或反覆新增相同任務。

本版可能產生兩類結果：

| 結果 | 判讀 |
|---|---|
| 原始檔名，實際內容及大小正確 | 原生交接正例；仍須檢查內容，不能只看任務完成 |
| `A2-DIAG-...txt` | 固定 LICENSE 診斷標記，**不是站點原始檔案** |
| `A2-DIAG-...WAIT_REQUIRED_S1800.txt` | 站點指示等待 1800 秒；目前刻意停止，不自動重試。等待完成後才可新增一個合法測試任務 |
| `RATE_LIMIT` / `RATE_LIMIT_OR_WAIT` | 配額或流量限制，停止，遵守服務指示 |
| `CAPTCHA_REQUIRED` / `ACCESS_RESTRICTED` | 需要互動、權限、登入或付費等，停止，不規避 |
| `UNKNOWN_FORM` / `UNKNOWN_METADATA` / `NO_DIRECT_URL` | 網頁結構尚未辨識；不代表分享失效 |
| `UNKNOWN_DOWNLOAD_HOST_OR_LINK` / `UNKNOWN_REDIRECT` | 下載網址不符合現有可信格式，保守停止 |
| `CURL_UNAVAILABLE` / `DNS_OR_ADDRESS_REJECTED` / `CURL_ERRNO_...` | NAS 執行環境或網路問題；回報原樣即可 |
| 原始檔名但下載失敗／內容不符 | 可能是 native Cookie、UA、Referer、時效、轉址或傳輸限制，請勿密集重試 |

A2 已把舊版 3.2.10 的正常免費表單行為與 JDownloader 的兩階段表單做為參考，但目前尚未取得現行 1fichier 的實際 HTML。未知情況將停止而不是假造成功。可能取得 session cookie，但本次只有 in-memory cookie 用於正常表單，原生交接刻意不傳 Cookie；若需要將在後續診斷補證。沒有一次性網址 HEAD/Range 預檢。真實站點等待先以 marker 回報，與 A1 的原生等待測試分開。若 NAS 顯示錯誤或一直自動重試，請停止任務。

## 3. 回報範本

```
A1 固定 LICENSE 基準：成功/失敗，實際大小：
A1 15 秒：使用網域/variant、GUI 倒數、同任務是否自動重查：
A1 最終檔名、實際大小/內容：
A1 60/1800 秒（如有）：
A1 取消、多任務觀察（如有）：
A2 實際檔名/診斷檔名：
A2 GUI 狀態/錯誤：
A2 原始檔案預期及實際大小/內容（如有）：
```

請勿貼完整真實分享網址、下載 Token、Cookie、未遮蔽的下載網址或原始私有 HTML。GUI 截圖可先遮蔽網址及敏感資訊。測試結束後停用／移除暫用診斷模組，恢復原先停用的外掛；A1 短期合成狀態留在 `/tmp`，有上限且後續執行時會清理過期記錄，不需要手動 SSH 清理。
