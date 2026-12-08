#!/usr/bin/env python3
"""Static guard for file migrations (issue #444).

Reads drupal/config/sync/migrate_plus.migration.*.yml as text -- no
database, no DDEV -- and fails if any migration whose destination is
`entity:file`:

  1. keeps the D7 file id (a `fid:` key under `process:`). D7's sites each
     had their own file_managed table with overlapping fids; D11 has one.
     Keeping D7 fids is how AV transcripts overwrote Images featured images
     (issue #444). Let D11 assign fids; consumers use migration_lookup.

  2. copies files to the raw D7 `uri`. Each site copies into its own
     directory (public://av/, public://images/, public://texts/, ...), so
     file_copy's default "replace" can only ever overwrite that site's own
     earlier copy. The destination must come from a value named
     `destination_uri`: either a process key in the same file (a
     str_replace whose `replace` is `public://<site>/` -- checked here) or
     a source-plugin property (e.g. D7TextsFile -- not checkable here; the
     after-run check covers actual results).

Rule: docs/adr (per-site D7 ids and file directories). After-run
counterpart: `drush mandala:migration-id-collisions` (mandala_migrations).

Usage: ./scripts/check-migration-file-ids.py   (exit 0 clean, 1 on failure)

The parser relies on Drupal's own export format (2-space indent, one key
per line), which config/sync always has because it is never hand-edited.
"""
import glob
import os
import re
import sys

REPO = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
PATTERN = os.path.join(REPO, 'drupal/config/sync/migrate_plus.migration.*.yml')
SITE_DIR = re.compile(r"^'?public://[a-z0-9_-]+/'?$")


def top_block(lines, key):
    """Lines of a top-level block (`key:` at column 0) until the next one."""
    out, inside = [], False
    for line in lines:
        if re.match(r'^\S', line):
            inside = line.rstrip() == f'{key}:'
            continue
        if inside:
            out.append(line)
    return out


def process_keys(block):
    """Map each process key (2-space indent) to its body lines."""
    keys, cur = {}, None
    for line in block:
        m = re.match(r'^  ([A-Za-z0-9_/@-]+):(.*)$', line)
        if m:
            cur = m.group(1)
            keys[cur] = [m.group(2).strip()]
        elif cur:
            keys[cur].append(line)
    return keys


def check(path):
    problems = []
    lines = open(path, encoding='utf-8').read().splitlines()
    dest = top_block(lines, 'destination')
    if not any(re.match(r"^\s+plugin:\s*'?entity:file'?\s*$", l) for l in dest):
        return None
    keys = process_keys(top_block(lines, 'process'))
    if 'fid' in keys:
        problems.append('keeps the D7 file id (`fid:` under process) -- let D11 assign fids')
    uri = keys.get('uri')
    if uri is None:
        problems.append('no `uri` process key found -- cannot check file_copy destination')
    elif not any('file_copy' in l for l in uri):
        problems.append('`uri` does not use file_copy -- check the destination by hand')
    else:
        body = '\n'.join(uri)
        if 'destination_uri' not in body:
            problems.append('file_copy destination is not `destination_uri` -- copy into a per-site directory, not the raw D7 uri')
    if 'destination_uri' in keys:
        body = keys['destination_uri']
        rep = [l.split(':', 1)[1].strip() for l in body if re.match(r'^\s+replace:', l)]
        if not rep or not SITE_DIR.match(rep[0]):
            problems.append(f'destination_uri does not map into public://<site>/ (replace: {rep[0] if rep else "missing"})')
    return problems


def main():
    files = sorted(glob.glob(PATTERN))
    if not files:
        print(f'FAIL: no migrations found at {PATTERN}')
        return 1
    failed, checked = False, 0
    for path in files:
        res = check(path)
        if res is None:
            continue
        checked += 1
        name = os.path.basename(path)
        for p in res:
            print(f'FAIL: {name}: {p}')
            failed = True
    if not failed:
        print(f'PASS: {checked} file migration(s) keep no D7 fid and copy into a per-site directory')
    return 1 if failed else 0


if __name__ == '__main__':
    sys.exit(main())
