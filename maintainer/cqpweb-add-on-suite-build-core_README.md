# cqpweb-add-on-suite-build-core_README.md

Documents `cqpweb-add-on-suite-build-core.py` 1.2.0.

## Purpose

Builds the package's copies of CQPweb's own files for one CQPweb Subversion revision, from a clean copy of that revision. The installer installs these copies, so this tool is what makes the package support a new CQPweb revision. It is for whoever maintains the package; people installing the package never need it.

For the revision given, it writes `core/<revision>/` in the package:

| Path | What it holds |
|---|---|
| `files/<path>` | every CQPweb file the package changes: CQPweb's original, plus the package's change (`patches/<name>.diff`), plus the fix of a CQPweb bug of that revision, if there is one (`fixes/<revision>/<name>.diff`) |
| `originals.sha256` | the checksums of CQPweb's originals of those files |
| `fingerprint.sha256` | the checksums of every file of that CQPweb revision (except `lib/config.inc.php` and `lib/config.php`), which the installer uses to tell which revision a server runs |
| `REVISION` | the revision and CQPweb's version number, separated by a tab |

It also copies, unchanged, CQPweb's original of every file listed in `restored-files.txt` at the package root (shown as `ORIGINAL` lines): files an earlier version of the package replaced and this one no longer changes. Carrying the original makes the installer put it back over the earlier version's copy, and makes a backup keep it.

It stops, changing nothing, if a diff does not apply cleanly or a file it changes is missing from the copy of CQPweb.

## Usage

Run from anywhere; it finds the package from its own location. It acts by default; `--dry-run` only shows what it would do. Needs the `patch` program and, to get CQPweb, Subversion.

```bash
svn export -q -r 1935 https://svn.code.sf.net/p/cwb/code/gui/cqpweb/trunk /tmp/cqpweb-r1935
maintainer/cqpweb-add-on-suite-build-core.py --cqpweb /tmp/cqpweb-r1935 --revision r1935 --dry-run
maintainer/cqpweb-add-on-suite-build-core.py --cqpweb /tmp/cqpweb-r1935 --revision r1935
```

| Option | Meaning |
|---|---|
| `--cqpweb DIR` | a clean copy of the CQPweb revision (an `svn export` or `svn checkout`) |
| `--revision rNNNN` | the Subversion revision, written like `r1935` |
| `--dry-run` | show what would be done; change nothing |

## Adding a new CQPweb revision

1. Export the revision, as above, and run the tool with `--dry-run`. If a diff in `patches/` does not apply, the package's change has to be redone by hand for that revision.
2. Read Hardie's changes since the last supported revision (`svn log -v -r 1936:HEAD https://svn.code.sf.net/p/cwb/code/gui/cqpweb/trunk`) and the differences in the files the package changes, in case a change applies cleanly but no longer fits.
3. Run the tool, install the package on a test CQPweb of that revision, and open every page the package changes or adds.
4. Add the revision to the README's requirements and tested-with lines.

## Output

One line per step: `CQPWEB` (the version and revision of the copy), `TARGET` (the folder written), `PATCHED` (a diff applied), `FILE` (a finished file), `COUNT`, then `DONE` or `DRY RUN`.

## Platform

Python 3, standard library only, with the `patch` program on the PATH. Linux, macOS, and Windows with a `patch` program (for example MSYS2's).

## Changelog

- 1.2.0: renamed `cqpweb-add-on-suite-build-core.py` (was `cqpweb-new-ui-build-core.py`); copies the originals of the files in `restored-files.txt`.
- 1.1.0: first version.
