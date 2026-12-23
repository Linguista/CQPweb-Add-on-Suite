# cqpweb-new-ui-install_README.md

Documents `cqpweb-new-ui-install.py` 1.1.1.

## Purpose

Installs cqpweb-new-ui over a CQPweb 3.3.19 or 3.3.20 server, upgrades it, or removes it. It:

1. finds which CQPweb revision the CQPweb folder holds: it reads the version number from `lib/environment.php`, then compares every CQPweb file with the checksums of each supported revision of that version (`core/<revision>/fingerprint.sha256`), and takes the one they match. It stops if the version is not supported, if no revision can be told apart, or if CQPweb files differ from the revision found (unless `--accept-modified` is given). The supported revisions are 1918 and 1924 (3.3.19) and 1935 (3.3.20);
2. checks that the files it replaces (14, 15 or 20, depending on the revision) are CQPweb's originals of that revision (`core/<revision>/originals.sha256`) or the files of this version or of an earlier version of this package (`previous-versions.sha256`);
3. backs up every file it replaces into one archive in the backup folder; the archive's `manifest.json` records the CQPweb version and revision;
4. copies the package's files (`overlay/`, plus `core/<revision>/files/`) into the CQPweb folder, with the owner and group of CQPweb's own files;
5. creates the data folder and its subfolders, owned by the web server's user (folders that already exist keep their owner and permissions), and copies in the fonts and the two CQP syntax tutorials, never over files already there;
6. writes `lib/cqpweb-new-ui/local-config.php` when folders other than the defaults are chosen;
7. builds the font list (`cp-fonts.css`) as the web server's user and checks the syntax of every installed PHP file, and of the site's own `lib/cqpweb-new-ui/local-hooks.php` if there is one.

It never writes, replaces or removes `lib/cqpweb-new-ui/local-hooks.php` (a site's own code; see the main README). It never touches CQPweb's database or configuration file, the web server's settings, the mail system, or any firewall or intrusion-prevention software.

## Usage

Run as root, from the unpacked package. It acts by default; `--dry-run` only shows what it would do.

```bash
sudo python3 cqpweb-new-ui-install.py --cqpweb-root /var/www/html/cqpweb --dry-run
sudo python3 cqpweb-new-ui-install.py --cqpweb-root /var/www/html/cqpweb
sudo python3 cqpweb-new-ui-install.py --cqpweb-root /var/www/html/cqpweb --uninstall
```

| Option | Meaning |
|---|---|
| `--cqpweb-root DIR` | the CQPweb folder (default `/var/www/html/cqpweb`) |
| `--data-dir DIR` | settings, uploads and history (default `/usr/local/share/cqpweb/cqpweb-new-ui`) |
| `--font-dir DIR` | the font folder (default `fonts/` inside the data folder) |
| `--font-url URL` | the address the web server already serves the font folder at, for example `/fonts` (default: the package serves it) |
| `--pages-dir DIR` | the user pages folder (default `pages/` inside the data folder) |
| `--pages-url URL` | the address the web server already serves the user pages folder at (default: the package serves it) |
| `--news-file NAME` | the news page's file name in the user pages folder (default `news.html`) |
| `--web-user USER` | the web server's user (default: the first of www-data, apache, http, nginx, wwwrun that exists) |
| `--backup-dir DIR` | where backups go (default `/var/backups/cqpweb-new-ui`) |
| `--accept-modified` | replace files that differ from CQPweb's originals (they are backed up first), and go on when other CQPweb files differ from the revision found |
| `--uninstall` | put CQPweb's original files back and remove the package's files; the backup used is the oldest one made on the CQPweb revision the server runs now, so after CQPweb has been upgraded, the originals of the new revision are put back, never those of the old one |
| `--backup FILE` | with `--uninstall`: the backup to restore from (default: the oldest one made on the revision the server runs now); it is refused if it was made on another revision |
| `--dry-run` | show what would be done; change nothing |

## Output

One line per file or folder, the tag first:

| Tag | Meaning |
|---|---|
| `NEW` | a file the package adds |
| `COMPARE` | for each supported revision of the server's CQPweb version: how many CQPweb files match it |
| `CQPWEB` | the CQPweb version and revision found |
| `DIFFERS` | a CQPweb file the package does not replace, which differs from the revision found; the installer stops unless `--accept-modified` is given |
| `REPLACE` | a CQPweb file replaced by the package's version |
| `SAME` | already the package's version; left as it is |
| `UPDATE` | a file of an earlier version of this package, replaced by this version's (the earlier version is shown) |
| `MODIFIED` | differs from CQPweb's original and from the files of every version of this package; the installer stops unless `--accept-modified` is given |
| `FOLDER`, `FONT`, `PAGE` | created in the data folder |
| `KEPT` | already there; not overwritten, owner and permissions unchanged (also shown for the site's own `local-hooks.php`) |
| `CONFIG` | `local-config.php` written |
| `BACKUP` | the backup archive |
| `SAME` | while uninstalling: a CQPweb file that is already CQPweb's original |
| `SKIP` | while uninstalling: a backup not used, because it was made on another CQPweb revision or for another CQPweb folder |
| `RESTORE`, `REMOVE`, `LEFT` | while uninstalling: a file put back, a package file removed, a file left in place (a package file changed after installation, the site's own `local-hooks.php`, or a CQPweb file whose original no backup holds) |

## Backups

Each run writes `cqpweb-new-ui-backup-YYYYMMDD-HHMMSS.tar.gz` (permissions 600) with every file it replaces and a `manifest.json` listing the files it added and the CQPweb version and revision it was made on. `--uninstall` uses, by default, the oldest backup made on the revision the server runs now, since that one holds that revision's originals. For a backup that does not record the revision (made by an earlier version of the installer), it is the revision whose originals the backed-up files match. The data folder is never removed.

## Exit codes

0 done; 1 or a message on the terminal: refused, with nothing changed.

## Platform

Linux, Python 3, standard library only. It must run on the server where CQPweb is installed.

## Changelog

- 1.1.1: `--uninstall` no longer deletes a CQPweb file that a later version of the package replaced for the first time (it was taken for a file the package added): it is put back from the backup of the same revision that holds CQPweb's original, checked against CQPweb's checksum, or left in place (`LEFT`) if no backup holds it. Installing over an earlier version also puts back CQPweb's originals of files the package no longer changes.
- 1.1.0: supports CQPweb 3.3.19 revisions 1918 and 1924 and 3.3.20 revision 1935: finds the server's revision by comparing every CQPweb file (`COMPARE`, `CQPWEB`, `DIFFERS` lines) and installs that revision's files from `core/<revision>/`; backups record the revision, and `--uninstall` uses only a backup made on the revision the server runs (`SKIP` lines). `core-originals.sha256` is replaced by `core/<revision>/originals.sha256`.
- 1.0.4: recognizes the files of earlier versions (`previous-versions.sha256`), so an upgrade no longer needs `--accept-modified`; shows them as `UPDATE`; `--uninstall` also removes files added by later versions.
- 1.0.3: shows the site's own `local-hooks.php` as kept, checks its syntax, and never removes it.
- 1.0.2: version number only; the usage commands run the installer with `python3`, since a download from GitHub does not keep its permission to run.
- 1.0.1: version number only (the package's admin pages changed; the installer did not).
- 1.0.0: first version.
