#!/usr/bin/env python3
# VERSION 1.2.0
"""
cqpweb-add-on-suite-install.py: installs, upgrades or removes cqpweb-add-on-suite on a CQPweb 3.3.19
or 3.3.20 server.

What it does, in order (each step prints one line per file or folder):
  1. Finds which CQPweb revision the CQPweb folder holds, by comparing every CQPweb file
     with the checksums of each supported revision (core/<revision>/fingerprint.sha256),
     and stops if it is not one the package was built for. Then checks that the files the
     package replaces are CQPweb's own originals of that revision, or the files of this or
     an earlier version of this package (previous-versions.sha256), for an upgrade.
  2. Backs up every file it will replace into one archive in the backup folder; the archive
     records the CQPweb revision, so --uninstall restores only originals of the revision
     the server runs now.
  3. Copies the package's files into the CQPweb folder, with the owner and group of the
     CQPweb files already there.
  4. Creates the data folder (settings, fonts, user pages) owned by the web server's user,
     copies in the fonts and the two CQP syntax tutorials (never over existing files),
     and writes lib/cqpweb-add-on-suite/local-config.php when folders other than the defaults
     are chosen.
  5. Builds the font list (cp-fonts.css) and checks the syntax of every installed PHP file,
     and of the site's own lib/cqpweb-add-on-suite/local-hooks.php if there is one. That file is
     never written, replaced or removed. On the revisions where the package fixes how CQPweb
     chooses a collation, it then has CQPweb choose its preferred collations again (CQPweb's
     own register_all_best_sql_collations, the "Update all preferred collations" button, through
     lib/cqpweb-add-on-suite/tools-refresh-collations.php), so
     that new corpora get the fixed choice at once.

Apart from that step, it never touches the database, CQPweb's configuration file, the web server's settings,
the mail system, or any firewall or intrusion-prevention software.

Run as root. It acts by default; --dry-run only shows what it would do.
Linux only (CQPweb runs only on Unix-like systems).
"""

import argparse
import datetime
import grp
import hashlib
import io
import json
import os
import pwd
import re
import shutil
import subprocess
import sys
import tarfile

VERSION = '1.2.0'
PACKAGE = 'cqpweb-add-on-suite'
DEFAULT_ROOT = '/var/www/html/cqpweb'
DEFAULT_DATA = '/usr/local/share/cqpweb/cqpweb-add-on-suite'
DEFAULT_BACKUPS = '/var/backups/cqpweb-add-on-suite'
HERE = os.path.dirname(os.path.abspath(__file__))
# the package's former name: a site installed under it is moved to the new names by the installer
OLD_PACKAGE = 'cqpweb-new-ui'
OLD_DATA = '/usr/local/share/cqpweb/cqpweb-new-ui'
OLD_BACKUPS = '/var/backups/cqpweb-new-ui'
SITE_FILES = ('local-hooks.php', 'local-config.php')
# --uninstall keeps the folders chosen at installation here, in the backup folder, for the next installation
SAVED_CONFIG = 'local-config.php.saved'


def say(tag, text):
    print(f'{tag:<9}{text}', flush=True)


def sha256(path):
    h = hashlib.sha256()
    with open(path, 'rb') as f:
        for chunk in iter(lambda: f.read(1 << 20), b''):
            h.update(chunk)
    return h.hexdigest()


def read_sums(path):
    out = {}
    with open(path, encoding='utf-8') as f:
        for line in f:
            line = line.rstrip('\n')
            if line:
                digest, name = line.split(None, 1)
                out[name.lstrip('*')] = digest
    return out


def read_previous():
    """Checksums of the files of earlier versions: {path: {sha256: version}}."""
    out = {}
    path = os.path.join(HERE, 'previous-versions.sha256')
    if not os.path.exists(path):
        return out
    with open(path, encoding='utf-8') as f:
        for line in f:
            line = line.rstrip('\n')
            if not line or line.startswith('#'):
                continue
            digest, name, version = line.split('  ')
            out.setdefault(name, {})[digest] = version
    return out


def supported_revisions():
    """{revision: CQPweb version} for every core/<revision>/ in the package."""
    out = {}
    base = os.path.join(HERE, 'core')
    for rev in sorted(os.listdir(base)):
        path = os.path.join(base, rev, 'REVISION')
        if os.path.isfile(path):
            with open(path, encoding='utf-8') as f:
                r, v = f.read().strip().split('\t')
            out[r] = v
    return out


def revision_label(rev, revs):
    return f'CQPweb {revs[rev]} ({rev})'


