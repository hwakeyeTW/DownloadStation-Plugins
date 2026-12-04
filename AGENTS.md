# Engineering guidelines

- 目標為可獨立匯入 Synology Download Station 的 `.host` 模組；每個站點獨立版本、測試、發布。不要把 Gofile 特定實作當作所有站點契約。
- 首要執行基準為 DSM 6.2.4 內建 PHP 5.6.11。產品 PHP 避免 PHP 7+ 語法及未證實的函式／擴充；測試工具可使用現代 PHP 或 Python，需明確標示。
- 保留 Download Station 原生下載引擎；解析外掛不得任意下載大型檔案到 PHP 記憶體、寫入 NAS 目標位置或長時間阻塞。遇到原生介面不支援的需求先做研究。
- HTTPS 驗證、可信主機與檔名檢查、有限的預檢及服務限流均不得因相容性而移除。不要規避權限或配額。Gofile Guest Cookie 0644 是明確的實機相容性決策，不適用個人帳號或其他站點憑證。
- 使用合成 fixture、模擬網路與小型合法測試檔。不要提交真實分享 ID、Token、Cookie、原始下載內容或未遮蔽的私有日誌。不得把使用者回報或本地 mock 轉稱實機完整驗收。
- 開發流程：Issue 確認需求／範圍 → feature branch → 小型 PR → 程式審查、離線測試、封裝比對 → Owner 核准及合併 → 必要的 NAS 實機驗證／獨立 Release。未經授權不要改 main、發布 tag 或啟用 GitHub Actions。初期不配置 CI workflow；未來經 Owner 決定再新增。
- 修改某站點前先讀其 README、既有測試及相關 ADR。避免無需求的大型重構，不移除實機成功的設定。變更站點版本、相容性、已知限制與文件需一致。
- 用 SHA-256 核對發布模組，區分來源快照、封裝與實機測試紀錄。涉及新的服務、依賴或架構決策，記錄可行性與權衡，不先聲稱支援。
