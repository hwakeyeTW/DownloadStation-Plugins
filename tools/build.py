"""Build a standalone Synology .host package; standard library only."""
import argparse
import gzip
import hashlib
import io
import json
from pathlib import Path
import re
import tarfile

ROOT = Path(__file__).resolve().parent.parent


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('provider', help='Directory name under plugins/')
    args = parser.parse_args()
    if not re.fullmatch(r'[a-z0-9][a-z0-9_-]*', args.provider):
        parser.error('Invalid provider name')
    src = ROOT / 'plugins' / args.provider
    names = ('INFO', 'host.php')
    if src.is_symlink() or not all((src / n).is_file() and not (src / n).is_symlink() for n in names):
        parser.error('Provider is not a complete standalone .host module')
    contents = {n: (src / n).read_bytes() for n in names}
    try:
        info = json.loads(contents['INFO'].decode('utf-8'))
    except (ValueError, UnicodeError) as exc:
        parser.error('Invalid INFO JSON: {}'.format(exc))
    required = ('name', 'hostprefix', 'displayname', 'version', 'authentication', 'module', 'class')
    if not isinstance(info, dict) or any(not isinstance(info.get(k), str) or not info[k] for k in required):
        parser.error('Missing required INFO fields')
    if info['name'] != args.provider or info['module'] != 'host.php':
        parser.error('INFO does not match provider and host.php')
    outdir = ROOT / 'dist'
    outdir.mkdir(exist_ok=True)
    out = outdir / (args.provider + '.host')
    # Fixed metadata makes repeated local builds deterministic. Source bytes are unchanged.
    data = io.BytesIO()
    with gzip.GzipFile(filename='', mode='wb', fileobj=data, mtime=0) as gz:
        with tarfile.open(fileobj=gz, mode='w', format=tarfile.USTAR_FORMAT) as tar:
            for name in names:
                entry = tarfile.TarInfo(name)
                entry.size = len(contents[name])
                entry.mode = 0o644
                entry.mtime = 0
                tar.addfile(entry, io.BytesIO(contents[name]))
    package = data.getvalue()
    with tarfile.open(fileobj=io.BytesIO(package), mode='r:gz') as tar:
        if tar.getnames() != list(names) or any(tar.extractfile(n).read() != contents[n] for n in names):
            raise RuntimeError('Archive member verification failed')
    out.write_bytes(package)
    print('{} (version {})'.format(out.relative_to(ROOT), info['version']))
    print('SHA-256: {}'.format(hashlib.sha256(package).hexdigest()))


if __name__ == '__main__':
    main()
