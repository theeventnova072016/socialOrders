# Installation and local development

## Requirements

- PHP 8.4.1 or newer, with `bcmath`, `pdo_mysql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `fileinfo`, and `json` enabled. The repository's PHPUnit configuration uses SQLite in memory, so `pdo_sqlite` is also needed to run tests.
- Composer 2.
- Node.js 22 or newer and npm.
- MySQL 8 for the application database. Redis is optional; Laravel's database-backed cache/queue defaults provide a fallback.
- A mail transport for delivering verification and password-reset messages. `MAIL_MAILER=log` is suitable for local inspection only.

This workspace has PHP 8.4.28 with the required database extensions and PHP 8.5.13. Its shell's plain `php` command resolves to PHP 8.1.34; use the explicit PHP 8.4 binary for project commands unless your shell is configured to use a supported version.

## Install

Create a MySQL database and account for SocialOrder, then configure the local `.env` file with that database and a delivery-capable mail transport. Do not place production credentials in `.env.example`.

```sh
cp .env.example .env
php8.4 /usr/local/bin/composer install
php8.4 artisan key:generate
php8.4 artisan migrate
php8.4 artisan storage:link
npm ci
npm run build
php8.4 artisan serve
```

Open the local URL shown by `artisan serve`, register a merchant, and verify the email address. With `MAIL_MAILER=log`, inspect `storage/logs/laravel.log` for local verification/reset links.

`php artisan migrate` runs against the database configured in `.env`. Keep that separate from test data. Do not run `migrate:fresh` or `db:wipe` against a database containing user data.

## Tests and checks

```sh
php8.4 artisan test --compact
npm run build
php8.4 vendor/bin/pint --format agent
```

The test suite uses in-memory SQLite via `phpunit.xml`; it does not connect to the MySQL database in `.env`.

## Optional Redis

Redis is not required for Phase 1. To use it, set the Redis connection values in `.env` and select Redis for cache/queue as appropriate. The default database-backed cache and queue can be used on a small VPS without Redis.

## Ubuntu/Nginx deployment notes

- Point Nginx's document root at the application's `public/` directory.
- Use a PHP-FPM version that meets the Composer platform requirements and includes `pdo_mysql` and `bcmath`.
- Configure production `APP_KEY`, database credentials, HTTPS URL, secure session cookie settings, mail transport, and `APP_DEBUG=false` through the deployment environment.
- Run migrations as a controlled release step, build frontend assets, and ensure `storage/` and `bootstrap/cache/` are writable by the application user.
- Set up the public storage symlink with `php artisan storage:link` when product images are enabled.
- Configure queue workers if database-backed queued work is enabled, and configure backups/monitoring for the MySQL database.

No VPS configuration, deployment, or production operation is performed by these instructions.
