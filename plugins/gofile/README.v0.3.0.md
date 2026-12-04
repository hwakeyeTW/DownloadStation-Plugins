# Gofile Guest v0.3.0 - DSM 6 compatibility build (0644)

Target established by the user's v0.2.8 NAS test: DSM 6.2.4-25556 Update 8,
Download Station 3.8.16-3566, embedded PHP 5.6.11. Guest public single-file
shares only. No personal account token, Premium account, SSH, or Docker.
This build itself has not been tested on the NAS.

## Security decision - read before installing

This separately labeled compatibility build makes 0644 the default for the
handoff cookie of an ordinary share URL. Installing it is the local opt-in;
there is no automatic permission downgrade in the existing v0.2.8 build.
The v0.2.7 synthetic tests showed 0600 failed and 0644 worked across both
same and different domains. The user reports that 0640 failed and the v0.2.8
explicit 0644 mode downloaded normally. Exact downloader UID/GID is unknown.

**Do not install this build on a shared or untrusted NAS.** Any local process
or user able to traverse /tmp can read the Guest account token from the
0644 handoff jar and may reuse it. The cached session file and directory
remain 0600/0700, but the same token is present in the readable jar. Guest
status, host/path cookie scope, and expiry are not protection against local
credential theft. Never use a personal token. If this risk is not acceptable,
keep v0.2.8 and its per-task opt-in, or use an independent trusted client.

## Upgrade and use

1. Let all v0.2.8 tasks finish, including any pending/paused/resumable tasks.
   Do not replace the module or clean cookies during an active transfer.
2. If no v0.2.8 tasks will resume, run its cleanup URL
   `https://gofile.io/d/DSProbe8?ds_cleanup=1` before removing that module.
   This removes only its own handoff jars, not any engine copies or account.
3. Remove v0.2.8. Import `gofile-guest-v0.3.0-compat0644.host` in Download
   Station Settings > File Hosting and enable the explicitly named
   `Gofile.io (Guest DSM6 0644 Compatibility)` module.
4. Paste an ordinary HTTPS public Gofile share URL. No suffix is required.
   Test with a small file you are authorized to download before relying on it.
   Verify file length and contents; a successful preflight does not prove
   that Download Station's independent downloader actually saved those bytes.

Legacy exact query `?ds_cookie=public_guest` still selects 0644. The exact
`?ds_cookie=group_guest` selects 0640 without falling back to 0644; the latter
was not sufficient on the tested NAS. Unknown query parameters fail closed.
The guest protocol and session reuse, HTTPS certificate validation, exact
storage-host cookie scope with path `/`, size validation and bounded Range
preflight are unchanged from v0.2.8. No account creation on access denial or
rate-limit retry loops. Cookie stays 0600 until preflight succeeds. The
module disables parallel downloading in its handoff, as in v0.2.8. Resume
behavior and downloads taking longer than the jar's 24-hour cookie lifetime
are not verified. Nonpublic/password-protected and multi-file shares are
not supported. The underlying browser protocol is unofficial and may change.

## Optional diagnostics and cleanup

`?ds_diag=1` on a real share URL returns a deliberately named HTML diagnostic,
not the actual file; its jar is removed without exposing a credential to the
native downloader. Local-only diagnostic options remain. The old HTTPBingo
external echo probes have been removed from this module.

After ALL v0.3.0 tasks finish or are removed (including queued, paused and
resumable tasks), run `https://gofile.io/d/DSProbe9?ds_cleanup=1`. It returns
an HTML file named `GF030-CLEANUP-REMOVED<n>-SKIPPED<n>.html`. This is an
explicit cleanup of regular single-link files owned by the current module UID
with prefix `gf030_cookie_` only. It does not clean old versions, other files,
engine-created copies or the cached guest session, and does not revoke the
server-side token. Because UID may be shared, cleanup is not per DSM user.
A 24-hour cookie expiry is not proof of server token invalidation. No
background or automatic cleanup is implemented to avoid breaking downloads.

## Verification

Local PHP 8.4 CLI: syntax, mock API and bounded transfer responses, native
filesystem checks, non-root invalid-temp regression. See TEST-RESULTS.txt.
No live Gofile API, embedded PHP 5.6.11 or DSM 6 runtime was exercised in this
build. Its successful compatibility settings are based on the user's v0.2.8
NAS result, not a new end-to-end test. Build with
`tar -czf gofile-guest-v0.3.0-compat0644.host INFO host.php`.
