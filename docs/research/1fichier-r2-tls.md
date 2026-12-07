# 1fichier M0 R2 - TLS diagnostic and R1 NAS evidence

Issue #4 / PR #5, R1 parent `287479f6a9da3e0df3a27eecb6f586786671bb59`. Scope: A2 diagnostic-only compatibility correction; no M1, merge or release. Owner-provided R1 GUI outputs were compared byte-for-byte with the fixed LICENSE from base `f6beec39ac2f2ecf4ad8d821268a1d8f340e0006`. Both are 1066 bytes and SHA-256 `1253d3ec3d678b08e7e0e81f333b425a292ea13d460cb1297491f02751285edb`.

- A1 `A1-WAIT_OK-run00001-plain-REQ15-ELAPSED20-CALLS2.txt`: basic mode 1 reentry with 15-second request, elapsed 20 seconds, two calls, verified marker. Long waits, cancellation and multiple tasks are not individually proven. A1 bytes remain unchanged.
- A2 `A2-DIAG-MODULE_LOADED-URL_PARSED-CURL_ERRNO_60.txt`: fixed marker only, initial share GET failed certificate verification before HTML, no actual file downloaded. Do not infer current site HTML/form or direct-link success.

## R2 decision and public certificate provenance

curl error 60 indicates peer certificate verification failure (https://curl.se/docs/faq.html). Public CT records (https://radar.cloudflare.com/domains/domain/1fichier.com) show a wildcard certificate issued 2026-08-07 by GlobalSign GCC R46 AlphaSSL CA 2025, valid through 2027-02-22. GlobalSign documents the R46 chain at https://support.globalsign.com/ssl/products/alphassl/alphassl-root-and-intermediate-certificates . CT is not evidence of the actual leaf certificate presented to this NAS; an older trust store is a hypothesis, not an established root cause.

Public certificate data embedded verbatim: GlobalSign Root R46, subject and issuer `C=BE, O=GlobalSign nv-sa, CN=GlobalSign Root R46`, serial `11D2BBB9D723189E405F0A9D2DD0DF2567D1`, valid 2019-03-20 to 2046-03-20. The CA publishes the PEM at https://valid.r46.roots.globalsign.com/ and https://support.globalsign.com/ca-certificates/globalsign-root-certificates . The canonical PEM was obtained from the local public Mozilla-derived trust store and matched against the issuer-published PEM and the independent Mozilla CCADB included-root record https://ccadb.my.salesforce-sites.com/mozilla/PrintViewForCase?CaseNumber=00000469 . The certificate bytes are publicly issued X.509 data, not third-party application source code, not a private key, and not relicensed by the project's MIT license. No CA management software or new runtime package is incorporated. Attribution: GlobalSign nv-sa.

- DER SHA-256: `4fa3126d8d3a11d1c4855a4f807cbad6cf919d3a5a88b03bea2c6372d93c40c9`
- Canonical LF PEM SHA-256 (including terminal newline): `dcc1a6246e13880ca5b73ef547e082dd0401e4d8837b6d211be82f7be791ac65`
- Local OpenSSL root verification and DER fingerprint checked; no live peer chain test.

Use DSM default trust first, then at most one alternate R46 CAINFO attempt for initial share GET error 60 with HTTP=0, retaining TLS peer and hostname verification, DNS/address checks, HTTPS-only and no automatic redirects. No POST replay, no retry of HTTP rate limits, no trust-all, no global CA store changes. Temporary 0600 CA file is content-checked and removed after use; no intermediate certificate promoted to a trust anchor. If R46 fails, report the fixed marker and numeric TLS verification result where available. Certificate dates, hostname and chain remain enforced. Native engine separate TLS trust, site form changes, Cookie/Referer requirements, waits, redirects and file integrity remain pending.

## GUI follow-up

Only replace A2 with diagnostic 0.0.2 (R2). Keep A1 installed or leave it disabled; no need to repeat its successful 15-second test. Remove/disable old A2 and any conflicting 1fichier module if required. Test once with the same authorized small-file share after any service wait. If a marker is returned, send its name/file (not private URLs or cookies). `TLS_R46-` plus HTTP or page/form stage means alternate TLS reached HTTP; `TLS_R46_FAIL-` or `TLS_CA_FILE_FAILED` is still a diagnostic failure. Original filename and expected bytes are required for actual download success. If neither trust path succeeds, check DSM date/time and actual certificate chain before any further change. Do not disable TLS validation. Issue #4 stays open.
