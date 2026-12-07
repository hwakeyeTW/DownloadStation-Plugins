# Q3-T1 DSM 6 本地傳輸狀態偵測（工程交付）

正式規格：[Issue #4 #7499228236](https://github.com/hwakeyeTW/DownloadStation-Plugins/issues/4#issuecomment-7499228236)，前置 [Q3 API](https://github.com/hwakeyeTW/DownloadStation-Plugins/issues/4#issuecomment-7499060606)、[本地替代](https://github.com/hwakeyeTW/DownloadStation-Plugins/issues/4#issuecomment-7499123104)。Owner 指示實作 T1-A/B/C。目標 DSM 6.2.4-25556 Update 8 / DS 3.8.16-3566 / PHP 5.6.11；不進入 T2 產品排隊設計。M1 R2 多任務 NAS FAIL/HOLD 保留。

## 基準及工程選擇

Repository ID 1483747628，main `f6beec39ac2f2ecf4ad8d821268a1d8f340e0006` / tree `55e9162af4cb965ed21be49874de1a7fc3b56b42`；PR #5 R8 `bf98bbfa61baec22e9ae8f256fbc9c67037b1ca7`、PR #6 R2 `fcde027a48ee993bf674445ad12f01a5c1810dfb` 均不變。A1 native wait 已證實基本模式，不是原生傳輸完成訊號。模組獨立於所有正式檔案空間。既有 deterministic build.py、LICENSE blob 皆核對，無新增依賴。

採 CAP leader/peer 兩個合成 URL 證明跨呼叫世代共享，30s 原生重查；一次 START 交付固定原生 payload，OBSERVE 獨立任務讀取本地快照，人工選取 fresh sample ID，最多 6 次（含基準）及 30s 間隔。選擇 curl 8.18.0 官方不可變資產 `curl-8.18.0.tar.xz`，size 2801444 / digest sha256:40df79166e74aa20149365e11ee4c798a46ad57c34e4f68fd13100e2c9a91946，由上游 GitHub API 驗證資產 metadata；不是開發環境直接下載位元組的證明。原生標記沿用 pinned LICENSE。這兩個固定 URL 是唯一外部原生下載目標，不做 PHP 網路探測。診斷 flag=1，以嘗試在受控傳輸中安排觀察任務；Owner 需暫時允許兩個 HTTP 槽且已排除正式任務，結束恢復設定。實際排程未知。保留 `.invalid`，沒有自行增加 fallback host。

## 觀察能力與未證明事項

- CAP：狀態檔、互斥、等待、已知 INFO_NAME 與少數候選 task-id key 的存在性；不讀取/記錄未知 HostInfo 或帳密。只有可見性，沒有 task ID 值的語義或身分驗證。
- 每次本地 snapshot 依規格限制 I/O，讀取 /proc/self/stat、可見 PID 的 comm、精確候選 stat 及候選 fd socket link、tcp/tcp6。PID/starttime/comm 重驗，原始資訊只在該次呼叫內使用，state 保存每 run 雜湊及計數。fd link 僅保留 socket inode，丟棄無關 TCP rows，不輸出 raw PID、task ID、endpoint、路徑或憑證。每 run 獨立 generation。掃描候選名稱、描述符、TCP 連線是候選證據，不是下載引擎或指定任務證明。
- **未找到正式、已授權、可 task-bound 的本地完成 artifact。** 因 GitHub Release 可能經過共享 CDN，且本地沒有獨立經驗證的目標 endpoint/任務綁定，本版僅輸出 candidate fd/TCP 關聯及差異，明確 `EP_UNBOUND-TERM0`；不宣稱 ACTIVE_MATCH、IDLE、TERMINAL_CONFIRMED。這是刻意保守的研究限制，非產品故障，不應因無 socket 或程序消失而自動釋放保留權。若有程序狀態/本地可見性但沒有正向終止證據，最多 LIMITED。
- 原生 engine 可能不使用 allowlist comm；`PROCOK` 不代表全系統視野。`DENY` 可為不存在或權限阻擋，`PART` 包含讀取/變動/截斷，時間 3s 為 best-effort 非強制 I/O deadline。TCP 結合只在可穩定對應候選 inode 的資料上；任一 TCP 表不完整時不採認 L/E。沒有端點猜測、無私人資料庫、無 shell/外部進程/訊號/系統修改。無傳輸完成回呼、無 API 登入。

## 工程檢查與驗收

本地 PHP 8.4.24：99/99 assertions，模擬 /proc、時間、PID 重用、FD 變更、錯誤、截斷、停滯/消失、重入與重複任務；另外使用自有臨時檔實測有界讀取、枚舉、檔案鎖、原子狀態寫入及權限防護。無 live NAS、無真實網路請求。產品 PHP5.6 語法；實際 target runtime 尚待驗證。封裝重複建置及精確 members INFO/host.php 比對見交付日誌與 checksum。

按 [GUI guide](../../plugins/ds-transfer-diag/README.md) 操作。第一輪僅 CAP+peer，確認實機 dispatch / 30 秒 reentry / 共有 G。第二輪（同一 fresh run，CAP 完成後）基準、START、傳輸中 OBS、完成後 OBS；核對 payload 大小及 SHA-256。記錄 GUI 觀察時間、狀態、進度與 marker filenames。若太快完成、observer 被原生 scheduler 延後、TLS/redirect 或 reserved host 不可用，明確標為未驗證；不重複強制觸發。第二 run 或受控 pause/cancel 可選，遵循原規格且不改正式任務。

裁決：目前 ENGINEERING_COMPLETE / NAS_CAPABILITY_PENDING。只有可靠、經授權、任務唯一關聯、fresh 終止來源並涵蓋交接 race 才能 GO；若只觀察到程序、FD、TCP 等，LIMITED；沒有可關聯來源則 HOLD 自動解除保留權。必要時接續 Q3-A，另行 Owner 決策；本模組不實作生產 admission gate。不改 PR #5、PR #6、main、其他 provider、Release 或 Actions。

參考：Synology [File Hosting Module Developer Guide](https://global.download.synology.com/download/Document/Software/DeveloperGuide/Package/DownloadStation/All/enu/Developer_Guide_to_File_Hosting_Module.pdf) pp.14–15,17；[procfs](https://man7.org/linux/man-pages/man5/procfs.5.html)、[proc_pid_fd](https://man7.org/linux/man-pages/man5/proc_pid_fd.5.html)、[proc_pid_stat](https://man7.org/linux/man-pages/man5/proc_pid_stat.5.html)；[curl release metadata](https://api.github.com/repos/curl/curl/releases/tags/curl-8_18_0)。Linux 通用介面不是 DSM 6 權限證明。curl 檔案只由原生引擎從上游傳輸，套件不散布該第三方資產或程式碼；現有 MIT 授權適用本模組。
