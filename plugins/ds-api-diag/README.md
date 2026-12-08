# DS API and Retry Diagnostic A1 L1 v0.0.1

Temporary, independent GUI-only probe for Q3-A1 and R3-L1. Approved Issue #4 [proposal #7500273399](https://github.com/hwakeyeTW/DownloadStation-Plugins/issues/4#issuecomment-7500273399). Does not intercept 1fichier or change production task state. No DSM account, credentials, session export, task mutations, SSH or extra package. PHP 5.6.11 target. Owner specified HTTPS port 16885 during implementation; the only API origin is `https://127.0.0.1:16885/webapi/`. Certificate and hostname verification are mandatory. No HTTP or other port fallback.

## GUI procedure

Drain existing diagnostic/production test tasks before installing. Import `ds-api-diag.host` in Download Station > Settings > File Hosting; enable `DS API and Retry Diagnostic A1 L1` v0.0.1. The reserved synthetic hostname is not a real provider. Use the exact URLs below. Run the API and lifecycle tests independently; an API failure does not block lifecycle tests. All returned marker files contain the same pinned public project LICENSE, 1066 bytes, SHA-256 `1253d3ec3d678b08e7e0e81f333b425a292ea13d460cb1297491f02751285edb`; names carry only safe diagnostic codes. Marker success is not a real provider transfer. Do not send raw API responses or credentials.

### 1. Q3-A1: one API task

`https://ds-api-diag.invalid/q3-a/api/apirun01`

Return the `AL1-API-*.txt` marker or GUI error. The API origin is local only, no userinfo, credentials, cookies, SID or token. Discover `SYNO.DownloadStation.Task` with `SYNO.API.Info` v1 query; legacy `query.cgi`, then documented `entry.cgi` only if path/API absent. A single `Task.list` v1 (limit 1, offset 0, no additional detail) follows only supported discovery. Max three requests, 2s connect/5s total per request, 32 KiB body/8 KiB headers. No redirects or proxy; no login or task operations other than listing. No actual task contents stored or reported. TLS error 51/60 stops; certificate name for DSM web may not cover 127.0.0.1. If that occurs, the next decision is an explicitly approved, certificate-valid local origin (not disabling verification). Refusal, timeout, redirect, auth denial, malformed responses stop. Unexpected success is `AUTH_CONTEXT_UNVERIFIED`, never authorization proof. Same API run ID returns cached classification; do not try repeated runs or different ports.

### 2. R3-L1: mode 1 then mode 2

Use separate fresh run IDs. First mode 1:

1. Add `https://ds-api-diag.invalid/r3-l/m1/run00001`. Do not intervene for the first wait. Record GUI state and elapsed time. Intended first result is a deliberate unsupported/error after a native 30s wait. It is not a real download failure.
2. Add `https://ds-api-diag.invalid/r3-l/report/run00001/sample01` to collect its current state. Return marker filename. If this shows WAIT or the task did not error as intended, stop this run and report GUI behavior rather than treating it as a passed test.
3. On the original failed task, click the normal GUI retry/resume action **once**, if available. Note exactly which action was used. Allow the next native wait to finish and return any `AL1-RESULT-M1-A2-*.txt` or error. If retry button unavailable, note this; don't force it.
4. Add `https://ds-api-diag.invalid/r3-l/report/run00001/sample02` after the attempted action. If A1 is still ERROR, retry did not observably start a new original invocation (or did not finish yet). If needed, after the failed task is stopped, remove that diagnostic task only, re-add the **identical** original URL once, wait for terminal result, and collect sample03. If retry already succeeded, the identical original URL may be re-added once after completion to test A3, provided DSM allows it. Record whether each action was GUI retry or re-add.

Then mode 2, using:

- Original: `https://ds-api-diag.invalid/r3-l/m2/run00002`
- First report: `https://ds-api-diag.invalid/r3-l/report/run00002/sample01`
- After retry: `https://ds-api-diag.invalid/r3-l/report/run00002/sample02`
- After re-add if needed: `https://ds-api-diag.invalid/r3-l/report/run00002/sample03`

