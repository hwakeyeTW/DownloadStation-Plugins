# 初始匯入來源

來源為本對話已交付的 `gofile-guest-v0.3.0-source.zip` 及 `gofile-guest-v0.3.0-compat0644.host`。兩個發行物的 `INFO` 與 `host.php` 內容經比對相同，首次匯入不改這兩個檔案。

| 檔案 | SHA-256 |
| --- | --- |
| INFO | f17dd937530847ba8e710bdeb66b3961b710fb00cb3b8ea587096f1fea67ccee |
| host.php | 00ceb9d972f9cca1c1e38b872fb96591fe819655c7fa0df5ca2723ec7e0cfb9b |
| 原始 0.3.0 .host | 2d851a484741bcf114758fe82654b183c894d5be828775c67ebfab4c1b336537 |

重新封裝會變更 archive metadata／壓縮位元組，不應宣稱新 archive 與原版 SHA-256 相同；應比較其中核心檔案。三份舊測試中真實分享 ID 已替換為合成 ID；原有 README 與歷史本地測試紀錄保留，新增 README、治理文件與封裝工具。歷史版本與實機附件不納入初始 Git tree。

Gofile 的 Guest 流程參考社群觀察（先前研究包含 https://github.com/martadams89/gofile-dl ），不是 Gofile 官方長期相容 API。初始匯入時尚未進行第三方授權／協定條款完整審查，當時未指定公開授權。

## 授權決策（2026-12-05）

Owner 選擇以 MIT 授權公開本專案可授權的原始碼及文件，見 [LICENSE](../LICENSE) 及 [ADR-003](decisions/003-mit-license.md)。本次檢查確認目前 PHP 模組未引入外部 PHP 套件、測試僅載入本專案 host.php、封裝工具使用 Python 標準函式庫。社群研究參考 gofile-dl 的 LICENSE 已核對為 MIT，原始聲明保留於 [THIRD_PARTY_NOTICES.md](../THIRD_PARTY_NOTICES.md)。本次為相依項及已知來源的範圍檢查，不等同完整逐行來源比對或第三方服務條款法律審查。
