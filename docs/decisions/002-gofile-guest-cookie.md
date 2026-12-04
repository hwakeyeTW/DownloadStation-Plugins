# ADR-002：Gofile Guest 交接 Cookie 使用 0644

- 狀態：Accepted（Owner 已於對話接受既有設計；初始匯入紀錄）
- 日期：2026-12-05

## Context

DSM 6.2.4／Download Station 3.8.16／PHP 5.6.11。預設暫存目錄不能建立檔案，直接 `/tmp` 可用。Gofile Guest 查詢及 Range 預檢成功，但原生下載引擎在 0600 交接模式未送出 Cookie。合成跨網域與同網域測試均顯示 0644 可送出；Owner 回報 0640 失敗、0.2.8 完整相容模式正常下載。實際 UID/GID 未確認。

## Decision

對獨立匿名 Guest 下載採 `/tmp` 頂層交接檔、0644、限定儲存主機、Path `/`，Session 狀態仍 0600／目錄 0700。不要對個人或付費帳號套用此決策。保留 HTTPS 驗證、有限預檢、限流與選用清理。0.3.0 已預設採該模式；首次匯入不改原碼或診斷行為。後續另行清理舊參數及診斷。

## Alternatives considered

- 0600：實機交接失敗。
- 0640：Owner 實機測試失敗。
- 要求 SSH／修改 DSM 或獨立下載服務：超出目前需求。

## Consequences

符合個人可信 NAS 的實際相容性需求。其他本機程序仍可能讀取並重用 Guest Token；Owner 接受此低剩餘風險。不必重複投入權限診斷；若變更為個人帳號或多租戶使用，重新評估。清理不能在下載或待續傳任務存在時執行；清理檔案不等於撤銷 Token。
