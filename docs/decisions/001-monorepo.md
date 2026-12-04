# ADR-001：單一 Repository，獨立站點模組

- 狀態：Proposed（待 Owner 確認）
- 日期：2026-12-05

## Context

目前 Gofile 已建立 v0.3.0 候選。未來要擴充 MEGA 及其他免費檔案空間，同時維持 DSM 6 既有安裝方式。各站點協定、驗證與傳輸模型可能不同。

## Decision

採 `DownloadStation-Plugins` Monorepo；`plugins/<provider>/` 為獨立模組與版本，使用 `tools/` 封裝成個別 `.host`。保留既有基線原碼；以各站點標籤和 release 發布。初期不增加共用 runtime、Docker、中央服務或 CI workflow。當第二個以上站點有確定共用需求時，再評估 build-time 共用。

## Alternatives considered

- 每站一個 Repo：隔離佳，但跨站測試及規範維護重複。
- 全站一個 `.host`：版本綁定、故障影響範圍較大，與現有使用方式不同。
- 先建抽象框架：缺乏第二個站點的實際需求，容易錯誤抽象。

## Consequences

跨站工具與規範可集中；站點維護與發布仍獨立。MEGA 等特殊傳輸模型須單獨驗證，不能假定通用 PHP 解析器足以支援。
