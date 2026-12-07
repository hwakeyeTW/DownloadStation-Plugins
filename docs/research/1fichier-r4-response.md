# 1fichier M0 R4 - response body and browser countdown evidence

Issue #4 / PR #5. Parent R3: `b9021b05980e38012c1301baa2491ad1b6f9dc9d`. This bounded diagnostic remains within the approved M0 scope, not a product release.

## Observations

- Confirmed NAS R3 marker `A2-DIAG-R3-TLS_R46-UNKNOWN_FORM-P0-O0-F0-NO_FORM.txt`: pinned LICENSE bytes (1066 bytes, SHA-256 `1253d3ec3d678b08e7e0e81f333b425a292ea13d460cb1297491f02751285edb`). R3 loaded, verified alternate TLS reached HTTP 200 and parser found no complete/opening form in cleaned response. The marker does not contain the site response.
- Owner separately provided browser page source (13,343 bytes). It contains one same-share POST form (`f1`), a disabled `dlw` button and a JavaScript `ct` countdown initialized to 60. When the countdown ends, the page enables the button; user activation submits the form. The two visible optional checkboxes (`dl_no_ssl`, `dlinline`) are unchecked; the form exposes `tier-name` and `tier-feat` metadata. No browser script was executed and no request was sent to the site during inspection.
- Local replay of that private HTML through unchanged R3 cleaning/parsing: 9,596 cleaned bytes; `P0-O1-F1-V0-F1_CHECKBOX_OTHER_C3_KB`; legacy metadata flags `00`. Therefore the browser fixture does not reproduce the NAS no-form result. The actual NAS body and headers are still unknown; do not conclude access denial, compression, empty body or a PHP transport defect without evidence.
- Local mock replay through R4 recognizes `COUNTDOWN_S60_P0`, `RF1`, `M11` and stops after one mocked GET. Raw private source, share identifier, file name and links are not committed or included in the delivery. Committed tests use synthetic HTML and IDs.

## Implementation decisions

1. Preserve R46 fallback, input/target validation, request/body limits, original affiliate parameter, site restriction handling and existing normal form path. No additional request or blind POST added.
2. Request identity content encoding via `CURLOPT_ENCODING` when available; libcurl handles supported response decoding. Record bounded body/transfer/content-length diagnostics, not raw header values. Transport compatibility is not proven by mock tests.
3. Recognize the observed countdown structure only for reporting. The dynamic seconds value is read from the page; an unrecognized or ambiguous matching timer layout stops. Scoped metadata checks recognize the observed tier spans without exporting their values. Do not execute JavaScript, force-enable the button, or submit during the site's countdown.
4. Do not yet persist site sessions or schedule a live-site requery. A1 proves only a basic native requery; whether a fresh GET resets the countdown, and whether cookies or other server state must survive the wait, remain unknown. Need evidence of normal post-countdown response before designing the state transition.

## GUI follow-up

Remove A2 R3, import `1fichier-site-diag-R4-v0.0.4.host`, confirm display name ends R4, then create a new task for an authorized small test file after any service-imposed cooldown. A1 need not be reinstalled. Do not repeat tasks automatically. Return the complete R4 marker or, if a supported older normal flow downloads an actual file, compare its bytes. Every A2-DIAG marker contains only pinned LICENSE and is not the requested file.

- `COUNTDOWN_S60_P0` (seconds can differ): recognized browser-style countdown on initial page; expected diagnostic stop, not a download failure after a POST. `COUNTDOWN_LAYOUT_OTHER_P0` means partial/ambiguous match. `_P1` denotes the later form stage.
- `B#`: decoded callback body bytes; `V#`: visible-text bytes; `RX#`: libcurl-reported downloaded bytes, possibly encoded; `CL#`: declared Content-Length. `X` means unavailable/out of bounds; these counts are not always equal.
- `CT_`, `ENC_`, `K_`: content type/encoding and broad body class. `RF#` counts raw form starts; `A`, `S`, `I`, `BT`, `IF` count raw anchor/script/input/button/iframe tags (may occur in comments/scripts). `O`, `F`, `V` in the form evidence remain cleaned opening/complete/accepted form counts; the separate `V` after `B` is visible-text length. `M11` means both metadata hints present.
- `H_`: structural/word hints C (challenge/captcha), R (restriction), W (wait/quota), J (JavaScript), L (login/register), E (error), D (download), S (service), M (meta refresh), N (navigation/script). Marketing text can contain these words; the flags alone do not establish a restriction.
- `K_EMPTY` or `B0` with a positive RX/CL may indicate a body delivery discrepancy; compare encoding/HTTP status before drawing conclusions. No automatic workaround or retry on an unknown page.

If feasible, provide a privately redacted browser response **after** waiting for the normal button to enable and clicking it for an authorized small file. DevTools Network: record method, HTTP status, redirect-vs-HTML and next form structure, not cookies, tokens, signed URLs or full HAR. Browser and NAS response differences must remain distinct. M0 stays open.
