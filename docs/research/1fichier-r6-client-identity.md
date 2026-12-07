# 1fichier M0 R6 - read-only client identity comparison

Issue #4 / PR #5. Parent R5 `4ed87967486c51221f3747e76713c61e5580c08f`.

## R5 NAS evidence

The Owner supplied two markers for the later authorized share, with and without explicit `lg=en`. Both are the pinned 1066-byte LICENSE (SHA-256 `1253d3ec3d678b08e7e0e81f333b425a292ea13d460cb1297491f02751285edb`). Both report HTTP 200, B6330, V293, RX6330, CT_HTML, ENC_NONE, RF0, M00, E1-Q1-H1, UA_DS, CK0, ID0-LG_N. The normal task reports SC0/LP0; the English probe reports SC1/LP1. Matching counts do not establish identical response bytes. Set-Cookie presence does not identify its purpose. The wire target, effective URL and Host match the supplied input, but the response is not demonstrably associated with that share.

Synology's 2011 [Developer Guide to File Hosting Module](https://global.download.synology.com/download/Document/Software/DeveloperGuide/Package/DownloadStation/All/enu/Developer_Guide_to_File_Hosting_Module.pdf), p. 14, documents an IE 6.1 / Windows XP user-agent constant. R5 demonstrates use of the installed constant but not its actual value. This is a concrete compatibility hypothesis, not proof of server filtering or a claim of entitlement to a download.

## R6 decision

Use the module's honest product identity for one initial GET, keeping the same URL, Accept/Accept-Language, DNS validation/pinning, cookie policy, timeout and verified HTTPS trust. The existing bounded R46 fallback remains permitted only on the pre-HTTP certificate error. No alternate UA retry after a response, no browser identity impersonation, no account/session import, no POST, metadata query or site file handoff. Any recognized service restriction is a stop. The installed R6 class is read-only; previous legacy resolver paths are retained for offline regression through test-only subclasses. No sensitive request/response data or real share identifiers are published.

## GUI test

Remove R5 and import v0.0.6 (display name ends R6). If the service allows, use one fresh task for the same exact authorized small-file URL, without adding the language parameter. Do not requeue after an explicit restriction or waiting message. Return only the R6 marker.

| Code | Meaning |
| --- | --- |
| UA_PLUGIN | Outgoing UA matches the truthful module identity |
| DUA_IE61 | Installed DSM constant exactly matches the documented legacy value |
| DUA_LEGACY | Other IE/XP legacy identifier |
| DUA_OTHER / DUA_NONE / DUA_UNKNOWN | Other, absent, or invalid installed value |
| COUNTDOWN_S..._P0 | Recognized countdown page; stops without POST |
| UA_PROBE | Other initial-page observation; no further requests |
| REQUEST_MISMATCH | Captured request does not match expected target/host/URL |

If countdown is received, the identity comparison supports a compatibility difference but does not by itself prove the sole cause. If the page is still missing, stop iterating speculative UA/headers: compare an ordinary signed-out browser session and its actual response for a legal small test file, on the same network, without bypassing service restrictions. No need to repeat A1, language probe or any confirmed test.

Local PHP 8.4.24: 205 A2 checks (19 additions including production GET-only invariants, truthful UA, legacy constant classification, restriction priority and R46 no-POST path) and 24 A1 checks. These are offline mock tests, not live cURL or PHP 5.6.11/DSM validation. No production download success. M0 remains open.
