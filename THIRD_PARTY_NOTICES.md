# Third-party notices

## Gofile protocol research reference

- Project: [martadams89/gofile-dl](https://github.com/martadams89/gofile-dl)
- License source: [LICENSE](https://github.com/martadams89/gofile-dl/blob/main/LICENSE), retrieved 2026-12-05.
- Scope: The Gofile module's guest protocol research used community observations, including this project. The current source tree does not vendor its Python package or install it as a dependency. The notice below is retained for attribution and preservation of the upstream license; it is not a claim that the entire upstream implementation was incorporated, nor a completed source-provenance audit.

The upstream license is reproduced below.

---

MIT License

Copyright (c) 2024 ray.yukawai

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.

## 1fichier protocol observations and public trust anchor

- The module ports this repository's independently implemented R8 diagnostic at commit `bf98bbfa61baec22e9ae8f256fbc9c67037b1ca7`. Research references: [Synology File Hosting Module Developer Guide](https://global.download.synology.com/download/Document/Software/DeveloperGuide/Package/DownloadStation/All/enu/Developer_Guide_to_File_Hosting_Module.pdf), [Gizmo091 historical 3.2.10](https://github.com/Gizmo091/synology_1fichier_hosting/tree/3.2.10), and [JDownloader 1fichier support notes](https://support.jdownloader.org/en/knowledgebase/article/plugins-1fichiercom-settings-and-troubleshooting). These are protocol observations, not incorporated third-party program code or dependencies.
- GlobalSign Root R46: public X.509 trust-anchor data, preserved from R8. DER SHA-256 `4fa3126d8d3a11d1c4855a4f807cbad6cf919d3a5a88b03bea2c6372d93c40c9`; PEM including final LF SHA-256 `dcc1a6246e13880ca5b73ef547e082dd0401e4d8837b6d211be82f7be791ac65`. Source and fingerprint research: [R2 evidence](https://github.com/hwakeyeTW/DownloadStation-Plugins/blob/bf98bbfa61baec22e9ae8f256fbc9c67037b1ca7/docs/research/1fichier-r2-tls.md), [GlobalSign root certificates](https://support.globalsign.com/ca-certificates/root-certificates/globalsign-root-certificates). The certificate is public certificate data, not a private key, and is not relicensed under the repository's MIT license. The alternate verified trust path is limited to the initial share GET after certificate error 60 before HTTP; no system trust modification.
- Third-party service marks, content and access rules remain their respective owners' rights. No external packages or SDKs are installed.
