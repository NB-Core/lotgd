# Installing on Shared Webspace

This guide installs Legend of the Green Dragon on ordinary shared hosting:
a hosting package with a control panel, FTP access, PHP and a MySQL database.
It needs no command line, no Composer and no Docker. If you run your own
server, [Docker](Docker.md) is the easier route.

## What you need

- **PHP 8.3 or newer** with the extensions `mysqli`, `pdo_mysql` and
  `mbstring`. Hosting panels usually let you pick the PHP version per domain
  and switch extensions on under "PHP settings". The installer checks all of
  this first and tells you what is missing.
- **A MySQL 8 or MariaDB 10.6+ database**, with its host name, database name,
  user name and password. Create it in your hosting panel. The installer can
  create the database itself only if your database user is allowed to, which
  on shared hosting it usually is not.
- **Apache**, which almost every shared host runs. The game protects its
  internal files with the `.htaccess` file it ships with. On an Nginx host,
  ask your provider to apply the rules listed at the end of `.htaccess`.
- **An FTP program** such as [FileZilla](https://filezilla-project.org/), or
  the file manager in your hosting panel.

## 1. Download the game

On the [project page](https://github.com/NB-Core/lotgd), click the green
**Code** button and choose **Download ZIP**. This always gives you the
current version, including everything the game needs to run. You do not need
a release or Composer.

Unpack the ZIP on your computer. You get one folder, named after the project
and the branch you downloaded (`lotgd-master` for the default branch). The
files inside it are the game.

> **Do not delete anything, especially not from `vendor/`.** That folder holds
> the libraries the game is built on. It looks like developer clutter, but
> without it no page loads.

## 2. Choose where the game lives

Decide on the web address first:

- **Its own domain or subdomain** (`https://game.example.com/`): point it at
  an empty folder in the hosting panel and upload the game into that folder.
- **A subfolder** (`https://example.com/lotgd/`): create the folder inside
  your web root (often named `public_html`, `htdocs` or `www`).

Also create a second, empty folder **next to** the web root, not inside it.
The game keeps its data cache there. The cache contains game settings,
including the mail password, so it must not be reachable from the web:

```text
/                      <- what your FTP program shows as the top level
├── public_html/       <- web root
│   └── lotgd/         <- the game (for a subfolder install)
└── lotgd-cache/       <- data cache: next to the web root, not inside
```

Note the full path of `lotgd-cache`. Hosting panels usually show it, for
example `/home/yourname/lotgd-cache` or `/var/www/web123/lotgd-cache`. The
path your FTP program shows is often shortened and not the full one. If your
hosting gives you no folder outside the web root, you can leave the cache
off during installation. The game works without it, only somewhat slower.

## 3. Upload

Upload the **contents** of that folder, not the folder itself, into the
game folder.

- **Fastest:** if your hosting panel's file manager can extract ZIP files,
  upload the ZIP and extract it there, then move the contents of
  the unpacked folder up one level.
- **With FTP:** upload the contents of the folder. There are several thousand
  small files, so this takes a while. When it finishes, check FileZilla's
  **Failed transfers** tab. It must be empty. If it is not, upload those
  files again. A single missing file breaks the game in ways that are hard to
  trace. The installer checks this too: if a file the game needs is missing,
  its first page names it instead of starting.

Make sure `.htaccess` arrived. Files whose names start with a dot are hidden
by many programs. In FileZilla, use **Server → Force showing hidden files**
and look for it in the game folder.

## 4. Run the installer

Open `installer.php` in your browser, for example
`https://game.example.com/installer.php`. It walks you through these steps:

1. **Welcome, License Agreement:** read and accept.
2. **Database Connection Information:** enter the host, user name, password
   and database name from your hosting panel. The host is often `localhost`,
   but many hosts give a separate name such as `sql123.example.net`. Use
   exactly what the panel shows.

   The same page asks about the **data cache**. Choose *Yes* and enter the
   full path of the `lotgd-cache` folder from step 2, without a trailing
   slash. If you have no folder outside the web root, choose *No*.
3. **Testing the Database Connection:** the installer tests what your
   database user may do and whether the cache folder is writable. Fix
   anything marked **Fail** before continuing.
4. **Writing your dbconnect.php file:** the installer saves the database
   settings in `dbconnect.php` in the game folder. On most shared hosting PHP
   runs as your own account and this just works. If the installer reports
   *Database configuration target not writable*, give the game folder write
   permission with your FTP program (FileZilla: right-click the folder →
   **File permissions** → `775`; only if that does not help, `777`) and
   reload the page. As soon as the installer has written `dbconnect.php`,
   set the folder back to `755`. Do not upload an empty `dbconnect.php`
   instead: the installer then assumes the database is already configured.
5. **Examine Database:** the installer looks at the existing tables. On an
   empty database just go on. If the database is shared with another program,
   enter a table prefix such as `logd_` and submit it. If it warns about table
   conflicts, do not confirm unless those tables may be overwritten.
6. **Install Type:** choose a new installation, unless you are upgrading an
   older game.
7. **Manage Modules:** keep the suggested choices unless you know you want
   something else. Modules can be switched on and off later in the game.
8. **Running Database Migrations:** creates the tables. This can take a
   minute.
9. **Superuser Accounts:** create your administrator account. Use a strong
   password, because this account can change everything.
10. **All Done!:** click **Delete installer.php now**. If that fails, delete
   `installer.php` by FTP.

The game refuses to run until `installer.php` is gone, so that the installer
is not left reachable on a live game.

## 5. Check the protection

Open these addresses in your browser, using your own game address. Every
one must answer **403 Forbidden** (or your host's "Access denied" page):

- `https://game.example.com/composer.json`
- `https://game.example.com/vendor/autoload.php`
- `https://game.example.com/cron.php`

If one of them shows content, offers a download or shows a blank page, it
is not blocked:

- **`composer.json` or `cron.php` not blocked:** your server is not reading
  `.htaccess`. Check that the file was uploaded (step 3). If it was, ask your
  provider to allow `.htaccess` overrides (`AllowOverride All`) for your web
  space.
- **Only `vendor/autoload.php` not blocked:** `.htaccess` is read, but the
  Apache module `mod_rewrite`, which the folder rules need, is switched off.
  Ask your provider to enable it.

Do not open the game to players until all three addresses are blocked.

## 6. First settings

Log in with the administrator account. In the **Superuser Grotto**, open
**Game Settings**:

- **Server URL** and **Admin Email:** set them to your game's address and
  your mail address.
- **Mail:** the game sends registration and password mails. With no SMTP
  password set, it hands mail to the server's own mail program, which many
  hosts support but whose mail often ends up as spam. For reliable mail, use a
  mailbox your hosting provides (for example `noreply@example.com`):
  - **SMTP Hostname**, **SMTP Username**, **SMTP Password:** as your provider
    lists them for that mailbox.
  - **SMTP Auth:** *Yes*. Port and encryption are applied only with this on.
  - **SMTP Secure mechanism:** `tls` (this is STARTTLS), and **SMTP port:**
    `587`. These are the defaults. The list has no choice for implicit TLS on
    port 465.

  Save, then use **Test SMTP settings** in the menu. It sends a test mail to
  the Admin Email address.

## Things you do not need

- **A cron job.** The daily maintenance (new day, cleaning up old data) runs
  by itself when the first player of the day visits. Cron is an option for
  busy servers, not a requirement. The setting is "Let the newday-runonce run
  via a cronjob", and it is off by default. If you turn it on, let your hosting
  panel run `php /full/path/to/cron.php 15` once a day. The number selects the
  tasks: `1` new day, `2` database maintenance, `4` comment cleanup, `8` expiry
  of old characters (`16` relays realtime events). Call it as a PHP
  command, not as a web address: `.htaccess` blocks that. Use the setting and
  the cron job only together: with the setting off, a frequent cron job stops
  the built-in daily maintenance from running.
- **Composer or SSH.** Everything the game needs is in the ZIP.

## Updating later

1. Back up the database (hosting panel) and your `dbconnect.php`.
2. Download the ZIP again (step 1) and upload its contents over the old ones.
   Your `dbconnect.php` is not part of the download, so it stays as it is.
   The same goes for modules you added yourself. `.htaccess` is replaced, so
   repeat any change you made to it.
3. Delete `installer.php` from the game folder, or do not upload it in the
   first place. An installed game does not need it for updates, and the
   game refuses to run while the file is there.
4. Open the game. The first page after the update brings the database up to
   date by itself, which can take a moment; anyone else who visits meanwhile
   sees a short "upgrade in progress" page. The superuser **Diagnostics** page
   shows under *Pending migrations* whether anything is left, and can apply it.

   If the upload is not complete yet, or skipped files, the game does not
   touch the database. Visitors see the "upgrade in progress" page, which
   names the missing files, and the game continues by itself once they have
   arrived. The **Diagnostics** page shows the same under *Shipped files*.

Updating from a 1.x version is different: that still goes through
`installer.php`, which converts the old database. See
[UPGRADING.md](../UPGRADING.md).

Read [UPGRADING.md](../UPGRADING.md) before each update. It lists anything you
have to do by hand.

## When something goes wrong

- **Blank page or "500 Internal Server Error":** your hosting panel has an
  error log for the domain. Its most recent entries usually name the problem.
  The most common causes are an old PHP version and a missing file from an
  incomplete upload.
- **The installer lists a missing extension:** switch it on in the panel's PHP
  settings, then reload the page.
- **Installer and error log:** the installer writes `install.log` into
  `install/errors/` if it can, otherwise into the server's temporary folder
  under `lotgd_install/`. Failures from very early in a page load go to
  `logs/bootstrap.log`.
- **Error pages look plain in a subfolder install:** `.htaccess` points its
  error pages at `/errors/…`. For a game in `/lotgd/`, change those lines to
  `/lotgd/errors/…`. This is cosmetic. The blocking works either way.
