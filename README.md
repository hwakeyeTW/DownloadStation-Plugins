# DownloadStation-Plugins

Synology Download Station 第三方檔案空間服務外掛集合。以個別 `.host` 模組提供公開分享檔案下載，優先使用 Download Station 原生下載引擎，不要求安裝 Docker、SSH 或額外套件。

> Gofile v0.3.0 已由 Owner 回報可直接使用（2026-12-05）。各站點獨立版本與發布；實機確認範圍與待驗證項目見相容性紀錄，發布狀態以 GitHub Releases 為準。

## 外掛清單

| 外掛 | 版本 | 目前支援 | 驗證狀態 |
| --- | --- | --- | --- |
| [Gofile](plugins/gofile/README.md) | 0.3.0 | Guest 公開單檔分享、原始網址、下載預檢 | Owner 回報 v0.3.0 可直接使用；完整性、續傳與長時間傳輸未個別確證 |
| [MEGA](docs/research/mega.md) | 未實作 | 可行性研究 | 不提供可安裝外掛 |

## 相容性與安裝

首要基準：DSM 6.2.4-25556 Update 8、Download Station 3.8.16-3566、內建 PHP 5.6.11。DSM 7.x 待驗證。參考 [實機證據摘要](docs/compatibility/dsm6.md)。

安裝：取得對應版本的 `.host`，在 Download Station → 設定 → 檔案空間服務中匯入並啟用。Gofile 不需要輸入帳密，貼上公開單檔分享網址。更新前應先完成舊版下載（包含待續傳任務），參考外掛說明。

## 開發與封裝

需求：本機 PHP CLI（測試）及 Python 3.8+（封裝，標準函式庫）。不需 Composer；實際安裝模組僅 INFO 與 host.php。

```sh
php -l plugins/gofile/host.php
php plugins/gofile/test.php
python3 tools/build.py gofile
```

Windows 可用 `py tools/build.py gofile`。輸出 `dist/gofile.host`，以及終端機 SHA-256。測試使用模擬 API，不連接真實 Gofile；開發機 PHP 版本通過不等於 DSM PHP 5.6.11 通過。額外檔案系統測試見 [Gofile README](plugins/gofile/README.md)。

## 架構與治理

- `plugins/<provider>/`：各站點的 INFO、host.php、README、測試與歷史驗證紀錄。
- `tools/`：共用封裝工具。先維持獨立模組，只有出現真實共用需求再抽取函式。
- `docs/decisions/`：跨站架構決策；`docs/compatibility/`：實機相容性；`docs/research/`：可行性研究。
- `AGENTS.md`：簡化 AI／工程協作規則。
- 每站點獨立 SemVer；建議 tag `gofile-v0.3.0`、未來 `mega-v0.1.0`。Release 附對應 `.host`、SHA-256 與相容性／限制；不將生成檔與真實測試資料提交 main。

## Roadmap

1. Gofile：v0.3.0 基本實機使用已確認；補足下載完整性、長時間傳輸及續傳驗證，再簡化診斷路徑。
2. Gofile：單一分享多檔案及巢狀資料夾的任務建立可行性；密碼保護分享。
3. MEGA：調查 DSM 原生支援、公開分享連結傳輸與解密，以及 `.host` 能力邊界；先研究再實作。
4. 其他站點：按需求與穩定性選擇，遵循服務的存取及流量限制。

## 授權與發布

本專案可授權之原始碼及文件採用 [MIT License](LICENSE)，著作權聲明為 Copyright (c) 2026 hwakeyeTW。第三方來源及其授權聲明見 [THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md) 與 [來源紀錄](docs/provenance.md)。第三方程式、商標、網站服務及分享內容不因本專案的 MIT 授權而取得額外權利；仍須遵守其各自授權與服務條款。

目前外掛無外部 PHP 套件依賴，封裝工具僅使用 Python 標準函式庫。新增站點或第三方程式碼時應確認授權相容性及必要聲明，發行 `.host` 時應隨發行物提供適用的 LICENSE 與第三方授權聲明。不得提交真實 Cookie、Token、下載分享網址、私有檔案或未授權內容。

官方參考：[Synology File Hosting Module Developer Guide](https://global.download.synology.com/download/Document/Software/DeveloperGuide/Package/DownloadStation/All/enu/Developer_Guide_to_File_Hosting_Module.pdf)、[MEGA SDK](https://github.com/meganz/sdk)。
