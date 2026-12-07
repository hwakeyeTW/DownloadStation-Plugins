# 1fichier M0 R8 - native wait and small-file transfer trial

Issue #4 / PR #5. Parent R7 `6bf49e01b5883e2dd756dae1ac88b48a3e0ef0d2`. This remains the previously approved M0-A2 diagnostic, not M1.

## NAS evidence and decision

R7 actual NAS marker: `A2-DIAG-R7-TLS_R46-COUNTDOWN_S60_P0-HTTP_200-B13083-V1480-RX13083-CLX-CT_HTML-ENC_NONE-K_HTML-RF1-A27-S8-I2-BT2-IF0-M11-H_CWLDSN-E1-Q1-H1-UA_PLUGIN-CK1-SC0-ID1-LG_S-LP0-DUA_OTHER-AF_DONE_C1.txt`. The uploaded marker matches the pinned LICENSE (1066 bytes, SHA-256 `1253d3ec3d678b08e7e0e81f333b425a292ea13d460cb1297491f02751285edb`). The observed actual outgoing AF cookie and post-reload normal countdown establish successful referral initialization on the tested DSM. The reported body length matches the previously observed browser page length, not a proven identical body digest. There is no observed Set-Cookie on the final response. This is not proof that all anonymous downloads are stateless.

A1 previously established basic mode 1 native wait/requery at 15 seconds. The private browser sources establish an observed site countdown, then a POST to the canonical same-share form action, two unchecked optional checkboxes, an unnamed submit button and a subsequent HTTPS anchor labeled `Start your download`. R8 tests whether this flow can be continued on DSM. No real source HTML, share identity, filename, affiliate ID, or actual download URL included here.

## Bounded experiment

1. Keep R7 initial GET/AF reload and R46 fallback. Require observed countdown and exact recognized form/timer, known safe filename, small displayed size (at most 16 MiB), positive timer at most 1800 seconds, matching wire proof, no server-set cookies. If AF is present require exact verified AF initialization. The cap is a conservative local diagnostic decision, not a new product requirement or a guaranteed native transfer limit. Unknown layouts and restrictions stop.
2. Create one private state record under `/tmp/ds-1fichier-site-diag-r8` (0700 directory, 0600 atomic file, nonblocking lock). Store exact URL digest, filename, deadline, observed TLS mode and AF presence; no raw share URL, AF value, token, browser cookies, or HTML. Return mode 1 native wait without a file URL, using the site timer plus one second for integer-clock rounding. No sleep. Reentry must match exact URL digest and have reached the recorded due time. Early calls return remaining wait, at most three, then consume state. Clock rollback stops; no assertion about a forward system clock adjustment. The one-slot scope does not establish DSM task identity or whole-site serialization.
3. Consume state before one POST, discard stored filename in the tombstone. Reconstruct the same verified TLS trust and exact AF from input; no arbitrary session reconstruction. POST canonical action with empty form body, original Referer and AF Cookie if applicable. No repeat initial GET (could restart countdown), no POST replay or trust fallback after initial HTTP. Do not submit on unknown cookies or page layout. At reentry a fresh cURL handle is used, so server-side dependency on the prior transport/session remains a test question. Do not automatically retry site waits, challenges, account/quota limits, unknown responses, or redirects.
4. On HTTP 200 with matching outgoing proof and no unexpected Set-Cookie, recognize exactly one `Start your download` anchor with narrow known HTTPS direct host/path and public DNS. Native handoff trial uses the previously validated filename and parallel flag 0, without prefetch or Cookie forwarding. Native DNS/redirect/TLS and actual transfer are not controlled by resolver checks; final bytes must be verified by Owner. R8 does not claim actual size enforcement, full resumption, long waits, cancellation or multi-task support.

## GUI validation (one test only)

Remove R7 and import A2 v0.0.8 (display name ends R8). A1 remains installed unchanged, no repeat needed. Select an authorized small file (prefer 1 KiB to 1 MiB, known content or SHA-256; displayed size <=16 MiB). Do not use the previously observed large file for the transfer test. Keep its original share URL including any legitimate af. Confirm site permits the request. Create one fresh task, watch for the site's displayed countdown plus one second (60 -> 61 seconds in the observed example), allow automatic requery, do not manually resume/retry/readd or run other site tasks. Record whether GUI countdown/requery was automatic. A normal native result should have the expected filename and bytes; compare size or hash to the original. Otherwise return the entire `A2-DIAG-R8-...txt` marker and note the observed GUI stage. A marker is not the requested file. Do not repeatedly retry failures, quotas or waiting responses.

| Evidence | Interpretation |
| --- | --- |
| `WAIT_SMALL_TEST_REQUIRED` | Missing/unsafe filename or displayed size not in small-test scope; no POST |
| `WAIT_FORM_UNCONFIRMED` | Form/timer not exactly recognized or timer beyond experiment scope |
| `WAIT_SESSION_UNCONFIRMED`, `WAIT_AF_UNCONFIRMED`, `WAIT_WIRE_UNCONFIRMED` | Required initial session/request evidence missing; no POST |
| `WAIT_STATE_*`, `WAIT_OTHER_TASK`, `WAIT_ALREADY_CONSUMED`, `WAIT_EARLY_LIMIT`, `WAIT_CLOCK_CHANGED` | State/reentry guard; no additional POST |
| `WAIT_REENTRY` with `WAIT_POST_*` | One elapsed POST reached but response or wire/session/link evidence is insufficient |
| Original filename and correct content/hash | Evidence of native transfer success; distinguish task completion from file integrity |

State expires lazily 900 seconds after deadline. Cancellation is unverified; a cancelled/readded same-URL task cannot be distinguished from native reentry. Do not readd during this period; if a later invocation returns `WAIT_STATE_EXPIRED`, it cleared stale state without contacting the site. Only then, with site permission, a deliberate new task is possible. Avoid power cycling or changing the clock during testing. No SSH required.

## Local tests and known limits

Historical A1 and R1-R7 tests remain in the suite (historical probe subclasses disable the R8 state machine). New tests exercise independent-instance native reentry, exact canonical empty POST and AF/R46 reconstruction, original/unknown/mismatched wire state, early and duplicate calls, expired/other/corrupt/private/locked state, site stops, unsafe direct links and no retry. Separate private fixture replay uses the actual observed page shapes, synthetic small metadata and a synthetic direct URL, with mocked requests and clock only. No live cURL or DSM test in the engineering environment. Actual 60-second native reentry, empty-POST transport, site continuation, native file transfer and integrity remain pending. All code remains PHP 5.6-compatible by design, actual PHP 5.6.11 runtime pending. M0 remains open; no M1, merge or release.
