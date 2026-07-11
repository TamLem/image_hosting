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
php artisan image-service:admin:create --email=admin@example.com --name="Administrator"
php artisan storage:link
php artisan image-service:check
php artisan serve
```

The default local environment uses SQLite. Configure a local MySQL or MariaDB
database before integration testing production migrations.

`php artisan db:seed` creates the ecommerce-compatible variants only. The admin
user is created explicitly so deployment scripts can safely rerun reference
seeds without changing privileged accounts:

```bash
php artisan image-service:admin:create --email=admin@example.com --name="Administrator"
```

The admin password is generated and printed once; store it when the command
runs.

Then open `http://127.0.0.1:8000/admin`. The admin UI supports login, dashboard
counts, asset browsing/filtering in table or gallery mode, manual upload, asset
detail/soft-delete, database-backed variant create/edit/enable/disable forms,
and API client management.

Create service API credentials from Admin → API clients or with:

```bash
php artisan image-service:api-client:create --name="Consumer Local" --client-id=consumer-local
```

Generated admin passwords and API bearer secrets are shown once. Only password
hashes and bearer-token SHA-256 hashes are stored.

## Verification

```bash
composer test
vendor/bin/pint --test
php artisan image-service:check
```

## Service usage

Consumer API and browser-direct upload guidance is documented in
[`docs/SERVICE_USER_GUIDE.md`](docs/SERVICE_USER_GUIDE.md). It covers
service-authenticated upload intents, browser raw `PUT` uploads, source WebP
responses, on-demand variant URLs, admin browser uploads, rendering URLs, and
common error handling.

## Operations

Uploaded assets store only the normalized source WebP by default and return the
upload response with the asset marked `ready`. Named WebP variants are generated
on demand the first time their public variant URL is requested, then cached as
files. Administrators can also manually generate one variant or all variants
from the asset detail page.

Expired or abandoned uploads are cleaned up by:

```bash
php artisan image-service:cleanup-uploads
```

The command marks expired pending uploads as failed, marks stale uploading
assets as failed after 30 minutes by default, and removes temporary/source/partial
public files for those failed uploads. It is scheduled every ten minutes through
Laravel's scheduler. Use `--dry-run` to inspect candidates without changing
metadata or files.

Configure one Plesk scheduled task to run Laravel's scheduler every minute:

```bash
php artisan schedule:run
```

The scheduler is only needed for cleanup tasks. Normal variant generation is
request-driven and does not depend on cron, SSH, or queue workers.

If Laravel Toolkit's Scheduled Tasks tab cannot run the scheduler directly, use
the wrapper script:

```bash
PHP_BIN=/opt/plesk/php/8.3/bin/php bash scripts/schedule-run.sh
```

Health endpoints:

- `GET /health/live` checks that Laravel can serve requests.
- `GET /health/ready` checks the database, image storage disks, and a real
  WebP encode/decode round trip through Imagick or GD.

## Plesk

Deploy through Laravel Toolkit with PHP 8.3. In Plesk, open **Websites &
Domains**, select the domain, open **Hosting & DNS > Hosting**, and inspect the
**Document root** field. It must point to this repository's `public` directory
(for example, `/var/www/vhosts/example.com/httpdocs/public`), not the
repository root or `public/public`. Save the setting if it is different.
Then configure production environment variables in the Toolkit.

After updating application files, run Composer from Laravel Toolkit if
dependencies changed. Then run the app-level deployment command:

```bash
php artisan image-service:deploy --force
```

For a deliberate fresh database reset:

```bash
php artisan image-service:deploy --fresh --force
```

If shell scripts are available, this wrapper remains usable:

```bash
bash scripts/deploy-plesk.sh
```

If the shell `php` binary is not PHP 8.3, pass the Plesk PHP binary explicitly:

```bash
PHP_BIN=/opt/plesk/php/8.3/bin/php bash scripts/deploy-plesk.sh
```

The script runs maintenance mode, optimized production Composer install,
migrations, ecommerce variant seeding, `storage:link`, Laravel cache rebuilds,
and `image-service:check`.

Before exposing `/admin`, seed variants, create a database admin user, and
create the required database-backed API clients:

```bash
php artisan image-service:admin:create --email=admin@example.com --name="Administrator"
php artisan image-service:api-client:create --name="Consumer Production" --client-id=consumer-production
```

Admin login no longer uses environment-loaded username/password credentials.

Recommended PHP/Plesk upload limits:

```ini
upload_max_filesize = 10M
post_max_size = 12M
memory_limit = 256M
max_execution_time = 60
max_input_time = 60
```

Admin and consumer uploads use the same browser-direct raw `PUT` upload path.
That avoids Laravel multipart file handling for admin uploads, but the web
server, PHP/FastCGI, and hosting provider request-body limits still need to be
high enough for the configured `IMAGE_MAX_UPLOAD_KIB` value.

Generated public variants are cached in `storage/app/public/images/assets`, but
consumers should use the variant URLs returned by the API:

```text
/images/assets/{asset}/{variant}.webp
```

The normalized source preview is served as:

```text
/storage/images/assets/{asset}/source.webp
```

For the default Apache/Plesk setup, deployment creates a `public/images`
symlink to the generated image directory. Existing variant files at the URL
above are therefore served directly by Apache, while missing variants still
fall through to Laravel for on-demand generation.

For the default Apache/Plesk setup:

1. in Plesk, open **Websites & Domains > Hosting & DNS > Hosting** and confirm
   **Document root** ends in `/public` exactly once
2. run `php artisan storage:link`
3. let deployment create the `public/images` image link, or create it manually:
   `ln -s "$(pwd)/storage/app/public/images" public/images`
4. set `IMAGE_PUBLIC_URL="${APP_URL}/storage/images/assets"` for source URLs and
   internal cached-file metadata unless the domain has a custom static alias
5. keep `AllowOverride` enabled so `public/.htaccess` applies static image
   asset headers
6. run `php artisan image-service:check` after deployment

If Plesk is configured with a custom static alias such as `/assets`, point it to
`storage/app/public/images/assets` and set `IMAGE_PUBLIC_URL` to that public
base URL. Public variant URLs still use `/images/assets/{asset}/{variant}.webp`
so missing variants can be generated and cached by Laravel.
