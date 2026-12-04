# ADR-003：以 MIT 授權公開專案原始碼

- 狀態：Accepted（Owner 已於對話選擇 MIT）
- 日期：2026-12-05

## Context

DownloadStation-Plugins 已建立 Public Repository，目前包含 Gofile v0.3.0、離線測試及封裝工具。PHP 外掛未引入外部 PHP 套件，Python 封裝工具僅用標準函式庫。Gofile 的社群研究參考 gofile-dl 採 MIT，已知來源應保留紀錄。未來可能整合 MEGA 或其他站點，不能假定其 SDK／程式碼同樣採 MIT。

## Decision

以 MIT License 授權本專案可授權的原始碼及文件，著作權聲明暫以 Repository Owner 帳號 hwakeyeTW（2026）記載。根目錄提供 LICENSE，README 指明授權，THIRD_PARTY_NOTICES.md 保留已知第三方來源及適用聲明。新增依賴及衍生程式碼時確認各自授權；發布時保留適用的著作權及授權聲明。此決策不改變外掛程式、版本、實機驗證狀態或既有 Tag／Release。

## Alternatives considered

- 未指定授權：不利於社群合法使用、修改及散布。
- GPL 類授權：較不符合 Owner 選擇的寬鬆授權方向。
- Apache-2.0：也是可考慮的寬鬆授權，現階段 Owner 選擇較簡潔的 MIT。

## Consequences

他人可在 MIT 條件下使用、修改、散布及商業使用本專案；保留著作權與授權聲明，且軟體按現狀提供。MIT 不授予第三方網站、商標或分享內容的權利。現有檢查不構成完整來源或法律審查；新站點、SDK 或外部素材應在整合前另行確認授權相容性與必要聲明。
