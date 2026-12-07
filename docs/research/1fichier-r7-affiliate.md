# 1fichier M0 R7 - affiliate initialization

Issue #4 / PR #5. Parent R6 `7682bc05f97cfe60b31bacf21e75c25ecb3f453e`.

## Evidence and cause

The Owner reproduced the 6330-byte HTTP 200 response in Windows curl.exe, using the same authorized URL and R6-style headers. The supplied response is exactly 6330 bytes (SHA-256 `4a4f96dbc6ef835be67e17a6bcd91ae6184d6178f1581fbe260de6afab28955d`). It has zero forms, three script opening tags, and a welcome-only main panel. The inline script in the head sets an `AF` cookie to the affiliate ID in the original `af` query and reloads the same document in the ordinary top-level window branch. The alternative frame/small-window branch is not executed by the module. This explains the missing form in the supplied cURL response; matching NAS profiles strongly support the same explanation, but the NAS response bytes and the actual server response after reload have not yet been captured.

The browser samples separately demonstrate the normal countdown form and subsequent download anchor. Persistent login state and speculative UA/language changes are not the supported explanation. The affiliate parameter is not dropped or changed. No actual identifier, filename, raw private HTML, direct URL, header or credential is published.

## Minimal R7 change

The installed A2 v0.0.7 module remains read-only for site files. After a successful, verified HTTP 200 initial GET of an explicitly supplied `af` URL, recognize only the observed referral initialization layout: one inline head script with the known conditional and reload shape, matching decimal AF value, root path, welcome panel, no download form or other recognized challenge/restriction. Explicit restrictions and request mismatch take precedence. Ambiguous markup, mismatched IDs, foreign targets, existing initial cookie, or language probe do not initiate reload. Do not execute JavaScript, open another window, synthesize authentication, or follow arbitrary redirects.

For the one recognized initialization, retain the original validated URL and same cURL handle, set `CURLOPT_COOKIE` to the exact `AF` value from the validated query (confirmed against the observed page), and issue one additional GET. The cookie exists only within this resolver invocation; the request builder rejects any other URL, POST, metadata request or localization variant when AF is pending. No Cookie persistence or browser session import. Keep verified TLS, existing R46 trust, address pinning, timeouts, body caps and truthful product identity (version 0.0.7); no alternate trust retry after the first HTTP response. No third application GET. If the initialization repeats, or the outgoing AF proof fails, stop. No POST, waiting continuation, direct file handoff, CAPTCHA bypass, or quota evasion. Language probes remain single GET only.

When outgoing header capture is available, inspect exact AF multiplicity and value in memory, emitting only a fixed result code. No raw cookie logging. Report final page classification; the original form/countdown diagnostic remains read-only.

## GUI test

Remove R6 and import `1fichier-site-diag-R7-v0.0.7.host` (display name ends R7). Create one fresh task for an authorized small file with the original complete affiliate URL, only when site limits permit. Do not strip `af`, append `lg`, import browser cookies or repeat after a restriction. A1 is unchanged. Return the marker; it is the pinned LICENSE, not the requested file.

| Code | Meaning |
| --- | --- |
| `AF_DONE_C1` | One recognized initialization and same-URL reload completed; exact AF on wire verified; inspect final page code |
| `AF_DONE_CX` | Reload completed, but exact outgoing cookie capture unavailable |
| `AF_INIT_OTHER` | Initialization-like page rejected by narrow shape/ID checks |
| `AF_EXISTING_COOKIE` | Initial request/response cookie observed; ambiguous initialization stops |
| `AF_INIT_REPEATED` | Initialization page returned again; no loop |
| `AF_COOKIE_NOT_SENT` | Captured outgoing AF missing, wrong or duplicated |
| `COUNTDOWN_S..._P0` | Actual final page recognized as normal countdown; no POST |
| `AF_RELOAD` | Reload attempted but stopped at another diagnostic error/restriction |

Success for this diagnostic requires a normal countdown marker, preferably `AF_DONE_C1` and `M11`. This is not a successful file download. Only after that result design the native wait and session continuation separately. If the ordinary initialization does not complete, investigate the actual response; do not try alternate identities or bypass service restrictions.

## Tests and limitations

Local PHP CLI tests use synthetic referral markup, synthetic wire headers, mock response sequences and the real resolver controller. A separate private fixture replay of the two Owner-provided pages recognizes initialization, records the intended AF cookie on the second mock GET, and recognizes the 60-second countdown. No live HTTP is sent by that replay. The public source contains no real site identifiers or private HTML. Live PHP cURL, PHP 5.6.11, NAS cookie transmission and actual post-reload response are unverified. A1 remains unchanged; M0 remains open.
