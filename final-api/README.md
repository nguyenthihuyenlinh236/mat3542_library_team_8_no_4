# PHP API runtime

The instructor starter in `docs/final-api/` is kept unchanged. Runtime helpers
used by the application live under this directory.

## Local development

PHP reads database and CORS settings from process or web-server environment
variables. `.env.example` documents the required names; PHP does not load that
file automatically. Set real values outside the repository and never commit
credentials.

Use the project-required PHP 8.6.x runtime with `pdo_mysql` and `mbstring`.
Set `DB_HOST`, `DB_PORT`, `DB_NAME`, and `DB_USER` in the current terminal or
web-server configuration. Set `DB_PASSWORD` through the local secret manager
or protected process configuration; do not put a real password in a command,
`.env.example`, or the repository.

Required database settings: `DB_NAME` and `DB_USER`. Optional settings:
`DB_HOST` (defaults to `127.0.0.1`), `DB_PORT` (defaults to `3306`),
`DB_PASSWORD` (defaults to empty), `DB_TIMEZONE` (defaults to `+07:00`), and
`CORS_ALLOWED_ORIGINS` (defaults to the local Vue origins in `.env.example`).
Use a dedicated application account with only the permissions the app needs.

After setting these variables in the current terminal or web-server
configuration, run the development server from this directory:

```powershell
# Run from the repository root; replace placeholders with local, non-secret values.
$env:DB_HOST = '127.0.0.1'
$env:DB_PORT = '3306'
$env:DB_NAME = '<database name>'
$env:DB_USER = '<least-privilege application account>'
$env:DB_TIMEZONE = '+07:00'
$env:CORS_ALLOWED_ORIGINS = 'http://localhost:5173,http://127.0.0.1:5173'
# Set DB_PASSWORD separately through protected process or web-server configuration.
Set-Location final-api
php -v
php -c ..\runtime\php.ini -S 127.0.0.1:8000 -t .
```

The PHP built-in server is for local development only; do not expose it to a
public network. The Vue API base for this local setup is
`http://127.0.0.1:8000/app/controller/`.

## Categories — WEB-016

`app/controller/categories.php` uses the shared Auth helper from WEB-009:
every request requires `require_admin()`, and deletion also requires
`require_csrf()`. Until that dependency is integrated, the endpoint fails
closed; do not remove the auth requirement to test or demonstrate the page.

- `GET categories.php?q=...&page=1&per_page=10`: code/name substring search,
  literal `%`/`_`, descending ID, `data.items` with
  `id,code,name,sort_order,book_count` and the starter `data.pagination`.
  Default page size is 10, allowed values are 10 and 20.
- `POST categories.php?action=delete` with JSON `{ "id": 123 }`: 200 when
  deleted, 404 if missing, 409 with “Thể loại đang có sách, không thể xóa.”
  if the books FK restricts deletion. The database enforces the check
  atomically, including concurrent book creation.
- Creation/detail/update are not implemented by WEB-016.

Model integration checks use a disposable MySQL database with the six-table
schema already imported. Set `WEB016_TEST_DSN`, `WEB016_TEST_USER`, and
`WEB016_TEST_PASSWORD` outside source, then run:

```sh
php -c runtime/php.ini final-api/tests/categories.php
```

Run from the repository root. The test adds its own fixtures in a transaction
and rolls them back; it does not import/drop a schema or prove protected
HTTP/UI integration. Never point it at a database used by the team.
