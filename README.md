# Image Storage Service

Laravel service for provider-neutral image upload, processing, storage, and
delivery. The implementation follows `tech_spec.md` and
`IMPLEMENTATION_PLAN.md`.

## Requirements

- PHP 8.3 or newer
- Composer 2
- MySQL or MariaDB for deployed environments
- Imagick with WebP support, or GD with WebP support
- Node.js and npm for administration UI assets

## Local setup

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan storage:link
php artisan image-service:check
php artisan serve
```

The default local environment uses SQLite. Configure a local MySQL or MariaDB
database before integration testing production migrations.

For local admin access, set a password before starting the app:

```dotenv
IMAGE_ADMIN_USERNAME=admin
IMAGE_ADMIN_PASSWORD=change-me-locally
```

Then open `http://127.0.0.1:8000/admin`. The admin UI is intentionally simple:
it supports login, dashboard counts, asset browsing/filtering, manual upload,
asset detail/soft-delete, and database-backed variant create/edit/enable/disable
forms.

## Verification

```bash
composer test
vendor/bin/pint --test
php artisan image-service:check
```

## Operations

Expired or abandoned uploads are cleaned up by:

```bash
php artisan image-service:cleanup-uploads
```

The command marks expired pending uploads as failed, marks stale uploading
assets as failed after 30 minutes by default, and removes temporary/source/partial
public files for those failed uploads. It is scheduled every ten minutes through
Laravel's scheduler. Use `--dry-run` to inspect candidates without changing
metadata or files.

Health endpoints:

- `GET /health/live` checks that Laravel can serve requests.
- `GET /health/ready` checks the database, image storage disks, and a real
  WebP encode/decode round trip through Imagick or GD.

## Plesk

Deploy through Laravel Toolkit with PHP 8.3. Set the application document root
to `public/`, configure production environment variables in the Toolkit, and
run the standard optimized Composer install, migrations, storage link, and
Laravel cache commands from its deployment script.

Set these production-only values before exposing `/admin`:

```dotenv
IMAGE_ADMIN_USERNAME=...
IMAGE_ADMIN_PASSWORD=...
```

If `IMAGE_ADMIN_PASSWORD` is empty, admin login is disabled.

Generated public variants are written to `storage/app/public/images/assets` and
served through Laravel's public storage symlink as:

```text
/storage/images/assets/{asset}/{variant}.{webp|jpg|png}
```

For the default Apache/Plesk setup:

1. keep the document root pointed at `public/`
2. run `php artisan storage:link`
3. set `IMAGE_PUBLIC_URL="${APP_URL}/storage/images/assets"` unless the domain
   has a custom static alias
4. keep `AllowOverride` enabled so `public/.htaccess` applies immutable cache
   and `nosniff` headers to generated assets
5. run `php artisan image-service:check` after deployment

If Plesk is configured with a custom static alias such as `/assets`, point it to
`storage/app/public/images/assets` and set `IMAGE_PUBLIC_URL` to that public
base URL.