def identify_revision(root, revs):
    """The supported revision whose files match the CQPweb folder best.
    Returns (revision or None, {revision: (matching, compared, differing paths)})."""
    ver = cqpweb_version(root)
    scores = {}
    for rev in revs:
        if revs[rev] != ver:
            continue
        print_ = read_sums(os.path.join(HERE, 'core', rev, 'fingerprint.sha256'))
        changed = set(read_sums(os.path.join(HERE, 'core', rev, 'originals.sha256')))
        same, compared, differ = 0, 0, []
        for rel, digest in print_.items():
            if rel in changed:
                continue
            target = os.path.join(root, rel)
            if not os.path.isfile(target):
                continue
            compared += 1
            if sha256(target) == digest:
                same += 1
            else:
                differ.append(rel)
        scores[rev] = (same, compared, differ)
    if not scores:
        return None, scores
    best = max(scores, key=lambda r: scores[r][0])
    if [r for r in scores if scores[r][0] == scores[best][0]] != [best]:
        return None, scores
    return best, scores


def package_files(rev):
    """{path relative to the CQPweb root: path of the package's copy}, for one CQPweb revision:
    every file of overlay/, plus the package's copies of CQPweb's own files for that revision."""
    out = {}
    for base in (os.path.join(HERE, 'overlay'), os.path.join(HERE, 'core', rev, 'files')):
        for d, dirs, fs in os.walk(base):
            dirs.sort()
            for f in sorted(fs):
                full = os.path.join(d, f)
                out[os.path.relpath(full, base)] = full
    return dict(sorted(out.items()))


def detect_web_user(wanted):
    if wanted:
        pwd.getpwnam(wanted)
        return wanted
    for name in ('www-data', 'apache', 'http', 'nginx', 'wwwrun'):
        try:
            pwd.getpwnam(name)
            return name
        except KeyError:
            pass
    sys.exit('Could not find the web server\'s user (tried www-data, apache, http, nginx, wwwrun). Give it with --web-user.')


def cqpweb_version(root):
    env = os.path.join(root, 'lib', 'environment.php')
    if not os.path.isfile(env):
        return None
    with open(env, encoding='utf-8', errors='replace') as f:
        m = re.search(r"CQPWEB_VERSION\s*=\s*'([^']+)'", f.read())
    return m.group(1) if m else None


def run_as(user, cmd, cwd=None):
    if shutil.which('runuser'):
        return subprocess.run(['runuser', '-u', user, '--'] + cmd, capture_output=True, text=True, cwd=cwd)
    return subprocess.run(['su', '-s', '/bin/sh', user, '-c', ' '.join(cmd)], capture_output=True, text=True, cwd=cwd)


def php_quote(s):
    return "'" + s.replace('\\', '\\\\').replace("'", "\\'") + "'"


def find_revision(root, ver, revs, accept_differences):
    """Say which supported CQPweb revision the folder holds, or stop."""
    supported = ', '.join(revision_label(r, revs) for r in revs)
    if ver not in revs.values():
        sys.exit(f'This server has CQPweb {ver}. This package supports {supported}. Nothing was changed.')
    rev, scores = identify_revision(root, revs)
    for r, (same, compared, differ) in sorted(scores.items()):
        say('COMPARE', f'{revision_label(r, revs)}: {same} of {compared} CQPweb files match')
    if rev is None:
        sys.exit(f'Could not tell which revision of CQPweb {ver} this folder holds. This package supports {supported}. '
                 'Nothing was changed.')
    same, compared, differ = scores[rev]
    for rel in differ:
        say('DIFFERS', rel)
    if differ and not accept_differences:
        sys.exit(f'{len(differ)} CQPweb file(s) (listed above) differ from {revision_label(rev, revs)}, the closest '
                 f'revision this package supports ({supported}). Either they hold changes of your own, or the server '
                 'runs another revision, and then installing would put files of the wrong revision in place. '
                 'Nothing was changed. If they are your own changes, run again with --accept-modified.')
    say('CQPWEB', f'{revision_label(rev, revs)} in {root}')
    return rev


def backup_revision(tar, manifest, revs):
    """The CQPweb revision a backup was made on. Backups that do not record it (made by versions that did not):
    the revision is then the one whose originals match the files in the backup."""
    if manifest.get('cqpweb_revision'):
        return manifest['cqpweb_revision']
    digests = {}
    for member in tar.getmembers():
        if member.isfile() and member.name.startswith('files/'):
            digests[member.name[len('files/'):]] = hashlib.sha256(tar.extractfile(member).read()).hexdigest()
    best, best_n = None, 0
    for rev in revs:
        originals = read_sums(os.path.join(HERE, 'core', rev, 'originals.sha256'))
        n = sum(1 for rel in digests if originals.get(rel) == digests[rel])
        if n > best_n:
            best, best_n = rev, n
    return best


