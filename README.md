# CQPweb Add-on Suite

![version](https://img.shields.io/badge/version-1.2.0-1f6feb)
![license](https://img.shields.io/badge/license-GPL--2.0-2ea44f)
![for](https://img.shields.io/badge/for-CQPweb%203.3.19%20(r1918%2C%20r1924)%20%7C%203.3.20%20(r1935)-8250df)
![needs](https://img.shields.io/badge/needs-PHP%208%20%7C%20Python%203-8250df)
![database](https://img.shields.io/badge/database-MySQL%20%7C%20MariaDB-8250df)
![works on](https://img.shields.io/badge/works%20on-desktop%20%7C%20phone-8250df)
![themes](https://img.shields.io/badge/themes-day%20%7C%20night-d29922)
[![demo](https://img.shields.io/badge/demo-corpora.pro-1f6feb)](https://corpora.pro/)

VERSION 1.2.0

A modern interface, confirmation e-mail workaround, and a set of fixes and additions for [CQPweb](https://cwb.sourceforge.io/cqpweb.php) 3.3.19 (r1918, r1924) and 3.3.20 (r1935), the web interface of the IMS Open Corpus Workbench. It installs over an existing CQPweb with one command, keeps a backup of everything it replaces, and can be removed the same way, meaning you can try it risk-free. If you want to check it out in action, go to https://corpora.pro/

Author: Scott Sadowsky.

This package was called CQPweb-New-UI (`cqpweb-new-ui`) until version 1.1.0. Its installer finds a site installed under that name and moves it to the new one by itself (see "Upgrading from CQPweb-New-UI").

## What it adds

### Appearance

- A new skin for every CQPweb page: a top bar with "Homepage" and "Back to *corpus*" buttons, cleaner tables and forms, and layouts that work on phones.
- Day and night mode, switched by each visitor with the button at the top right.
- Colors chosen on a new admin page, **Appearance**: twelve color schemes, separately for the home page, the user pages, the admin pages and each corpus, with every color adjustable and a live contrast check.
- Fonts served from your own server: seven families come with the package, and about 1,600 Google Fonts families can be added from the Appearance page. Visitors' browsers never contact Google.
- A new home page with one card per corpus, colored with that corpus's scheme, showing its size and linking to its search page and documentation.
- Concordances: every second word can be highlighted with a background shade, a text color, or both (words and tags are highlighted together in a single box when tags are shown below the words). The default is set per corpus, and it can be changed with the control above the concordance.
- A clearer concordance summary line: the query and frequency per million words are shown in bold, monospace type.
- The credit line at the bottom of every page links "CQPweb" to CQPweb's home page and adds "CQPweb Add-on Suite" and this package's version, linked to this repository.

### Personalization (new admin page, under "Frontend interface")

- Site name, your name and web address, and a contact address.
- Your own logo and browser icon, uploaded from the page. The icons phones use when a visitor saves the site to the home screen are made from the browser icon.
- The home-page welcome, a text at the bottom of every page, the notice on the "Create an account" page, and the title of the news page.
- The query form's defaults: Simple query or CQP syntax, and case-sensitive or not.
- Public documentation pages for each corpus, readable without logging in.

Anything not set falls back to what CQPweb's own configuration file already says (its home-page logo and welcome message, its administrator address). Only when that is empty too do the placeholders appear: a "Your Logo Here!" image and "Welcome to [YOUR SITE NAME HERE]! Created by [YOUR NAME HERE]".

### E-mail workaround (new admin page, first under "Backend system")

Out of the box, CQPweb's account-confirmation and password-reset messages usually never reach anyone: hosting companies often block the port it needs, and receiving providers discard mail from servers that are not recognized senders. With this package, CQPweb logs in to a real outgoing mail server (an SMTP relay: a free or commercial service, or your institution's own server) and sends mail through it. Nothing else has to be installed on the server.

The **E-mail** page has:

- the server, port, encryption, user name and password (kept in a file only the web server can read, and never shown again);
- the sender's address and name, and a reply-to address;
- a "Send a test message" button that shows the whole conversation with the mail server, with the password hidden;
- your domain's SPF, DMARC and MX records as the server sees them;
- a step-by-step guide to the whole chain: choosing the sender address, getting a relay account, verifying the domain (DKIM and SPF), adding DMARC, testing, and what each error means.

While this new SMTP sending setup is turned off, CQPweb sends mail exactly as it does without the package.

### Help page

A public **Help** page, linked from the bottom of every page, with:

1. the CQP Interface and Query Language Manual, by the authors of CQP;
2. a CQP syntax tutorial in Spanish;
3. a CQP syntax tutorial in English;
4. the CWB project's video tutorials;
5. the CQPweb System Administrator's Manual;
6. the CWB download and installation page;
7. the CWB mailing list archive.

On the Appearance page, each entry can be shown or hidden, its title, description and address can be changed, and new entries (in the form of `title`, `description`, `address`) can be added.

The two tutorials also appear in every corpus menu under "Tutorials", and a box pointing to them appears above the query box whenever "CQP syntax" is selected.

### Searching

- A "Case-sensitive" box on every query form, in Simple query and in CQP syntax. Its starting state is the site's default; in addition, each browser remembers the visitor's own choice. In CQP syntax mode, a new operator, `%C` (with a capital "C"), placed after one value keeps just that value case-sensitive in case-insensitive mode. A value already marked `%c` is left as it is. A literal value (`%l`) is case-insensitive too: since CQP ignores `%c` on a literal value, it is sent to CQP as a regular expression that matches only that text. Several flag groups after one value (`"house"%c%C`) are joined into one, as CQP accepts only one.
- The two simple query modes are merged into one "Simple query" entry, first in the list; the box decides the case.
- Words typed with "CQP syntax" selected but without CQP's bracketed syntax (`house`, `my house`), which CQP would normally reject with an error message, are automqatically converted into CQP syntax queries (e.g. `[word="house"]`), and the user is advised about what happened and why.
- "Match strategy" is grayed out, with an explanation, while "CQP syntax" is selected, as CQPweb ignores it there.
- When every database slot is busy, a waiting page retries by itself every five seconds, instead of CQPweb's "Too many database processes!" error.

### Accounts

- A password rule: at least 12 characters (or CQPweb's own minimum, if higher), with a lowercase letter, an uppercase letter, a digit and a special character. It is checked on the server, and the forms show a live checklist. This doesn't affect existing passwords.
- **Maintenance mode** (new admin page): only superusers can use the site while it is on; everyone else sees your message. 

### Pages and messages

- **System messages** can now be edited (title, date, text), not just added and deleted; an "[edit]" link appears beside each message for administrators, and "[x]" deletes in place.
- **News page**: a public page of what has changed on your site, written on an admin page in a simple text format.
- **Edit user pages**: the HTML pages in the user pages folder (tutorials, documentation, etc.) can be created and edited from the admin control panel, with the previous versions kept.
- Embedded pages are shown inside the site design.

### Apparent fixes to CQPweb 3.3.19 (r1918, r1924) and 3.3.20 (r1935)
_I say "apparent" because I'm not 100% sure that all of these issues were presrent in the CQPweb codebase; notwithstanding that, everything now works as described below._

- **User corpora could not be built**: CQPweb's VRT corpus installer (`lib/plugins/builtin/CorpusInstaller/BasicVrtInstaller.php`) called `array_first_key()`, a function PHP does not have, so building a user corpus stopped with a fatal error. It now calls PHP's `array_key_first()`.
- Browsers kept running old copies of CQPweb's scripts after an update (the "please wait" spinner asked for `undefinedcss/img/throbber.gif` and the query page stopped with "grab is not defined"). Every script and stylesheet is now asked for with a version tag.
- The page framer (`UiPageFramer`) asked for `jquery.js` and `always.js` without their `jsc/` folder, and never printed its stylesheets.
- When all database slots were busy, the database record just made was left behind, so the retry failed too.
- The "location" label on the sign-up form was printed twice.
- The query form's CQP syntax help link points to the current CQP Interface and Query Language Manual (PDF).
- After signing up, the page only said "User account has been created". It now says that the account must first be activated with the link in the e-mail just sent, and to look in the spam folder if it does not arrive.
- Opening an account activation link while logged in to another account showed "Sorry, but that is not a valid menu option", although the account had been activated. The result is now shown as a message on the account page.
- Every link to another site uses `https` (except the CWB mailing list archive, which keeps the `http` address it is published at).

### Fixes to CQPweb 3.3.20 (r1935)

CQPweb 3.3.20 began storing each corpus's word collation (the rule the database uses to compare and sort words) in the corpus's settings. As released (revision 1935), that change does not work, and a site cannot be upgraded to it. On 3.3.20, the package fixes the following; nothing here changes how a working 3.3.20 site behaves.

- **The database upgrade from 3.3.19 stopped at its first step.** `bin/upgrade-database.php` sent the database a statement beginning with the stray text `<<<END_SQL`, so the upgrade ended with an SQL syntax error and no 3.3.19 site could reach 3.3.20. It then read each corpus's collation from a table name that does not exist. It now adds the column, reads the collation from the corpus's word frequency table, and, for a corpus that has no frequency table yet, uses the collation its case and accent settings call for.
- **Frequency lists could not be made for a new corpus.** A corpus indexed from its source files was installed with no collation, so setting up its metadata stopped at the frequency lists with "You have an error in your SQL syntax ... near 'NOT NULL'", and collocation and sorting tables could not be made either. New corpora now get the collation their (default) settings call for, as corpora loaded from existing CWB data already did.
- **Changing a corpus's case or accent setting did nothing to its collation**, because the collation was looked up by the corpus's name using its number; once that was found, the new collation would have been written to every corpus on the site. Now only that corpus changes. Saving the setting also gives a corpus that has no collation (one installed on 3.3.20 before this fix) the one its settings call for.
- **Creating a user corpus** sent the database a misspelled column name (`word_collage`) and a stray comma.
- **On MariaDB, an upgraded corpus's collation was written another way than a new corpus's**: the upgrade stored the full name MariaDB 10.10 and later report (`utf8mb4_uca1400_nopad_ai_ci`), while CQPweb chooses the short name (`uca1400_nopad_ai_ci`). The upgrade now stores the short name.

### Fixes to CQPweb 3.3.19 (r1924) and 3.3.20 (r1935) on MariaDB

- **On MariaDB 10.10 and later, every new corpus got a Croatian collation** (`uca1400_croatian_nopad_ai_ci`): since revision 1921, a language-specific collation tied with the general one when CQPweb chose the "best" collation. The general collation is chosen again. This needs a second fix, to a typing error in CQPweb's collation parser (`utfmb4` for `utf8mb4`), which made every MySQL 0900 collation look language-specific; without it, MySQL sites would have been given the older `utf8mb4_unicode_520_ci` instead of `utf8mb4_0900_ai_ci`. On MySQL, the choice is the same as unpatched CQPweb's. CQPweb stores its choice when it is set up, so the installer has CQPweb choose again (as **Admin control panel > System settings > Update all preferred collations** does), and new corpora get the general collation at once.
- **Corpora set up before the fix** keep frequency tables in the Croatian collation, and a corpus indexed on an unfixed 3.3.20 has no frequency tables at all. The installer lists such corpora (`COLLATE CORPUS` lines). `lib/cqpweb-add-on-suite/tools-refresh-collations.php --fix-corpora`, run as the web server's user, rebuilds or builds their frequency tables, as changing a corpus's case setting or setting up its frequency lists does:

  ```bash
  sudo -u www-data php /var/www/html/cqpweb/lib/cqpweb-add-on-suite/tools-refresh-collations.php --fix-corpora
  ```

## Requirements

- CQPweb 3.3.19 (r1918 or r1924) or CQPweb 3.3.20 (r1935), with MySQL or MariaDB (CQPweb works with either). The installer compares every CQPweb file with these revisions to tell which one the server runs, and stops if it is another one. Revisions 1911 to 1920 of 3.3.19 contain the same files as 1918, so they are recognized as 1918.
- PHP 8 with the `intl` and `mbstring` extensions. The `gd` extension is optional: without it, the phone home-screen icons are not made from the uploaded browser icon.
- Python 3 to run the installer.
- Linux (CQPweb runs only on Unix-like systems).
- To add fonts from the Appearance page, the server must be able to reach fonts.googleapis.com and fonts.gstatic.com.

CQPweb 3.3.20 (r1935) can be gotten from Subversion:

```bash
svn checkout -r 1935 https://svn.code.sf.net/p/cwb/code/gui/cqpweb/trunk cqpweb
```

Version 1.2.0 was tested on MySQL 8.0 and on MariaDB 10.11, each with every step below, with PHP 8.3 (its built-in web server) and CWB 3.5.1 (r1895), with CQPweb's configuration in `lib/config.php`:

- CQPweb 3.3.19 (r1918) with version 1.0.3 of this package, then 1.0.4, two corpora and a `local-hooks.php`; removal with this version, which put back every one of CQPweb's files and kept `local-hooks.php`;
- the upgrade of that site to CQPweb 3.3.20 (r1935), following "Upgrading CQPweb from 3.3.19 (r1918 or r1924) to 3.3.20 (r1935)" below, to "Upgrade complete!"; then a new corpus, and a change of one corpus's case and accent setting, which changed that corpus's collation and no other;
- on CQPweb 3.3.20 (r1935): a new installation; an upgrade from version 1.1.0, then removal, after which every CQPweb file again matched r1935; a user corpus built from a VRT file (with CQPweb's own `BasicVrtInstaller.php`, the build stops with a fatal error);
- on CQPweb 3.3.20 (r1935): version 1.1.0 (installed as CQPweb-New-UI, with a `local-hooks.php`), then this version, which moved the site to the new names, then removal; and version 1.1.0 with its own data folder (`--data-dir`), then this version with no options, which kept that folder;
- on MariaDB: a new CQPweb 3.3.20 (r1935) and 3.3.19 (r1924) site with this package, whose new corpora got the general collation; a corpus set up on r1924 before the package (Croatian collation) and one indexed on unfixed r1935 (no frequency tables), both found by the installer and fixed by `tools-refresh-collations.php --fix-corpora`;
- case-insensitive and case-sensitive queries in CQP syntax with `%c`, `%C`, `%d`, `%l` and several flag groups, checked against CQP's own results.

On each site, every page this package changes or adds was opened, as were queries in every query mode, concordances, distribution, collocations, frequency lists and the admin pages, with no PHP error or warning. Version 1.0.2 was tested on Apache 2.4 with ModSecurity; 1.2.0 was not.

## Installation of CQPweb Add-on Suite

Run these commands on the server, as a user who can use `sudo`.

1. Download and unpack the package:

   ```bash
   cd ~
   curl -L https://github.com/Linguista/CQPweb-Add-on-Suite/archive/refs/heads/main.tar.gz | tar -xz
   cd ~/CQPweb-Add-on-Suite-main
   ```

2. See what the installer would do. Nothing is changed:

   ```bash
   sudo ./cqpweb-add-on-suite-install.py --cqpweb-root /var/www/html/cqpweb --dry-run
   ```

   `--cqpweb-root` tells the installer where CQPweb is installed. The commands here use `/var/www/html/cqpweb`, the most common location.

   The dry run first names the CQPweb version and revision it found (a `CQPWEB` line). On an unmodified CQPweb, it lists 36 `NEW` lines, one `BACKUP` and the files it replaces as `REPLACE` lines (15 on 3.3.19 (r1918), 16 on 3.3.19 (r1924), 21 on 3.3.20 (r1935)), and ends with `DRY RUN nothing was changed`. If the dry run worked, skip directly to 3. Otherwise, read the following:

   - If it says the folder "does not look like a CQPweb folder", CQPweb is installed somewhere else. This command lists the folders the web server publishes:

     ```bash
     sudo grep -RhE '^\s*(DocumentRoot|Alias)\s' /etc/apache2/sites-enabled/ /etc/httpd/conf.d/ 2>/dev/null
     ```

     CQPweb's folder is one of them, or a `cqpweb` folder inside one of them: it is the one that contains `lib/environment.php`. To check a folder, for example `/srv/www/corpus/cqpweb`:

     ```bash
     ls /srv/www/corpus/cqpweb/lib/environment.php
     ```

     If the file is listed, that is CQPweb's folder; if `ls` says "No such file or directory", it is not. Put CQPweb's folder after `--cqpweb-root` in every command, instead of `/var/www/html/cqpweb`. For example:

     ```bash
     sudo ./cqpweb-add-on-suite-install.py --cqpweb-root /srv/www/corpus/cqpweb --dry-run
     ```

   - If it stops at files marked `MODIFIED`, those files were changed after CQPweb was installed. Check them first: adding `--accept-modified` replaces them (they are backed up before that).

   - If it stops at files marked `DIFFERS`, other CQPweb files differ from the revision it found. Either they hold changes of your own, or the server runs a CQPweb revision this package was not built for. In the second case, do not install: move CQPweb to one of the revisions above first.

   - If it says the server has a CQPweb version this package does not support, nothing was changed.

3. Install, with the same `--cqpweb-root` as in the dry run:

   ```bash
   sudo ./cqpweb-add-on-suite-install.py --cqpweb-root /var/www/html/cqpweb
   ```

4. Log in to CQPweb as an administrator and open the Admin control panel:
   - **Frontend interface > Personalization**: the site's name, owner, logo, icons, texts and query defaults;
   - **Backend system > E-mail**: the SMTP server's settings, following the guide on the page; then send the test message from that page;
   - **Frontend interface > Appearance**: colors, fonts, and the Help page's links.

Without `curl`, the package can also be downloaded from the Github page (**Code > Download ZIP**) and unpacked with `unzip`. A ZIP file does not keep the installer's permission to run, so the commands will have to start with `sudo python3 cqpweb-add-on-suite-install.py` instead of `sudo ./cqpweb-add-on-suite-install.py`. But if you have CQPweb on a headless server, you really want to use curl.

The installer's options and output are described in [cqpweb-add-on-suite-install_README.md](cqpweb-add-on-suite-install_README.md).

No web server settings need to change: the package serves its own fonts, images and pages. It also works behind a web application firewall such as ModSecurity with the OWASP Core Rule Set: the admin pages send what is typed in them base64-encoded, so the firewall does not block a save. Without that, the Core Rule Set blocks, for example, a mail password that contains quotation marks the way an SQL command does, a text that mentions a command such as `cat /etc/passwd`, and pasted HTML with a script or an event attribute; plain links and formatting pass either way.

## Folders and permissions

Everything the package writes is kept outside the CQPweb folder, in one data folder owned by the web server's user (by default `/usr/local/share/cqpweb/cqpweb-add-on-suite`):

| Path in the data folder | What it holds |
|---|---|
| `appearance.json` | colors and fonts (Appearance page) |
| `brand.json` | Personalization settings |
| `help.json` | the Help page's links |
| `site.json` | maintenance mode |
| `mail.json` | e-mail settings, with the password; permissions 600 |
| `brand/` | the uploaded logo and icons |
| `fonts/` | the fonts and the generated `cp-fonts.css` |
| `pages/` | the user pages: tutorials, documentation pages, the news page |
| `news-source.txt`, `news-history/`, `page-history/` | the news page's text and earlier versions of the pages |

The installer's `--data-dir`, `--font-dir`, `--pages-dir`, `--font-url` and `--pages-url` options put these elsewhere, for example where an existing site already keeps its fonts and pages; it then writes them to `lib/cqpweb-add-on-suite/local-config.php`.

Pictures and PDFs used by the user pages are copied into the pages folder by hand and referred to by file name alone.

## A site's own code

A site that needs code of its own on every page (for example, something its own server setup relies on) can put it in `lib/cqpweb-add-on-suite/local-hooks.php`. If that file exists, it is run at the end of CQPweb's start-up on every page, before the maintenance-mode check, with `$Config` and `$User` set. The installer never writes, replaces or removes it, so it survives upgrades and removal; it checks its syntax on every installation. An error in it is written to the web server's error log and never stops the page.

## What it does not do

- It never changes CQPweb's database or its configuration file.
- It never changes the web server's settings or the server's mail system. The mail system CQPweb Add-on Suite incorporates runs instead of the built-in one, but does not touch it, so you can always go back to it at the flick of a checkbox.
- It does nothing with firewalls, fail2ban or any other server protection software. Setting those up is left to each site's administrator.

## Upgrading

### Upgrading this package

Run the new version's installer the same way. Files that are still CQPweb's originals, this version's own copies, or the copies of an earlier version of this package (their checksums are in `previous-versions.sha256`) are handled by themselves; files that differ from all of these are listed, and the installer stops until it is run again with `--accept-modified`. Every run makes a new backup, which records the CQPweb revision it was made on.

### Upgrading from CQPweb-New-UI

Run this package's installer as for an upgrade; nothing has to be removed first. It finds the files installed under the former name (a `RENAME` line), checks that they are that package's own (any that are not are listed as `MODIFIED`, and it stops until it is run again with `--accept-modified`), and backs them up. Then, with `MOVE` and `REMOVE` lines, it:

- moves the site's own `lib/cqpweb-new-ui/local-hooks.php` and `local-config.php` to `lib/cqpweb-add-on-suite/`;
- removes `lib/cqpweb-new-ui/`, `css/cqpweb-new-ui/`, `adm/cqpweb-new-ui-act.php` and `cqpweb-new-ui-asset.php`;
- moves the data folder `/usr/local/share/cqpweb/cqpweb-new-ui` to `/usr/local/share/cqpweb/cqpweb-add-on-suite` (a data folder chosen with `--data-dir` stays where it is, and keeps being used);
- moves the backups in `/var/backups/cqpweb-new-ui` to `/var/backups/cqpweb-add-on-suite`, so `--uninstall` can still put back CQPweb's originals from the first installation.

`--uninstall` also removes a site still installed under the former name, using the backups in either folder.

### Upgrading CQPweb from 3.3.19 (r1918 or r1924) to 3.3.20 (r1935)

CQPweb's own files must not be updated while this package's copies are in place: Subversion would mix the two. Remove the package, update CQPweb, put this package back, and only then upgrade the database, because the package fixes CQPweb 3.3.20's database upgrade script. Run these on the server, from the unpacked package (`~/CQPweb-Add-on-Suite-main`), with `/var/www/html/cqpweb` replaced by your CQPweb folder if it is elsewhere.

1. Back up the server (a disk image or a snapshot, if your hosting company offers one), and make a dump of CQPweb's database.

2. Switch CQPweb off: in CQPweb's configuration file (`lib/config.php`; a site set up before CQPweb 3.3 may still use the older name, `lib/config.inc.php`), add the line `$cqpweb_switched_off = true;`.

3. Put CQPweb's own files back:

   ```bash
   sudo ./cqpweb-add-on-suite-install.py --cqpweb-root /var/www/html/cqpweb --uninstall
   ```

4. Update CQPweb's code to 3.3.20 (r1935), as the user that owns the CQPweb folder:

   ```bash
   cd /var/www/html/cqpweb
   svn update -r 1935
   ```

5. Put this package back:

   ```bash
   cd ~/CQPweb-Add-on-Suite-main
   sudo ./cqpweb-add-on-suite-install.py --cqpweb-root /var/www/html/cqpweb
   ```

   Its `CQPWEB` line must say `CQPweb 3.3.20 (r1935)`.

6. Upgrade the database (CQPweb's own script, with the package's fix), as the user that owns the CQPweb folder:

   ```bash
   cd /var/www/html/cqpweb/bin
   php upgrade-database.php
   ```

   It ends with "Upgrade complete!".

7. Remove the `$cqpweb_switched_off` line from `lib/config.php` (or `lib/config.inc.php`).

The folders chosen when the package was installed (`--data-dir`, `--font-dir` and the others) need not be given again: `--uninstall` keeps `local-config.php` in the backup folder, and the installer uses it (`SETTING` lines). `--uninstall` always uses a backup made on the CQPweb revision the server runs now, so after this upgrade it puts back the own files of 3.3.20 (r1935), never those of 3.3.19.

## Removing

CQPweb Add-on Suite can be easily and completely uninstalled, leaving no trace, so it's harmless to try it out. To uninstall it:

```bash
cd ~/CQPweb-Add-on-Suite-main
sudo ./cqpweb-add-on-suite-install.py --cqpweb-root /var/www/html/cqpweb --uninstall
```

This puts back CQPweb's original files from the oldest backup the installer made on the CQPweb revision the server runs now (backups are kept in `/var/backups/cqpweb-add-on-suite/`), and removes the files the package added. The data folder is kept; delete it by hand if you no longer want it.

## Files changed in CQPweb

15 CQPweb files are replaced on 3.3.19 (r1918), 16 on 3.3.19 (r1924) and 21 on 3.3.20 (r1935). Each of this package's changes is marked `cqpweb-add-on-suite` in the code; the differences are in `patches/` (the package's changes, the same for every revision) and `fixes/<revision>/` (the fixes to CQPweb bugs of that revision), each marked `cqpweb-add-on-suite fix`. `restored-files.txt` lists files an earlier version of the package changed and this one no longer does; the package carries CQPweb's unchanged original of each, so installing this version puts the original back. `core/<revision>/files/` holds the finished files for each revision, `core/<revision>/originals.sha256` the checksums of CQPweb's originals, and `core/<revision>/fingerprint.sha256` the checksums of every file of that revision, which the installer uses to tell which revision a server runs. `maintainer/cqpweb-add-on-suite-build-core.py` builds `core/<revision>/` from a copy of a CQPweb revision.

| File | Change |
|---|---|
| `lib/html-lib.php` | Skin, fonts and icons in every page's head; top bar; the footer's credit line; version tags on scripts and stylesheets; page framer fixes; site footer; news link in the menus; editing and deleting system messages |
| `lib/main-home-ui.php` | The new home page |
| `lib/admin-home-ui.php` | The new admin pages and menu entries |
| `lib/general-lib.php` | Sending e-mail through the SMTP server, when switched on |
| `lib/environment.php` | Maintenance mode check; American spelling in two labels |
| `lib/exiterror-lib.php` | The waiting page instead of "Too many database processes!" |
| `lib/db-lib.php` | Removes the stale database record when all slots are busy |
| `lib/concordance-ui.php` | The Case-sensitive box and the bare-word conversion |
| `lib/query-forms.php` | Default query type; tutorial box; CQP manual link |
| `lib/query-home-ui.php` | "Tutorials" in the corpus menu |
| `lib/useracct-act.php` | The password rule; the message after signing up; account activation while logged in |
| `lib/useracct-forms.php` | Sign-up notice, password rule text, doubled label |
| `lib/info-forms.php` | Embedded pages shown in full; https links |
| `jsc/useracct-create.js` | The sign-up form's password check works (it used an undefined variable) |
| `lib/sql-lib.php` | 3.3.19 (r1924) and 3.3.20 (r1935) only: the general collation is preferred to language-specific ones (MariaDB); the collation parser's typing error (`utfmb4`) fixed |
| `lib/plugins/builtin/CorpusInstaller/BasicVrtInstaller.php` | Building a user corpus works (it called a function PHP does not have) |
| `bin/upgrade-database.php` | 3.3.20 (r1935) only: the 3.3.19 to 3.3.20 database upgrade works |
| `lib/admin-install-lib.php` | 3.3.20 (r1935) only: a corpus indexed from its source files gets its collation |
| `lib/corpus-lib.php` | 3.3.20 (r1935) only: changing a corpus's case or accent setting updates that corpus's collation, and only that corpus's |
| `lib/corpus-act.php` | 3.3.20 (r1935) only: saving the case and accent setting gives a corpus without a collation its collation |
| `lib/usercorpus-lib.php` | 3.3.20 (r1935) only: creating a user corpus works |

The other files are new: `lib/cqpweb-add-on-suite/`, `css/cqpweb-add-on-suite/`, `adm/cqpweb-add-on-suite-act.php`, and the public pages `help-center.php`, `news.php`, `page.php`, `documentation.php` and `cqpweb-add-on-suite-asset.php`.

## Licenses

- cqpweb-add-on-suite is free software under the GNU General Public License, version 2 ([LICENSE](LICENSE)), the license of CQPweb itself. The CQPweb files it includes are CQPweb's, by Andrew Hardie and the CWB development team, with the changes listed above.
- The fonts in `fonts/google/` are under the SIL Open Font License 1.1; each family's folder has its `OFL.txt` with its copyright notice.
- `css/cqpweb-add-on-suite/google-fonts.json` lists the Google Fonts family names and categories, taken from Google Fonts' public metadata.

## Changelog

- 1.2.0: renamed CQPweb Add-on Suite (`cqpweb-add-on-suite`, formerly CQPweb-New-UI); the installer moves a site installed under the former name, with its own files, data folder and backups. The credit line at the bottom of every page links CQPweb to its home page and names this package and its version, linked to this repository. The Case-sensitive box now also folds literal (`%l`) values, and several flag groups after one value no longer reach CQP as a syntax error. Fixed in CQPweb's VRT installer (all supported revisions): building a user corpus stopped at a call to `array_first_key()`, which PHP does not have. The README's upgrade steps name CQPweb's configuration file correctly (`lib/config.php`). Removing the package never puts back another program's copy of a CQPweb file (as when the package was installed over an earlier add-on): every restored CQPweb file is checked against CQPweb's checksums, and CQPweb's own comes from another backup or from Subversion. Folders chosen at installation are kept when the package is removed and put back (before, the reinstallation used the default folders unless every option was given again). Removing the package no longer deletes a CQPweb file that a later version of the package replaced for the first time: it is put back from the backup that holds CQPweb's original. On MariaDB, the installer has CQPweb choose its preferred collations again, so new corpora no longer get a Croatian collation (with a fix to a typing error in CQPweb's collation parser, without which version 1.1.0's change made MySQL sites prefer `utf8mb4_unicode_520_ci`); corpora set up before are listed, and `tools-refresh-collations.php --fix-corpora` rebuilds their frequency tables (or builds them, for a corpus indexed on unfixed 3.3.20); the 3.3.19 to 3.3.20 database upgrade stores collation names the way CQPweb chooses them. Tested on MySQL 8.0 and MariaDB 10.11. Each fix to CQPweb is marked `cqpweb-add-on-suite fix`, and CQPweb's versions are written with their revisions, such as 3.3.20 (r1935).
- 1.1.0: works with CQPweb 3.3.20 (revision 1935) and 3.3.19 revision 1924, as well as revision 1918. The package carries its copies of CQPweb's files for each revision, and the installer finds which revision a server runs by comparing every CQPweb file, so it never puts files of another revision in place. Backups record the revision, and `--uninstall` uses only a backup made on the revision the server runs. Fixes to CQPweb 3.3.20: the database upgrade from 3.3.19, frequency lists for new corpora, changing a corpus's collation, creating user corpora, and (also on revision 1924) the Croatian collation chosen on MariaDB 10.10 and later. A section explains how to upgrade CQPweb from 3.3.19 to 3.3.20 with this package installed.
- 1.0.4: upgrading from an earlier version no longer needs `--accept-modified`: the installer recognizes the files of every earlier version, and `--uninstall` also removes files added by later versions. After signing up, the page says that the account must be activated with the link in the e-mail just sent; opening an activation link while logged in shows the result instead of "Sorry, but that is not a valid menu option".
- 1.0.3: a site's own code can be kept in `lib/cqpweb-new-ui/local-hooks.php`, run on every page and never touched by the installer.
- 1.0.2: tested on a CQPweb 3.3.19 server with MySQL 8.0, Apache 2.4 and ModSecurity with the OWASP Core Rule Set. Fixed: saving the Help page's links with an entry missing from the request hid that entry; CQPweb's sign-up password check script (`jsc/useracct-create.js`) is now patched, so it no longer stops with an error; the links at the bottom of every page are centered (CQPweb gave them the width of its side menu); web-address fields are styled like the other fields; the test-message box no longer suggests the stand-in address CQPweb's setup script gives superusers; the installer is run with `python3`, since a download from GitHub does not keep its permission to run.
- 1.0.1: the Personalization, E-mail, Maintenance mode and System messages pages, and the Help page section of the Appearance page, send their fields base64-encoded, so that saving them is not blocked by a web application firewall (ModSecurity with the OWASP rules reads links, tags and passwords in a request as an attack).
- 1.0.0: first public release.
