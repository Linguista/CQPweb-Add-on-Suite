#!/usr/bin/env python3
# VERSION 1.2.0
"""
cqpweb-add-on-suite-build-core.py: builds the package's copies of CQPweb's own files for one
CQPweb Subversion revision, from a clean copy of that revision.

For the revision given, it writes core/<revision>/ in the package:
  files/<path>       every CQPweb file the package changes: CQPweb's original, plus the
                     package's change (patches/<name>.diff), plus any fix of a CQPweb bug
                     for this revision (fixes/<revision>/<name>.diff); also CQPweb's
                     unchanged original of every file in restored-files.txt (a file an
                     earlier version of the package replaced and this one no longer
                     changes), so that installing this version puts the original back
  originals.sha256   the checksums of CQPweb's originals of those files
  fingerprint.sha256 the checksums of every file of that CQPweb revision, which the
                     installer uses to tell which revision a server runs
  REVISION           the revision and CQPweb's version number, separated by a tab

Run it once for each CQPweb revision the package supports. It acts by default;
--dry-run only shows what it would do. Linux, macOS and Windows (needs the patch program).
"""

import argparse
import hashlib
import os
import re
import shutil
import subprocess
import sys
import tempfile

VERSION = '1.2.0'
PACKAGE_ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
SKIP_DIRS = {'.svn', '.git'}
SKIP_FILES = {'lib/config.inc.php', 'lib/config.php'}


def sha256(path):
    h = hashlib.sha256()
    with open(path, 'rb') as f:
        for chunk in iter(lambda: f.read(1 << 20), b''):
            h.update(chunk)
    return h.hexdigest()


def diff_target(diff_path):
    """The CQPweb path a diff changes, from its +++ line."""
    with open(diff_path, encoding='utf-8') as f:
        for line in f:
            if line.startswith('+++ '):
                path = line[4:].split('\t')[0].strip()
                return re.sub(r'^b/', '', path)
    sys.exit(f'{diff_path} has no +++ line.')


def cqpweb_version(root):
    with open(os.path.join(root, 'lib', 'environment.php'), encoding='utf-8', errors='replace') as f:
        m = re.search(r"CQPWEB_VERSION\s*=\s*'([^']+)'", f.read())
    if not m:
        sys.exit(f'{root} does not look like a CQPweb folder (no CQPWEB_VERSION in lib/environment.php).')
    return m.group(1)


def all_files(root):
    out = []
    for d, dirs, files in os.walk(root):
        dirs[:] = sorted(x for x in dirs if x not in SKIP_DIRS)
        for f in sorted(files):
            rel = os.path.relpath(os.path.join(d, f), root).replace(os.sep, '/')
            if rel not in SKIP_FILES:
                out.append(rel)
    return out


def apply(diff, target):
    r = subprocess.run(['patch', '--quiet', '--forward', '--no-backup-if-mismatch', target, diff],
                       capture_output=True, text=True)
    if r.returncode != 0:
        sys.exit(f'{diff} does not apply to {target}:\n{r.stdout}{r.stderr}')


def restored_files():
    """The paths in restored-files.txt: files an earlier version replaced that this version leaves as CQPweb's."""
    path = os.path.join(PACKAGE_ROOT, 'restored-files.txt')
    if not os.path.isfile(path):
        return []
    with open(path, encoding='utf-8') as f:
        return [line.strip() for line in f if line.strip() and not line.startswith('#')]


def main():
    p = argparse.ArgumentParser(description='Build core/<revision>/ for one CQPweb revision.')
    p.add_argument('--version', action='version', version=f'%(prog)s {VERSION}')
    p.add_argument('--cqpweb', required=True, help='a clean copy of the CQPweb revision (svn export)')
    p.add_argument('--revision', required=True, help='the Subversion revision, written r1935')
    p.add_argument('--dry-run', action='store_true', help='show what would be done, change nothing')
    a = p.parse_args()
    if not re.fullmatch(r'r\d+', a.revision):
        sys.exit('--revision is written like r1935.')
    if shutil.which('patch') is None:
        sys.exit('The patch program was not found on the PATH.')
    src = os.path.abspath(a.cqpweb)
    ver = cqpweb_version(src)

    changes = {}
    for d in (os.path.join(PACKAGE_ROOT, 'patches'), os.path.join(PACKAGE_ROOT, 'fixes', a.revision)):
        if not os.path.isdir(d):
            continue
        for name in sorted(os.listdir(d)):
            if name.endswith('.diff'):
                diff = os.path.join(d, name)
                changes.setdefault(diff_target(diff), []).append(diff)
    for rel in restored_files():
        changes.setdefault(rel, [])

    out = os.path.join(PACKAGE_ROOT, 'core', a.revision)
    print(f'CQPWEB   {ver} ({a.revision}) in {src}', flush=True)
    print(f'TARGET   {out}', flush=True)
    with tempfile.TemporaryDirectory() as tmp:
        stage = os.path.join(tmp, a.revision)
        originals = []
        for rel in sorted(changes):
            orig = os.path.join(src, rel)
            if not os.path.isfile(orig):
                sys.exit(f'{rel} is not in {src}.')
            originals.append(f'{sha256(orig)}  {rel}')
            dest = os.path.join(stage, 'files', rel)
            os.makedirs(os.path.dirname(dest), exist_ok=True)
            shutil.copyfile(orig, dest)
            for diff in changes[rel]:
                apply(diff, dest)
                print(f'PATCHED  {os.path.relpath(diff, PACKAGE_ROOT)}', flush=True)
            print(f'FILE     {rel}' if changes[rel] else f'ORIGINAL {rel}', flush=True)
        files = all_files(src)
        with open(os.path.join(stage, 'originals.sha256'), 'w', encoding='utf-8', newline='\n') as f:
            f.write('\n'.join(originals) + '\n')
        with open(os.path.join(stage, 'fingerprint.sha256'), 'w', encoding='utf-8', newline='\n') as f:
            f.write(''.join(f'{sha256(os.path.join(src, rel))}  {rel}\n' for rel in files))
        with open(os.path.join(stage, 'REVISION'), 'w', encoding='utf-8', newline='\n') as f:
            f.write(f'{a.revision}\t{ver}\n')
        print(f'COUNT    {len(changes)} changed files, {len(files)} files in the fingerprint', flush=True)
        if a.dry_run:
            print('DRY RUN  nothing was changed', flush=True)
            return
        if os.path.isdir(out):
            shutil.rmtree(out)
        os.makedirs(os.path.dirname(out), exist_ok=True)
        shutil.copytree(stage, out)
    print(f'DONE     {out}', flush=True)


if __name__ == '__main__':
    main()