def old_package_files(root):
    """The files of a version installed under the package's former name, except the site's own two files."""
    out = []
    for rel in (f'adm/{OLD_PACKAGE}-act.php', f'{OLD_PACKAGE}-asset.php'):
        if os.path.isfile(os.path.join(root, rel)):
            out.append(rel)
    for top in ('lib', 'css'):
        base = os.path.join(root, top, OLD_PACKAGE)
        for d, dirs, fs in os.walk(base):
            for f in fs:
                rel = os.path.relpath(os.path.join(d, f), root).replace(os.sep, '/')
                if not (top == 'lib' and f in SITE_FILES and d == base):
                    out.append(rel)
    return sorted(out)


def backup_archives(backup_dir):
    """Every backup in the backup folder (and, for the default folder, in the former name's), oldest first."""
    dirs = [backup_dir] + ([OLD_BACKUPS] if os.path.realpath(backup_dir) == DEFAULT_BACKUPS else [])
    found = []
    for d in dirs:
        if not os.path.isdir(d):
            continue
        for f in os.listdir(d):
            m = re.fullmatch(rf'(?:{re.escape(PACKAGE)}|{re.escape(OLD_PACKAGE)})-backup-(\d{{8}}-\d{{6}})\.tar\.gz', f)
            if m:
                found.append((m.group(1), os.path.join(d, f)))
    return [path for stamp, path in sorted(found)]


def config_settings(path):
    """The settings (CP_DATA_DIR, CP_FONT_ROOT, ...) in a local-config.php written by the installer, as a dict."""
    if not os.path.isfile(path):
        return {}
    with open(path, encoding='utf-8') as f:
        text = f.read()
    out = {}
    for k, v in re.findall(r"define\('(CP_[A-Z_]+)',\s*'((?:[^'\\]|\\.)*)'\)", text):
        out[k] = v.replace("\\'", "'").replace('\\\\', '\\').replace(f'{OLD_PACKAGE}-asset.php', f'{PACKAGE}-asset.php')
    return out

def remove_empty_dirs(root, top_rel):
    """Removes top_rel and its subfolders when they hold no files; says LEFT when something is left."""
    top = os.path.join(root, top_rel)
    if not os.path.isdir(top):
        return
    for d, dirs, fs in os.walk(top, topdown=False):
        if not os.listdir(d):
            os.rmdir(d)
    if os.path.isdir(top):
        say('LEFT', f'{top_rel}/ (holds files that are not the package\'s)')
    else:
        say('REMOVE', f'{top_rel}/')


