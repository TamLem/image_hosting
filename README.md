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
php artisan db:seed
php artisan storage:link
php artisan image-service:check
php artisan serve
```

The default local environment uses SQLite. Configure a local MySQL or MariaDB
database before integration testing production migrations.

`php artisan db:seed` creates the ecommerce-compatible variants and an initial
database admin user. The admin password is generated and printed once; store it
when the seeder runs. If you only need to create the initial admin later, run:

```bash
php artisan db:seed --class=AdminUserSeeder
```

Then open `http://127.0.0.1:8000/admin`. The admin UI supports login, dashboard
counts, asset browsing/filtering in table or gallery mode, manual upload, asset
detail/soft-delete, database-backed variant create/edit/enable/disable forms,
and API client management.

Create service API credentials from Admin → API clients. The generated bearer
secret is shown once and only its SHA-256 hash is stored.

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

Before exposing `/admin`, seed or provision a database admin user and create the
required database-backed API clients from the admin UI. Admin login no longer
uses environment-loaded username/password credentials.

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
