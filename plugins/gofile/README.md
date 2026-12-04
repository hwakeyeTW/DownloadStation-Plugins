# Gofile v0.3.0

初始匯入沿用既有 `INFO` / `host.php` 的逐位元組原始碼，沒有改變下載行為。原版說明見 [README.v0.3.0.md](README.v0.3.0.md)，原始測試紀錄見 [TEST-RESULTS.txt](TEST-RESULTS.txt)。原版相容性命名與舊模式仍保留，日後清理需獨立 PR。依 [ADR-002](../../docs/decisions/002-gofile-guest-cookie.md) 採 0644 為 Guest 交接標準。

## 實機驗證狀態

2026-12-05：Owner 回報 v0.3.0 可直接使用。測試環境基準為 DSM 6.2.4-25556 Update 8、Download Station 3.8.16-3566、PHP 5.6.11。此為使用者回報的基本功能確認，非獨立實機重測；尚未提供完整檔案雜湊或續傳／長時間傳輸的獨立驗證資料。其他 DSM 版本仍待驗證。詳見 [DSM 6 相容性摘要](../../docs/compatibility/dsm6.md)。

## 安裝

先完成舊版下載及待續傳任務；若從 0.2.8 更新，可依原版說明清理舊 Cookie，再移除舊外掛。匯入 `gofile.host`（或既有 0.3.0 安裝檔），啟用後貼上普通公開單檔 Gofile 分享網址。無需 Premium、登入帳號或額外參數。

支援單一檔案／只含單一檔案的公開資料夾。多檔案、巢狀資料夾、密碼保護尚未支援；續傳及長時間傳輸尚未個別確認。下載引擎實際傳輸須以檔案大小及內容完整性驗證。Guest 網頁協定非官方長期相容 API。

## 測試

從 repository root：

```sh
php -l plugins/gofile/host.php
php plugins/gofile/test.php
python3 tools/build.py gofile
```

測試程式依賴 PHP CLI；`test.php` 使用 PHP 7+ 的 `random_bytes()`，不代表產品模組要求該函式。以下額外測試限隔離 Linux 測試環境，不要在正式 NAS 執行：

```sh
base=$(mktemp -d /tmp/gf030-native-XXXXXX)
GF_TEST_BASE="$base" php plugins/gofile/test-native-storage.php
rmdir "$base"
```

`test-dsm6-reproduction.php` 需非 root、POSIX extension、`GF_REPRO=1`，以及 PHP `sys_temp_dir` 指向確定不存在／不可用的目錄。在拋棄式環境執行，腳本會拒絕已有該 UID 的 Guest state 目錄：

```sh
GF_REPRO=1 php -d sys_temp_dir=/nonexistent/gf030-test plugins/gofile/test-dsm6-reproduction.php
```

現有測試仍是 mock/API 回應與實際本機檔案系統測試。既有真實分享識別碼已替換為合成 fixture；測試不連接 Gofile。實機狀態見 [DSM 6 相容性摘要](../../docs/compatibility/dsm6.md)。