def install(a):
    root = os.path.realpath(a.cqpweb_root)
    dry = a.dry_run
    if not dry and os.geteuid() != 0:
        sys.exit('Run this as root (sudo), or add --dry-run to only see what it would do.')

    ver = cqpweb_version(root)
    if ver is None:
        sys.exit(f'{root} does not look like a CQPweb folder (no lib/environment.php with CQPWEB_VERSION).')
    revs = supported_revisions()
    rev = find_revision(root, ver, revs, a.accept_modified)
    label = revision_label(rev, revs)

    originals = read_sums(os.path.join(HERE, 'core', rev, 'originals.sha256'))
    source = package_files(rev)
    files = list(source)
    ours = {rel: sha256(source[rel]) for rel in files}
    previous = read_previous()

    # 1. what is there now
    replace, create, same, modified = [], [], [], []
    earlier = {}
    for rel in files:
        target = os.path.join(root, rel)
        if not os.path.exists(target):
            create.append(rel)
            continue
        now = sha256(target)
        if now == ours[rel]:
            same.append(rel)
        elif rel in originals and now == originals[rel]:
            replace.append(rel)
        elif now in previous.get(rel, {}):
            earlier[rel] = previous[rel][now]
            replace.append(rel)
        else:
            modified.append(rel)
            replace.append(rel)
    # a version installed under the package's former name: its files are removed once the new ones are in place
    old_files = old_package_files(root)
    for rel in old_files:
        if not (os.path.exists(os.path.join(root, rel)) and sha256(os.path.join(root, rel)) in previous.get(rel, {})):
            modified.append(rel)
    old_site = [n for n in SITE_FILES if os.path.isfile(os.path.join(root, 'lib', OLD_PACKAGE, n))]
    if old_files or old_site:
        say('RENAME', f'a version installed as {OLD_PACKAGE} was found; its files are replaced by {PACKAGE}\'s')
    for rel in modified:
        say('MODIFIED', rel)
    if modified and not a.accept_modified:
        sys.exit(f'{len(modified)} file(s) differ both from {label} and from this package (listed above). '
                 'They may hold changes of your own. Nothing was changed. To replace them anyway (they are backed up first), '
                 'run again with --accept-modified.')
    for rel in missing_originals(root, originals):
        sys.exit(f'{rel} is missing from the CQPweb folder; this does not look like a complete {label}.')

    # 2. backup
    stamp = datetime.datetime.now().strftime('%Y%m%d-%H%M%S')
    backup = os.path.join(a.backup_dir, f'{PACKAGE}-backup-{stamp}.tar.gz')
    manifest = {'package': PACKAGE, 'version': VERSION, 'cqpweb_root': root, 'date': stamp,
                'cqpweb_revision': rev, 'cqpweb_version': revs[rev],
                'replaced': replace + same, 'created': create,
                'removed_old_package': old_files}
    say('BACKUP', backup)
    if not dry:
        os.makedirs(a.backup_dir, mode=0o700, exist_ok=True)
        with tarfile.open(backup, 'w:gz') as tar:
            for rel in replace + same:
                tar.add(os.path.join(root, rel), arcname=os.path.join('files', rel))
            # the former name's files are kept for reference only: --uninstall never puts them back
            for rel in old_files + [f'lib/{OLD_PACKAGE}/{n}' for n in old_site]:
                tar.add(os.path.join(root, rel), arcname=os.path.join('old-package', rel))
            data = json.dumps(manifest, indent=1).encode('utf-8')
            info = tarfile.TarInfo('manifest.json')
            info.size = len(data)
            info.mtime = int(datetime.datetime.now().timestamp())
            tar.addfile(info, io.BytesIO(data))
        os.chmod(backup, 0o600)

    # 3. copy, with the owner and group of CQPweb's own files
    ref = os.stat(os.path.join(root, 'lib', 'environment.php'))
    for rel in files:
        target = os.path.join(root, rel)
        tag = 'SAME' if rel in same else ('UPDATE' if rel in earlier else ('REPLACE' if rel in replace else 'NEW'))
        say(tag, f'{rel} (from {earlier[rel]})' if rel in earlier else rel)
        if dry or rel in same:
            continue
        d = os.path.dirname(target)
        if not os.path.isdir(d):
            os.makedirs(d, mode=0o755, exist_ok=True)
            os.chown(d, ref.st_uid, ref.st_gid)
        shutil.copyfile(source[rel], target)
        os.chmod(target, 0o644)
        os.chown(target, ref.st_uid, ref.st_gid)

    # the folders chosen at an earlier installation (its local-config.php, under either name) stand,
    # unless an option given now says otherwise
    cfg = config_settings(os.path.join(root, 'lib', PACKAGE, 'local-config.php')) or \
        config_settings(os.path.join(root, 'lib', OLD_PACKAGE, 'local-config.php'))
    saved = os.path.join(a.backup_dir, SAVED_CONFIG)
    if not cfg and os.path.isfile(saved):
        cfg = config_settings(saved)
        if cfg:
            say('SETTING', f'the folders chosen at the last installation, kept by --uninstall in {saved}')
    font_dir = a.font_dir or cfg.get('CP_FONT_ROOT')
    font_url = a.font_url or cfg.get('CP_FONT_URL')
    pages_dir = a.pages_dir or cfg.get('CP_TUTORIAL_DIR')
    pages_url = a.pages_url or cfg.get('CP_PAGES_URL')
    news_file = a.news_file or cfg.get('CP_NEWS_FILE')

    # 3b. the former name: the site's own files move, the old package files go, and so do the old backups
    data = a.data_dir
    move_data = False
    if data == DEFAULT_DATA:
        custom = cfg.get('CP_DATA_DIR')
        if custom and os.path.realpath(custom) not in (OLD_DATA, DEFAULT_DATA):
            data = custom
            say('DATA', f'{data} (the folder chosen at an earlier installation)')
        elif os.path.isdir(OLD_DATA) and not os.path.exists(DEFAULT_DATA):
            move_data = True
    for n in old_site:
        src = os.path.join(root, 'lib', OLD_PACKAGE, n)
        dst = os.path.join(root, 'lib', PACKAGE, n)
        if os.path.exists(dst):
            say('LEFT', f'lib/{OLD_PACKAGE}/{n} (lib/{PACKAGE}/{n} already exists)')
            continue
        say('MOVE', f'lib/{OLD_PACKAGE}/{n} to lib/{PACKAGE}/{n}')
        if not dry:
            with open(src, encoding='utf-8') as f:
                text = f.read()
            if n == 'local-config.php':
                text = text.replace(f'{OLD_PACKAGE}-asset.php', f'{PACKAGE}-asset.php').replace(OLD_PACKAGE, PACKAGE)
            st = os.stat(src)
            with open(dst, 'w', encoding='utf-8') as f:
                f.write(text)
            os.chown(dst, st.st_uid, st.st_gid)
            os.chmod(dst, st.st_mode & 0o777)
            os.unlink(src)
    for rel in old_files:
        say('REMOVE', rel)
        if not dry:
            os.unlink(os.path.join(root, rel))
    if (old_files or old_site) and not dry:
        for top in (f'lib/{OLD_PACKAGE}', f'css/{OLD_PACKAGE}'):
            remove_empty_dirs(root, top)
    if move_data:
        say('MOVE', f'{OLD_DATA} to {DEFAULT_DATA}')
        if not dry:
            os.rename(OLD_DATA, DEFAULT_DATA)
    if os.path.realpath(a.backup_dir) == DEFAULT_BACKUPS and os.path.isdir(OLD_BACKUPS):
        for f in sorted(os.listdir(OLD_BACKUPS)):
            if f.startswith(f'{OLD_PACKAGE}-backup-') and f.endswith('.tar.gz'):
                say('MOVE', f'{os.path.join(OLD_BACKUPS, f)} to {a.backup_dir}/')
                if not dry:
                    shutil.move(os.path.join(OLD_BACKUPS, f), os.path.join(a.backup_dir, f))
        if not dry and not os.listdir(OLD_BACKUPS):
            os.rmdir(OLD_BACKUPS)
            say('REMOVE', f'{OLD_BACKUPS}/')

    # 4. data folder
    web_user = detect_web_user(a.web_user)
    pw = pwd.getpwnam(web_user)
    fonts = font_dir or os.path.join(data, 'fonts')
    pages = pages_dir or os.path.join(data, 'pages')
    for k, v in (('CP_FONT_ROOT', font_dir), ('CP_FONT_URL', font_url), ('CP_TUTORIAL_DIR', pages_dir),
                 ('CP_PAGES_URL', pages_url), ('CP_NEWS_FILE', news_file)):
        if v and v == cfg.get(k) and not getattr(a, {'CP_FONT_ROOT': 'font_dir', 'CP_FONT_URL': 'font_url',
                'CP_TUTORIAL_DIR': 'pages_dir', 'CP_PAGES_URL': 'pages_url', 'CP_NEWS_FILE': 'news_file'}[k]):
            say('SETTING', f'{k} {v} (chosen at an earlier installation)')
    for d in (data, os.path.join(data, 'brand'), fonts, os.path.join(fonts, 'google'), pages):
        if os.path.isdir(d):
            # an existing folder keeps its owner and permissions
            say('KEPT', d)
            continue
        say('FOLDER', d)
        if not dry:
            os.makedirs(d, exist_ok=True)
            os.chown(d, pw.pw_uid, pw.pw_gid)
            os.chmod(d, 0o2775)
    src_google = os.path.join(HERE, 'fonts', 'google')
    for fam in sorted(os.listdir(src_google)):
        dest = os.path.join(fonts, 'google', fam)
        if os.path.exists(dest):
            say('KEPT', dest)
            continue
        say('FONT', dest)
        if not dry:
            shutil.copytree(os.path.join(src_google, fam), dest)
            for d, dirs, fs in os.walk(dest):
                os.chown(d, pw.pw_uid, pw.pw_gid)
                for f in fs:
                    os.chown(os.path.join(d, f), pw.pw_uid, pw.pw_gid)
                    os.chmod(os.path.join(d, f), 0o664)
    for page in sorted(os.listdir(os.path.join(HERE, 'userpages'))):
        dest = os.path.join(pages, page)
        if os.path.exists(dest):
            say('KEPT', dest)
            continue
        say('PAGE', dest)
        if not dry:
            shutil.copyfile(os.path.join(HERE, 'userpages', page), dest)
            os.chown(dest, pw.pw_uid, pw.pw_gid)
            os.chmod(dest, 0o664)

    # local-config.php: only when something differs from the defaults
    lc = os.path.join(root, 'lib', PACKAGE, 'local-config.php')
    settings = []
    if os.path.realpath(data) != DEFAULT_DATA:
        settings.append(('CP_DATA_DIR', data))
    if font_dir:
        settings.append(('CP_FONT_ROOT', fonts))
    if font_url:
        settings.append(('CP_FONT_URL', font_url))
    if pages_dir:
        settings.append(('CP_TUTORIAL_DIR', pages))
    if pages_url:
        settings.append(('CP_PAGES_URL', pages_url))
    if news_file:
        settings.append(('CP_NEWS_FILE', news_file))
    if settings:
        say('CONFIG', lc)
        body = ('<?php\n/* cqpweb-add-on-suite: folders chosen at installation (written by cqpweb-add-on-suite-install.py). */\n'
                + ''.join(f"define('{k}', {php_quote(v)});\n" for k, v in settings))
        if not dry:
            with open(lc, 'w', encoding='utf-8') as f:
                f.write(body)
            os.chmod(lc, 0o644)
            os.chown(lc, ref.st_uid, ref.st_gid)
    elif os.path.exists(lc):
        say('KEPT', lc)

    hooks = os.path.join(root, 'lib', PACKAGE, 'local-hooks.php')
    if os.path.exists(hooks):
        say('KEPT', f'{hooks} (the site\'s own code)')

    # 5. font list and syntax check
    if dry:
        say('DRY RUN', 'nothing was changed')
        return
    tool = os.path.join(root, 'lib', PACKAGE, 'tools-rebuild-fonts.php')
    if shutil.which('php'):
        r = run_as(web_user, ['php', tool])
        say('FONTS', (r.stdout or r.stderr).strip())
        bad = 0
        for rel in files:
            if rel.endswith('.php'):
                r = subprocess.run(['php', '-l', os.path.join(root, rel)], capture_output=True, text=True)
                if r.returncode != 0:
                    bad += 1
                    say('PHP ERR', f'{rel}: {r.stdout.strip()} {r.stderr.strip()}')
        say('PHP', f'{len([f for f in files if f.endswith(".php")]) - bad} files checked, {bad} with errors')
        if os.path.exists(hooks):
            r = subprocess.run(['php', '-l', hooks], capture_output=True, text=True)
            say('PHP' if r.returncode == 0 else 'PHP ERR', f'{hooks}: ' + (r.stdout.strip() or r.stderr.strip()))
    else:
        say('NOTE', f'php was not found on the PATH: run as the web server\'s user: php {tool}')
    # CQPweb stored its preferred collations at setup, with the choice this package fixes; choose again
    if 'lib/sql-lib.php' in files and shutil.which('php'):
        tool_c = os.path.join(root, 'lib', PACKAGE, 'tools-refresh-collations.php')
        r = run_as(web_user, ['php', tool_c])
        lines = [l.strip() for l in (r.stdout + r.stderr).split('\n') if l.strip()]
        if r.returncode == 0 and lines and lines[0].startswith('preferred collations:'):
            say('COLLATE', 'CQPweb chose its preferred collations again (as Admin control panel > System settings > '
                'Update all preferred collations does): ' + lines[0][len('preferred collations:'):].strip())
            for l in lines[1:]:
                say('COLLATE', l)
            if len(lines) > 1:
                say('NOTE', f'the corpora above were set up with another collation, or their frequency tables are missing; '
                    f'to fix them, run as the web server\'s user: php {tool_c} --fix-corpora')
        else:
            say('NOTE', f'CQPweb could not choose its preferred collations again ({" ".join(lines)}); click Update all '
                'preferred collations under Admin control panel > System settings')
    say('DONE', f'{len(create)} new, {len(replace)} replaced, {len(same)} already installed. Backup: {backup}')
    say('NEXT', 'Log in to CQPweb as an administrator: Admin control panel > Personalization, then Backend system > E-mail.')


