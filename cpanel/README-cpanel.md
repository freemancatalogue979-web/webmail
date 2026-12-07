# Putting the drill on cPanel (or any PHP host)

cPanel hosting **is** a server: PHP and MySQL run on it. The FastAPI backend
is not needed there — the `cpanel/` folder holds a small PHP version of the
same API, and the pages themselves do not change.

The only difference between the two hosts is one small file: `config.js`
tells the pages which API to talk to.

## What ends up where

```
public_html/
├── index.html, error_a.html, error_b.html, assets/, bots/   the pages
├── app.js, admin.html, admin.js, config.js                   the scripts
├── api/                                                       the PHP API
├── admin.php                                                  the panel
├── config.php                                                 your settings
├── install.php                                                one-time setup
└── storage/                                                   the submissions
```

## Steps

**1 — Upload the pages.** In cPanel → *File Manager* → `public_html`, upload
the **contents** of `html/`: `index.html`, `error_a.html`, `error_b.html`,
`assets/`, `bots/`, `app.js`, `admin.html`, `admin.js`, `config.js`,
plus `config.html` and `function.html`.
(Quickest: zip `html/` on your computer and use *Extract here* in File
Manager — the `html/` folder itself must not stay as a sub-folder, or the
relative asset paths break.)

**2 — Upload the PHP part.** Upload the **contents** of `cpanel/` into the
same `public_html`: `api/`, `admin.php`, `config.php`, `install.php`,
`.htaccess`, `storage/`. Then upload `cpanel/config.js` **over**
`html/config.js` — that is the file that points the pages at the PHP
endpoints instead of the FastAPI ones.

**3 — Settings.** Open `config.php` and set:

| Setting | What it is |
|---|---|
| `admin_password` | the password of the panel (default `admin`) |
| `driver` | `'file'` (no database) or `'mysql'` |
| `db.host` / `db.name` / `db.user` / `db.password` | only for `mysql` |
| `telegram_token` / `telegram_chat_id` | optional; the panel can set them too |
| `storage_dir` | where the submissions are written |

**4 — Install.** Open `https://votre-domaine/install.php` **once**. It checks
PHP, the storage folder and the database, and creates what is missing. Check
that everything is green, then **delete install.php**.

**5 — Use it.**

- participant: `https://votre-domaine/`
- administrator: `https://votre-domaine/admin` — the password is filled in
- the *Telegram* tab of the panel switches the arrival notifications on

## If you prefer MySQL

1. cPanel → *MySQL Databases* → create a database and a user, give that user
   all rights on that database.
2. Fill `db.name` (usually `cpaneluser_dbname`), `db.user`
   (`cpaneluser_dbuser`) and `db.password` in `config.php`; the host is
   almost always `localhost`.
3. Put `driver => 'mysql'` and open `install.php` once — it creates the
   `submissions` table. Delete `install.php` afterwards.

## Notes

- If `/admin` does not open, use `/admin.php`: the `.htaccess` rules need
  `mod_rewrite`, which almost every cPanel has, but not all of them.
- The file driver rewrites the whole list on every change — fine for a drill
  with a few hundred submissions; switch to MySQL for a bigger one.
- The `storage/` folder is protected by its own `.htaccess`. If your host
  ignores `.htaccess`, move the folder **above** `public_html` and point
  `storage_dir` at it.
- The panel is protected by a password, not by anything else. On a public
  host, put it behind an IP allow-list or a password-protected folder.
- PHP answers the participant **before** sending the Telegram message, so
  nobody waits for it.
- The static mode also works on cPanel and needs no PHP at all:
  `index.html?mode=local` and `/admin.html?mode=local` — but then only the
  same browser sees the submissions.
