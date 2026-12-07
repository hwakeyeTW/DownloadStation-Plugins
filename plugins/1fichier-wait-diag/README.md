# 1fichier M0-A1 — native wait diagnostic (0.0.1)

Temporary DSM Download Station `.host`, independent of 1fichier. The first valid invocation records a unique synthetic run ID and returns the documented native wait fields; no PHP sleep or site request. A second or later invocation must match the run, URL, variant and elapsed wait before a fixed public LICENSE is handed off. This is a diagnostic marker, not a provider download. Use a new run ID for each new task; manual reuse could imitate native reentry.

- Primary: `https://wait-diag.invalid/ds-1fichier/plain/15/run00001`
- If DSM refuses `.invalid`, use the same path on `https://example.com` with a new run ID.
- If the first return is not accepted: `name` variant adds only a placeholder filename; `url` adds an intentionally unresolvable URL. Neither can deliver the success marker on the first invocation.
- Durations: 15, 60, 1800 seconds. `WAIT_OK` means a matching reentry after the elapsed duration, not merely a GUI task marked completed. `CALLS` counts accepted invocations. Compare the marker to the pinned LICENSE (1066 bytes, SHA-256 `1253d3ec3d678b08e7e0e81f333b425a292ea13d460cb1297491f02751285edb`).
- State: `/tmp/ds-1fichier-wait-diag-r1`, directory 0700, files 0600, nonblocking lock, bounded active records (128), lazy expiry after four hours; no secret data. Unavailable/incorrect state and premature repeated reentry are errors. Never reuse a run ID; manual retry is not evidence of native reentry.
- `DOWNLOAD_ISPARALLELDOWNLOAD=0` does not establish whole-site serialization. Cancellation/parallel behavior and countdown UI are NAS observations, not proven by mocks. `DOWNLOAD_ISQUERYAGAIN=2` is not included in this first diagnostic because mode 1 is the primary hypothesis.
- Temporarily claims the two test hosts; remove/disable after testing. See `docs/research/1fichier-gui-test.md`.

Offline from repo root: `php -l plugins/1fichier-wait-diag/host.php`; `php plugins/1fichier-wait-diag/test.php`; `python3 tools/build.py 1fichier-wait-diag`. The test clock is synthetic; no external requests or sleep.