def missing_originals(root, originals):
    return [rel for rel in originals if not os.path.exists(os.path.join(root, rel))]


def original_from_backups(backups, rel, digest):
    """CQPweb's original of rel from the first of these backups that holds it with CQPweb's checksum, or None."""
    for path in backups:
        with tarfile.open(path, 'r:gz') as tar:
            try:
                member = tar.getmember('files/' + rel)
            except KeyError:
                continue
            data = tar.extractfile(member).read()
            if hashlib.sha256(data).hexdigest() == digest:
                return data
    return None


def svn_original(root, rel, digest, dry):
    """CQPweb's original of rel from the Subversion working copy CQPweb is in (svn cat of the checked-out
    revision), when it has CQPweb's checksum; None when CQPweb is not a working copy or svn is missing."""
    if not os.path.isdir(os.path.join(root, '.svn')) or not shutil.which('svn'):
        return None
    r = subprocess.run(['svn', 'cat', '-r', 'BASE', os.path.join(root, rel)], capture_output=True)
    if r.returncode != 0 or hashlib.sha256(r.stdout).hexdigest() != digest:
        return None
    return r.stdout


def uninstall(a):
    root = os.path.realpath(a.cqpweb_root)
    dry = a.dry_run
    if not dry and os.geteuid() != 0:
        sys.exit('Run this as root (sudo), or add --dry-run to only see what it would do.')
    revs = supported_revisions()
    ver = cqpweb_version(root)
    if ver is None:
        sys.exit(f'{root} does not look like a CQPweb folder (no lib/environment.php with CQPWEB_VERSION).')
    rev = find_revision(root, ver, revs, True)
    # only a backup made on the revision the server runs now holds the right originals;
    # of those, the oldest holds CQPweb's own files, later ones may hold this package's
    if a.backup:
        cands = [os.path.abspath(a.backup)]
    else:
        cands = backup_archives(a.backup_dir)
        if not cands:
            sys.exit(f'No backup found in {a.backup_dir}. Give one with --backup.')
    backup = None
    same_rev = []
    for cand in cands:
        with tarfile.open(cand, 'r:gz') as tar:
            manifest = json.load(tar.extractfile('manifest.json'))
            made_on = backup_revision(tar, manifest, revs)
        if os.path.realpath(manifest['cqpweb_root']) != root:
            say('SKIP', f'{cand} (made for {manifest["cqpweb_root"]})')
        elif made_on != rev:
            say('SKIP', f'{cand} (made on ' + (revision_label(made_on, revs) if made_on in revs else 'another CQPweb revision') + ')')
        else:
            same_rev.append(cand)
    backup = same_rev[0] if same_rev else None
    if backup is None:
        sys.exit(f'No backup made on {revision_label(rev, revs)} for {root}. Nothing was changed.')
    say('BACKUP', backup)
    with tarfile.open(backup, 'r:gz') as tar:
        manifest = json.load(tar.extractfile('manifest.json'))
        ours = {rel: sha256(path) for rel, path in package_files(rev).items()}
        previous = read_previous()
        restored = set()
        originals = read_sums(os.path.join(HERE, 'core', rev, 'originals.sha256'))
        for member in tar.getmembers():
            if not member.name.startswith('files/') or not member.isfile():
                continue
            rel = member.name[len('files/'):]
            restored.add(rel)
            target = os.path.join(root, rel)
            data = tar.extractfile(member).read()
            if rel in originals and hashlib.sha256(data).hexdigest() != originals[rel]:
                # the backup holds another program's copy of a CQPweb file (one installed before this package,
                # such as an earlier add-on): CQPweb's own file is put back instead, never that copy
                own = original_from_backups(same_rev[1:], rel, originals[rel])
                if own is None:
                    own = svn_original(root, rel, originals[rel], dry)
                if own is None:
                    say('LEFT', f'{rel} (the backup holds a copy that is not CQPweb\'s, and CQPweb\'s own is in no backup and not in Subversion)')
                    continue
                say('RESTORE', f'{rel} (CQPweb\'s own; the backup held another program\'s copy)')
                data = own
            else:
                say('RESTORE', rel)
            if not dry:
                st = os.stat(target) if os.path.exists(target) else os.stat(os.path.join(root, 'lib', 'environment.php'))
                with open(target, 'wb') as f:
                    f.write(data)
                os.chown(target, st.st_uid, st.st_gid)
                os.chmod(target, 0o644)
        # CQPweb's own files that a later version of the package replaced first: their originals are in a
        # later backup of this revision (checked against CQPweb's checksums); they are never removed
        later = [rel for rel in ours if rel not in restored and rel not in manifest['created']]
        for rel in [rel for rel in later if rel in originals]:
            later.remove(rel)
            target = os.path.join(root, rel)
            if os.path.exists(target) and sha256(target) == originals[rel]:
                say('SAME', rel)
                continue
            data = original_from_backups(same_rev[1:], rel, originals[rel])
            if data is None:
                say('LEFT', f'{rel} (CQPweb\'s own file; no backup holds its original)')
                continue
            say('RESTORE', rel)
            if not dry:
                st = os.stat(target) if os.path.exists(target) else os.stat(os.path.join(root, 'lib', 'environment.php'))
                with open(target, 'wb') as f:
                    f.write(data)
                os.chown(target, st.st_uid, st.st_gid)
                os.chmod(target, 0o644)
        # the files the first installation added, and those later versions added
        added = list(manifest['created']) + later
        for rel in added:
            target = os.path.join(root, rel)
            if not os.path.exists(target):
                continue
            now = sha256(target)
            if rel in ours and now != ours[rel] and now not in previous.get(rel, {}):
                say('LEFT', f'{rel} (changed since installation)')
                continue
            say('REMOVE', rel)
            if not dry:
                os.unlink(target)
    for name in (PACKAGE, OLD_PACKAGE):
        hooks = os.path.join(root, 'lib', name, 'local-hooks.php')
        if os.path.exists(hooks):
            say('LEFT', f'{os.path.relpath(hooks, root)} (the site\'s own code; never removed)')
        lc = os.path.join(root, 'lib', name, 'local-config.php')
        if os.path.exists(lc):
            # the folders chosen at installation are kept for the next installation (an upgrade of CQPweb
            # removes the package and puts it back)
            saved = os.path.join(a.backup_dir, SAVED_CONFIG)
            say('SAVE', f'{os.path.relpath(lc, root)} to {saved} (the folders chosen at installation, for the next installation)')
            say('REMOVE', os.path.relpath(lc, root))
            if not dry:
                os.makedirs(a.backup_dir, mode=0o700, exist_ok=True)
                with open(lc, encoding='utf-8') as f:
                    text = f.read()
                with open(saved, 'w', encoding='utf-8') as f:
                    f.write(text)
                os.chmod(saved, 0o600)
                os.unlink(lc)
        for d in (os.path.join(root, 'lib', name), os.path.join(root, 'css', name)):
            if os.path.isdir(d) and not os.listdir(d):
                say('REMOVE', os.path.relpath(d, root) + '/')
                if not dry:
                    os.rmdir(d)
    say('KEPT', f'the data folder (settings, fonts, pages, uploaded images): {a.data_dir}')
    say('DONE' if not dry else 'DRY RUN', 'CQPweb\'s original files are back.' if not dry else 'nothing was changed')


