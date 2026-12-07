# 1fichier M0 R3 - form evidence and R2 NAS result

Issue #4 / PR #5, R2 parent `e0b1e5c87a88b00cb92daeda67790821fde23c8a`. R3 updates A2 only within the existing diagnostic scope, not M1. Corrected Owner-provided marker: `A2-DIAG-TLS_R46-TLS_VERIFY_20-TLS_R46_HTTP-HTTP_200-PAGE_RECEIVED-UNKNOWN_FORM.txt`. Compared byte-for-byte with the pinned base LICENSE: 1066 bytes, SHA-256 `1253d3ec3d678b08e7e0e81f333b425a292ea13d460cb1297491f02751285edb`. The earlier R1-style marker was uploaded by mistake. Verified TLS via R46 and HTTP 200 / page receipt are now established for the reported test; actual peer chain and the precise HTML structure are not captured. Unknown form is not proof of a site denial or a particular parser defect; the marker is not the site file.

R3 retains HTTPS verification, R46 fallback, site restrictions, request limits, direct URL validation and no preflight, A1 unchanged. A single narrow compatibility adjustment accepts a form action referring to the same exact share ID without the optional `af` argument, in the existing absolute/root-relative/query-relative action formats. POST uses the original validated input including `af`; no new destination, fields, submit labels, or request count. This is based on known canonical share formats and a synthetic counterexample, not live proof of the cause. Different IDs, changed `af`, extra parameters, foreign URLs, unknown fields/labels and interactive actions still stop.

## GUI follow-up

1. Remove/disable A2 R2 and any conflicting 1fichier host module, then import `1fichier-site-diag.host` 0.0.3 (display name ends in R3). A1 remains unchanged; no repeat of its successful basic wait test is needed.
2. Create a fresh Download Station task using the same authorized small-file share after any site-imposed wait. Do not resume an old diagnostic task or create repeated tasks. R3's diagnostic marker must start `A2-DIAG-R3-`.
3. Return the diagnostic marker filename/file, or report the original filename and compare actual bytes if a real file downloads. All `A2-DIAG` outputs contain only the fixed LICENSE, not the original file. If the next code is a wait, observe the site's interval; R3 still does not retry automatically.

### Decode form evidence

Example (synthetic): `A2-DIAG-R3-TLS_R46-UNKNOWN_FORM-P0-O1-F1-V0-F1_HIDDEN_OTHER_C2_SU.txt`.

- `P0` = share page before any form POST; `P1` = post-response form stage.
- `O#` = detected opening form tags, `F#` = complete form matches, `V#` = accepted candidates (counts capped at 99). `NO_FORM` / `UNCLOSED` distinguish absent/unmatched forms; `V2` or higher is ambiguous and rejected.
- Up to three candidate codes `F<index>_<reason>_C<count>_<flags>` prioritize POST forms, then unparsed attributes, then other methods. `C` counts parsed input/button tags; flags: `A` hidden adz, `T` hidden t, `S` submit, `K` checkbox, `U` other hidden field, `B` button tag, `Z` none. Flags are structural only, not proof of valid fields. Disabled controls are excluded from A/T/S/K/U; B indicates a button tag. The first rejection per form is reported, not every defect.
- `ACTION_ROOT`, `ACTION_OTHER_ID`, `ACTION_SAME_ID_PARAMS`, `ACTION_ABS_OTHER`, `ACTION_OTHER`: action rejected; only the already allowed original action or exact same-share action without af is accepted.
- `METHOD_MISSING`, `METHOD_OTHER`, `FORM_ATTR`, `FORM_JS`, `FORM_ENCTYPE`, `NESTED_CONTROL`, `CONTROL_SCAN`, `CONTROL_ATTR`, `CONTROL_OVERRIDE`, `CONTROL_OTHER`: method, markup, unsupported control or script/override issue.
- `HIDDEN_OTHER`, `HIDDEN_VALUE`, `HIDDEN_DUP`, `LABEL_ACCESS`, `LABEL_EMPTY`, `LABEL_OTHER`, `SUBMIT_NAME`, `SUBMIT_VALUE`, `MULTI_SUBMIT`, `CHECKBOX_OTHER`, `NO_SUBMIT`, `NO_T`: first rejected control or required field. `OK` only means a candidate satisfies the local parser; multiple accepted candidates still stop. `FORM_ACTION_NO_AF` is a fixed internal trace stage if the new narrow action path is used.

If a new unknown form is returned, the structural codes are the next investigation input. They deliberately do not expose arbitrary field names, values, URL or full page. If further precise structure is needed, ask for a privately shared redacted form snippet from the owner's browser (not public Repo), acknowledging that browser and NAS responses may differ. Do not infer undocumented protocol or bypass CAPTCHA or quota.

Offline PHP tests use synthetic forms and mock network responses. Local PHP is 8.4.24 without cURL; real PHP 5.6.11/cURL and NAS form handling remain to be tested. Native HTTPS trust for the direct target, Cookie/UA/Referer dependencies, long wait, cancellation, concurrency and integrity of the actual site file remain unverified. M0 stays open.
