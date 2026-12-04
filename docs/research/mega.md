# MEGA 外掛可行性研究（未實作）

MEGA 使用使用者控制的端對端加密；官方 SDK／客戶端負責處理解密。其公開分享連結不一定能直接交給 Download Station 原生 HTTP 引擎產生可使用的明文檔案。因此不能直接套用 Gofile 的「解析 URL + Cookie」方案。

## 研究工作包

1. 盤點目標 DSM／Download Station 是否已有可用的 MEGA 原生功能，或現存合法相容模組；不預設需要重新實作。
2. 使用自行上傳的合成小檔案，確認公開單檔連結的 metadata、加密傳輸、檔案完整性與正常的配額拒絕行為。
3. 核對 `.host` 官方契約與實機能力：單一下載 URL 交接、有無原生解密／後處理能力。若不具備，不把加密資料誤標為成功下載。
4. 若純 `.host` 不足，提出可選方案（例如官方 MEGA SDK／MEGAcmd 或獨立受控下載服務）及依賴、DSM 相容性、部署、暫存與安全取捨；不在未核准前引入服務或系統套件。
5. 單檔可行性成立且驗收後，才評估資料夾、多檔案與續傳。遵守服務配額、權限與使用條款，不規避限制。

## Exit criteria

提供明確的 `FEASIBLE_HOST_ONLY`、`REQUIRES_APPROVED_HELPER` 或 `NOT_FEASIBLE` 裁決，附測試及限制。只有正確完整明文、合規下載流程經證實後才宣稱支援。

參考：
- https://github.com/meganz/sdk/blob/master/README.md
- https://github.com/meganz/MEGAcmd/blob/master/contrib/docs/commands/get.md
- https://global.download.synology.com/download/Document/Software/DeveloperGuide/Package/DownloadStation/All/enu/Developer_Guide_to_File_Hosting_Module.pdf