Follow the same sequence. For mode 2, first return supplies a synthetic generation-specific continuation URL and `DOWNLOAD_ISQUERYAGAIN=2`. If DSM invokes that URL, the report shows `END_CONT`; `END_ORIGINAL` indicates the original URL was called instead. If DSM directly tries to fetch the synthetic hostname or stops without reentry, report the GUI error and report marker. A `CONT_STALE` marker means an outdated/consumed synthetic callback was rejected. Optional stale test only after collecting ordinary retry evidence: use the first report's 24 hex digit G value (synthetic, not a DSM identifier) as `https://ds-api-diag.invalid/r3-l/continue/run00002/<G>` after a second generation is established. It must not alter the current generation; collect sample04 to verify. Do not perform this optional test if normal workflow is unresolved.

Each life run has at most 3 original attempts, 4h idle record expiry (from current attempt creation), up to 3 early reentries. Each attempt has a 30s native wait; the first completed attempt deliberately returns error 116, later completed attempts return a fixed marker. There is no provider GET or POST. Reports do not mutate attempt state; manual report sample IDs distinguish GUI tasks. Never interpret synthetic A2 as independent proof of manual intent: an unsolicited original invocation could also advance the probe. GUI timing/action and the report before/after establish observed behavior. No authenticated task ID is obtained; retrying a native cached URL after handoff is not exercised by the deliberate resolver error. Do not infer full product same-URL/retry or native completion support from these results.

## Marker fields

| Code | Meaning |
|---|---|
| API-INFO_OK-TASK_AUTH_REQUIRED_E105/E106/E107/E119 | Discovery succeeded, task authorization denied or session unavailable |
| API-INFO_TLS_VERIFY_E51/E60 | HTTPS certificate/hostname verification failed before usable API result |
| API-INFO_TRANSPORT_E7/E28 | Connection failure / timeout |
| API-INFO_OK-TASK_AUTH_CONTEXT_UNVERIFIED | Unexpected success; no established legitimate authorization, no further listing |
| API-INFO_PATH_ABSENT/API_ABSENT/PATH_UNSUPPORTED/VERSION_UNSUPPORTED | Known endpoint/API unavailable or discovered path/version outside allowed contract |
| VQ/VE, H### | Discovery path query.cgi/entry.cgi, HTTP status |
| REPORT-M1/M2-A#-G... | Mode, attempt number, synthetic generation |
| PH_WAIT/ERROR/HANDOFF | Resolver phase; HANDOFF is marker URL return, not native completion |
| O#/C# | Original and continuation invocation counts for this generation |
| END_NONE/ORIGINAL/CONT/EARLY | Type of last terminal callback |
| PREV_NONE/ERROR/HANDOFF | Previous generation's resolver phase |
| CONT_STALE / CONT_UNKNOWN | Consumed/mismatched or unknown continuation |
| RESULT-M1/M2-A2/A3 | Later synthetic attempt returned fixed marker |

If a report fails, stop and send the GUI state. Keep all real share links private. Remove or disable the temporary probe after testing. No changes to existing `/tmp/ds-1fichier` or T1 directory. No automatic retry policy changes in this candidate.

## Engineering verification

`/tmp/ds-api-diag`, directory 0700 and files 0600, owner/type checks, nonblocking flock, atomic replacement; max 16 runs, bounded JSON <=32 KiB. API result is consumed before local request to prevent automatic repeated requests on crash. All test inputs and continuations use strict synthetic grammar. No raw API payload in persistent state/logs. Production providers are outside scope.

```sh
php -l plugins/ds-api-diag/host.php
php -l plugins/ds-api-diag/test.php
php plugins/ds-api-diag/test.php
python3 tools/build.py ds-api-diag
```

Local PHP 8.4.24 without cURL extension; mocked response/clock tests and actual owned temporary directory tests. Live DSM HTTPS/API and mode 2 scheduling not tested locally. Q3-A2, R3-L2 and product admission remain separate follow-up decisions. See [research note](../../docs/research/ds-api-diag.md).
