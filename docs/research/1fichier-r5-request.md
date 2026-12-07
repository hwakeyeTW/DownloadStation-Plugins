# 1fichier M0 R5 - request identity and localization probe

Issue #4 / PR #5. R3 GitHub base `b9021b05980e38012c1301baa2491ad1b6f9dc9d`; includes the locally delivered R4 page profile. The Owner confirmed the R4 NAS task used the later browser share, not the original example. This is Owner-reported input identity, not a captured wire request.

## Evidence and decision

- R4 NAS marker: `A2-DIAG-R4-TLS_R46-UNKNOWN_FORM-P0-O0-F0-NO_FORM-HTTP_200-B6330-V293-RX6330-CLX-CT_HTML-ENC_NONE-K_HTML-RF0-A18-S3-I0-BT1-IF0-M00-H_LSN.txt`. Fixed marker contents match the pinned LICENSE (1066 bytes). Body and transfer byte count match, no declared encoding, no raw form or recognized metadata. This does not prove the site intended to return that entire page or explain why the page differs.
- Private browser evidence shows the initial countdown, a same-share POST, and a subsequent HTTPS direct-link anchor with a `Start your download` label. The observed download hostname/path shape fits the existing narrow validation. No current direct-link parser expansion, automatic wait or session persistence in R5: the missing initial page is the first blocker. No actual file URL, token, source HTML or filename published.
- R4 selects `DOWNLOAD_STATION_USER_AGENT` if defined, otherwise its existing diagnostic UA. Its parser and mock response are not proof of what libcurl transmitted. No evidence justifies guessing a different User-Agent, bypassing a restriction, changing IP, or submitting an unknown form.
- PHP documents `CURLINFO_HEADER_OUT` and `CURLINFO_EFFECTIVE_URL` (https://www.php.net/manual/en/function.curl-getinfo.php ; https://www.php.net/manual/en/curl.constants.php). The optional capture is confined to the initial GET; the returned raw header is classified in memory only. No raw header logging, no additional request, no system changes. An unsupported option is reported unknown.
- Browser language-menu source includes a normal same-share `lg=en` navigation link, and historical 3.2.10 used that parameter. Add a narrow, explicit GET-only test of it. This does not disguise the request, bypass a service policy, change the existing UA, or infer a proven root cause. No automatic switch to this variant.

## GUI test

Remove R4, install the R5 v0.0.5 host, and create one fresh task for the exact same complete authorized small-file share URL after any site wait. Confirm the diagnostic filename starts `A2-DIAG-R5-`. Do not reuse a completed diagnostic task. A1 does not need retesting.

If the same request remains `UNKNOWN_FORM`, no service restriction is reported, and the site still offers the English language option, a separate manually selected GET-only test may append `&lg=en` to that URL (after the optional `af`; do not duplicate a parameter). Do not retry a quota, CAPTCHA, account restriction or waiting response, and do not repeatedly enqueue requests. `LP1` proves that the explicit localization probe was selected; it cannot hand off the actual site file even if a valid link is present. Return the diagnostic marker, not the browser cookie/headers or a full HAR.

### Request evidence codes

| Code | Meaning |
| --- | --- |
| E1/E0/EX | libcurl effective URL equals input / differs / unavailable |
| Q1/Q0/QX | captured method and raw request target match / differ / unavailable |
| H1/H0/HX | captured Host matches / differs / unavailable |
| UA_DS/UA_FB/UA_OTHER/UA_X | transmitted UA matches DSM constant / diagnostic fallback / unexpected value / unknown |
| CK1/CK0/CKX | outgoing Cookie header present / absent / unavailable |
| SC1/SC0 | Set-Cookie observed in initial HTTP response / not observed |
| ID1/ID0 | exact input share ID occurs in body / not found (not proof of authorization) |
| LG_S/LG_O/LG_M/LG_N | recognized language-option share IDs match / other / mixed / not found |
| LP1/LP0 | explicit English localization probe / normal input |

`E0`, `Q0`, or `H0` in the real transport triggers `REQUEST_MISMATCH`, unless an explicit service stop has priority. If E/Q/H match, the observed request is consistent with the module input; that does not prove equivalence of browser headers, IP or session. `ID0/LG_N` suggests a page without identifiable share context, but cannot determine its reason. `ID1/LG_S` with RF0 suggests a share-associated page without the normal form. `COUNTDOWN_S...` confirms recognition of the normal initial page, not download success. `PROFILE_TOO_LONG` means longer structural evidence was omitted; request codes are retained. The explicit language variant reports `LANGUAGE_PROBE` if no countdown or other stop was recognized. All diagnostic markers contain only the pinned public LICENSE.

## Limits

Existing A1 15-second basic requery and R46 PHP TLS verification are unchanged. Native direct-target TLS, actual cookie/session requirements, page receipt via live PHP cURL, site countdown continuation, real file transfer and integrity remain unverified. Test with a legal self-owned small file; no raw private HTML or download IDs are stored in the repository. No merge, release or M1.
