# 初始匯入驗證（2026-12-05）

執行於本地 Linux 容器，PHP 8.4.24 CLI。沒有連線 Gofile、沒有執行 DSM PHP 5.6.11 或 NAS 下載。

| 檢查 | 結果 |
| --- | --- |
| 原始 source ZIP CRC | PASS |
| 原始 .host / source ZIP / 匯入 INFO、host.php | 逐位元組一致 |
| PHP lint | PASS |
| 合成 fixture/mock 回歸 | 118 PASS |
| 隔離本機暫存檔案測試 | 8 PASS |
| nobody 非 root 暫存環境重現測試 | 9 PASS |
| 兩次 Python 封裝 | SHA-256 一致（同一環境） |
| 重新封裝與原始 .host archive members | INFO、host.php 逐位元組一致 |

總計 135 項 PHP／檔案系統檢查通過，另有 lint 與封裝檢查。

重新封裝 `dist/gofile.host` SHA-256：
`4a528ea77812a0329f59712d98674c607022875370f723d93c9c1f16553dc74b`

此壓縮檔雜湊不等同原版，來源模組兩個檔案相同。不同 Python/zlib 版本可能有不同壓縮結果。