def main():
    p = argparse.ArgumentParser(description='Install, upgrade or remove cqpweb-add-on-suite on a CQPweb 3.3.19 or 3.3.20 server.')
    p.add_argument('--version', action='version', version=f'%(prog)s {VERSION}')
    p.add_argument('--cqpweb-root', default=DEFAULT_ROOT, help=f'the CQPweb folder (default {DEFAULT_ROOT})')
    p.add_argument('--data-dir', default=DEFAULT_DATA, help=f'settings, uploads and history (default {DEFAULT_DATA})')
    p.add_argument('--font-dir', help='the font folder (default: fonts/ inside the data folder)')
    p.add_argument('--font-url', help='the address the web server already serves the font folder at (default: the package serves it)')
    p.add_argument('--pages-dir', help='the user pages folder (default: pages/ inside the data folder)')
    p.add_argument('--pages-url', help='the address the web server already serves the user pages folder at (default: the package serves it)')
    p.add_argument('--news-file', help='the file name of the news page in the user pages folder (default news.html)')
    p.add_argument('--web-user', help='the web server\'s user (default: found automatically)')
    p.add_argument('--backup-dir', default=DEFAULT_BACKUPS, help=f'where backups go (default {DEFAULT_BACKUPS})')
    p.add_argument('--accept-modified', action='store_true',
                   help='replace files that differ from CQPweb\'s originals (they are backed up first), and go on '
                        'when other CQPweb files differ from the revision found')
    p.add_argument('--uninstall', action='store_true',
                   help='put CQPweb\'s original files back, from the oldest backup made on the CQPweb revision the server runs')
    p.add_argument('--backup', help='with --uninstall: the backup to restore from (default: the oldest one made on that revision)')
    p.add_argument('--dry-run', action='store_true', help='show what would be done, change nothing')
    a = p.parse_args()
    if sys.platform != 'linux':
        sys.exit('This installer runs on the Linux server where CQPweb is installed.')
    a.data_dir = os.path.abspath(a.data_dir)
    if a.uninstall:
        uninstall(a)
    else:
        install(a)


if __name__ == '__main__':
    main()
