# Lead CRM — backend (PHP API)

Every piece of server code: the API, the installer, and the folder uploaded files are saved in.

## Needs
PHP 8.0 or newer (8.1+ recommended) with `pdo_mysql`, `mbstring`, `json`, `fileinfo`.
`gd` is optional and only resizes large poster images.

## Where it goes
Upload everything in this folder into a `backend` folder inside your site folder:

```
public_html/backend/api/        the API
public_html/backend/install/    the installer (delete after setup)
public_html/backend/uploads/    posters, screenshots, call recordings
```

Any other folder name works too, as long as the frontend's `config.js` points at it.

## Set it up (choose one)

**A. Installer (easiest).** Open `https://your-site/backend/install/` in a browser, fill in the
database name, user and password, and the first admin. It creates the tables and writes the settings.
Delete the `install` folder when it says Installed.

**B. By hand.** Import the SQL from the database folder in phpMyAdmin, then copy `.env.example` to
`api/config/.env` and fill in `DB_NAME`, `DB_USER`, `DB_PASS`. No installer needed.

## Permissions
`uploads/` (with `ads`, `screens`, `recordings`) and `api/logs/` must be writable by PHP —
755 for folders and 644 for files on most hosts, 775 if yours needs it.
`api/config/` must be writable while the installer runs.

## Settings
All settings live in `api/config/.env` (see `.env.example`) or in `api/config/config.php` written by
the installer. Nothing secret is in the source code.

- `DB_*` — database connection
- `APP_TIMEZONE` — default `Asia/Kolkata`; decides "today", poster expiry and next-call dates
- `APP_ALLOWED_ORIGINS` — only when the frontend is on another domain; comma separated
- `APP_DEBUG` — leave off on a live site

## Security
Errors are written to `api/logs/app.log` and never shown in the browser. `.htaccess` blocks
`api/config`, `api/helpers`, `api/logs`, dot-files, and any script inside `uploads/`.
On Nginx add the same rules: deny `/api/(config|helpers|logs)/`, deny `/\.`, deny `\.php` under `/uploads/`.
Sign-in uses a token in the `Authorization` header, so there is no session cookie to steal.
