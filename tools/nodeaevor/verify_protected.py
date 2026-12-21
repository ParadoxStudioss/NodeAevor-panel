#!/usr/bin/env python3
"""Verify historical schema, locked dependency inputs and original license notices."""
import argparse
import hashlib
import json
import re
from pathlib import Path
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[2]

def check(root: Path, manifest: dict, upstream: bool = False, revisions: dict | None = None) -> list[str]:
    errors = []
    paths = manifest['files'] if upstream else list(manifest['protected_paths'])
    expected = {}
    if not upstream and revisions is not None:
        allowed = {'composer.json', 'composer.lock', 'package.json', 'yarn.lock'}
        if revisions.get('schema') != 1 or not isinstance(revisions.get('files'), dict) or set(revisions['files']) != allowed:
            return ['invalid dependency revision receipt']
        for name, revision in revisions['files'].items():
            if not isinstance(revision, dict) or name not in manifest['files'] or revision.get('upstream_sha256') != manifest['files'][name]['sha256'] or not re.fullmatch(r'[0-9a-f]{64}', str(revision.get('candidate_sha256', ''))):
                return [f'{name}: invalid dependency revision digest']
            expected[name] = revision['candidate_sha256']
            if name not in paths:
                paths.append(name)
    if upstream:
        names = subprocess.check_output(['git', 'ls-tree', '-r', '-z', 'upstream'], cwd=root).split(b'\0')
        actual = {entry.split(b'\t', 1)[1].decode(): entry.split(b' ', 1)[0].decode() for entry in names if entry}
        if set(actual) != set(paths):
            errors.append('upstream inventory mismatch')
    for name in paths:
        p = root / name
        if upstream:
            if actual.get(name) != manifest['files'][name]['mode']:
                errors.append(f'{name}: upstream mode mismatch')
            try:
                raw = subprocess.check_output(['git', 'show', 'upstream:' + name], cwd=root, stderr=subprocess.DEVNULL)
            except subprocess.CalledProcessError:
                errors.append(f'{name}: missing upstream blob')
                continue
        else:
            if not p.is_file() or p.is_symlink() or not p.resolve().is_relative_to(root):
                errors.append(f'{name}: missing or unsafe path')
                continue
            raw = p.read_bytes()
        if hashlib.sha256(raw).hexdigest() != expected.get(name, manifest['files'][name]['sha256']):
            errors.append(f'{name}: content differs from imported baseline')
    return errors

def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument('--upstream', action='store_true', help='check every path and mode in the local upstream import branch')
    args = parser.parse_args()
    manifest = json.loads((ROOT / 'docs/nodeaevor/upstream-manifest.json').read_text())
    receipt = ROOT / 'docs/nodeaevor/dependency-revisions.json'
    revisions = json.loads(receipt.read_text()) if receipt.is_file() and not args.upstream else None
    errors = check(ROOT, manifest, args.upstream, revisions)
    if errors:
        print('\n'.join(errors), file=sys.stderr)
        return 1
    count = len(manifest['files'] if args.upstream else manifest['protected_paths'])
    print(f'{manifest["product"]}: {count} baseline paths verified' + ('; four exact dependency revision digests verified' if revisions else ''))
    return 0

if __name__ == '__main__':
    sys.exit(main())
