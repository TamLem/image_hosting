# Custom Image Storage Service — Implementation Plan

## Current Status

Last updated: 2026-06-26.

Completed:

- Phase 0 bootstrap and environment proof.
- Phase 1 metadata and reference foundation.
- Local PHP 8.3.31 setup with `gd`, `imagick`, `pdo_mysql`, and `sqlite3`.
- Laravel app scaffold, health endpoints, readiness probe, and image-service check command.
- Direct database-backed variants.
- Seeded initial ecommerce-compatible variants.
- Media asset, generated variant, and upload intent schema.
- Asset reference and deterministic storage path helpers.
- Service-authenticated upload intent creation.
- Idempotent intent creation scoped by service client and idempotency key.
- One-time upload token return with SHA-256 hash persistence.
- Upload-token validation on content upload.
- Deferred image ingestion and processing with canonical WebP publication during
  upload, automatic post-upload WebP-only variant generation,
  generated-variant metadata, and failed-upload cleanup.
- Asset read/delete API and default Plesk/static delivery configuration.
- Local static delivery smoke check for generated-asset bytes, content type, and
  missing generated-asset 404 behavior.
- Simple server-rendered admin UI with database-backed admin login, asset
  browsing, gallery view, manual upload, soft delete, DB-backed variant
  management, and API client management.
- Service-specific `.env.example` cleaned up to retain only required app,
  database, runtime, and image-service settings.
- Explicit database admin bootstrap command and removal of env-backed admin
  credential loading.
- Database-backed service API clients with hashed bearer secrets, create,
  rotate, enable, disable, revoke, last-used, and request-count tracking.

Verified:

- `php artisan test`
- `vendor/bin/pint --test`
- `composer validate --strict`
- `php artisan image-service:check`

In progress:

- Phase 3 ingestion and image processing. Upload now publishes a stripped,
  oriented canonical WebP immediately. Next change is to make variant generation
  automatically dispatched after upload while keeping heavy processing outside
  the blocking upload response.
- Phase 5 admin UI. Core pages and workflows are implemented and verified;
  retry/restore actions are implemented. Remaining work is one-click copy
  helpers, previews, and audit logging intentionally kept out of the first
  simple UI pass.
- Phase 8 operations. Environment example cleanup is complete; remaining
  operational work is deployment smoke checks, Plesk runtime verification, and
  backup/restore runbooks.

Next implementation targets:

1. Make post-upload variant generation automatic through a queued job with a
   scheduler-driven Plesk fallback.
2. Remove remaining JPG/PNG output-format fields and UI references from variant
   definitions, snapshots, processing, tests, docs, and seed data.
3. Add admin retire/delete controls for variant definitions.

## 1. Scope and Source of Truth

This plan implements the v1 service defined by `tech_spec.md`.

Where the two available specifications differ, v1 uses these decisions:

- Laravel on PHP 8.3 or newer
- MySQL or MariaDB
- local filesystem storage on Plesk
- browser-to-image-service uploads using short-lived authorization
- upload returns after source validation and canonical WebP publication; named
  variant processing is automatically dispatched after the response
- Imagick preferred, GD fallback
- WebP-only output in v1; no JPG/PNG fallback variants
- named variants generated after upload by a queued processor; the Laravel
  scheduler drains queued work on Plesk and also runs a reconciliation command
  for stuck `uploaded` assets
- database-backed variant definitions
- a simple server-rendered administration UI
- soft deletion without permanent purge
- legacy reference resolution, with historical migration deferred

The broader requirements in `CUSTOM_IMAGE_STORAGE_SERVICE_SPEC.md` remain the
post-v1 direction. In particular, AVIF, permanent purge, full reconciliation,
and bulk migration are not v1 launch requirements. Deferred processing is now a
v1 requirement. It should be implemented through Laravel jobs plus scheduled
queue draining rather than a long-running worker, because shared Plesk hosting
may not support persistent queue workers. The existing
`image-service:process-assets` command remains as a safety net and manual
recovery command, not the primary happy path.

## 2. Delivery Boundaries

The work is split across three deployable or repository boundaries.

### Image service

Owns:

- upload intents and upload authorization
- image validation and processing
- source and generated-file storage
- asset and variant metadata
- public variant delivery
- asset status and health endpoints
- soft deletion and abandoned-upload cleanup
- admin authentication and authorization
- admin user persistence, explicit bootstrap flow, password hashing, and session
  authentication
- API client/user management for service credentials
- asset browsing, inspection, upload, and lifecycle management
- table and gallery browsing modes for assets
- variant definition management

### Consumer application API

Owns:

- user authentication
- domain authorization and ownership rules
- server-to-server upload-intent requests
- validation of asset references during domain mutations
- persistence of `img:<asset-id>` references

### Consumer frontend

Own:

- the shared image reference parser and resolver
- the provider-neutral `HostedImage` component
- upload progress and error states
- blocking form submission until an asset is ready
- continued rendering of `cf:` and unprefixed legacy references

### Image-service admin UI

The image service includes a small operational UI for trusted administrators.
It is separate from consumer-facing UI and is not publicly accessible.

It owns:

- browsing and filtering assets in table and gallery views
- manually uploading assets for a selected owner user
- inspecting source metadata and generated variants
- copying asset references and public URLs
- soft-deleting, restoring, and retrying failed assets
- creating, editing, enabling, disabling, and previewing variants
- managing service API clients/users, credential rotation, and revocation
- viewing basic storage and processing health

Only the image-service repository is currently present. Consumer API and frontend
integration work must be applied in their respective repositories.

## 3. Proposed Image-Service Structure

```text
app/
  Console/Commands/
    CleanupExpiredUploads.php
  Enums/
    MediaAssetStatus.php
  Http/Controllers/
    Admin/
      AssetController.php
      DashboardController.php
      UploadController.php
      VariantController.php
    AssetController.php
    HealthController.php
    UploadContentController.php
    UploadIntentController.php
  Http/Middleware/
    AuthenticateServiceRequest.php
    ValidateUploadAuthorization.php
  Models/
    MediaAsset.php
    MediaAssetVariant.php
    MediaUploadIntent.php
    Variant.php
  Services/Media/
    AssetReference.php
    ImageInspector.php
    ImageProcessor.php
    StoragePublisher.php
    UploadAuthorization.php
    VariantRegistry.php
config/
  image_service.php
database/migrations/
resources/views/admin/
routes/
  api.php
  web.php
tests/
  Feature/Media/
  Unit/Media/
```

Controllers should coordinate requests only. Validation, token handling,
processing, path generation, and publication belong in dedicated services.

## 4. Data Model

### `media_assets`

Required columns:

| Column | Notes |
|---|---|
| `id` | ULID primary key; immutable and hard to enumerate |
| `owner_user_id` | Indexed external user identifier supplied by the consumer service |
| `variant_snapshot` | JSON snapshot of enabled variant definitions |
| `status` | Pending, uploading, uploaded, processing, ready, failed, or deleted |
| `original_filename` | Sanitized informational value |
| `detected_media_type` | Canonical media type; WebP for accepted uploads |
| `source_width` / `source_height` | Canonical oriented dimensions |
| `source_bytes` | Canonical WebP byte count |
| `source_checksum` | Canonical WebP SHA-256 |
| `source_storage_path` | Canonical WebP logical path |
| `public_base_path` | Public logical path |
| `failure_code` | Stable machine-readable code |
| `failure_detail` | Sanitized operational detail |
| `ready_at` / `deleted_at` | Nullable timestamps |
| timestamps | Laravel timestamps |

### `media_asset_variants`

Use one row per asset and variant name. Add a unique constraint on:

```text
(asset_id, variant_name)
```

Store width, height, byte count, checksum, storage path, public URL path, and
creation time. Output format is implicit WebP in v1.

For v1, generated variant rows are WebP only. Legacy JPG/PNG fallback rows are
not created for new uploads and should not be represented in the admin UI or
variant definition model.

### `media_upload_intents`

Store:

- asset ID
- owner user ID
- service client ID and idempotency key
- JSON snapshot of enabled variants
- SHA-256 hash of the random upload token
- declared filename, media type, and bytes
- expiry time
- used time
- creation time

Add indexes for expiry cleanup and asset lookup. Never persist the raw token.

### `variants`

Store one row per named variant:

- ULID primary key
- globally unique variant name
- width and height
- fit mode: `cover` or `contain`
- crop position, initially `center`
- allow-upscale flag
- WebP quality
- preserve-transparency flag
- display order
- enabled flag
- retired/deleted flag or timestamp

Do not store JPEG quality, PNG compression, or output-format switches in v1.
Validate dimensions and WebP quality ranges in both the service layer and admin
form requests. Variant names are restricted to safe lowercase slugs.

Edits apply only to future upload intents. Intent creation copies the applicable
active definitions into `media_upload_intents.variant_snapshot`, and the asset
keeps the same snapshot. Existing files are never regenerated or overwritten
unless an administrator explicitly retries processing for an asset.

The service selects all active, enabled variants for each upload. Retired
variants stay in the database for historical snapshots but are excluded from new
upload intents. Deleting a variant is allowed only when no existing asset
snapshot or generated row references it; otherwise the admin UI should retire it.
The consumer application decides how asset references are used in its own domain.

## 5. API Contract

### Service-authenticated routes

```text
POST   /api/media/uploads
GET    /api/media/assets/{asset}
DELETE /api/media/assets/{asset}
```

`POST /api/media/uploads`:

1. authenticate the consumer service
2. validate owner user ID, declared size, and idempotency key
3. create or return the idempotent asset and intent
4. generate a cryptographically random, single-asset upload token
5. persist only its hash
6. return `img:<asset-id>`, endpoint, token, and expiry

The service credential should be a rotatable bearer secret in v1. Add request
IDs and rate limiting. A signed-request scheme can replace it later without
changing the client contract.

### Browser upload route

```text
PUT /api/media/uploads/{asset}/content
```

The request includes the upload token in an authorization header and exactly
one file body. The route:

1. validates token, asset scope, expiry, and unused state
2. transitions `pending` to `uploading`
3. streams the request to a private temporary file
4. validates actual bytes, MIME type, dimensions, pixel count, frame count,
   decode success, and declared metadata consistency
5. corrects orientation and strips unnecessary metadata
6. generates a stripped, oriented canonical WebP
7. writes canonical WebP to public asset storage
8. records canonical metadata in a transaction
9. marks the intent used and asset `uploaded`
10. dispatches a variant-processing job after the upload transaction commits
11. returns the asset reference, canonical URL, and processing status

Raw upload bytes are temporary only and are deleted after canonical WebP is
published. Variant processing is deferred but automatic. The normal path is:
upload dispatches a job, the scheduler drains queued jobs on Plesk, the job
claims the uploaded asset, marks it `processing`, reads the canonical WebP,
generates all snapshot variants as WebP, records variant metadata, and marks the
asset `ready`. A scheduled reconciliation command must also claim older
`uploaded` assets so work is not lost if dispatch fails or Plesk skips a queue
drain. If processing fails, it marks the asset `failed` with a stable failure
code and cleans partial variant outputs without deleting the canonical WebP.

Duplicate uploads for already-uploaded, processing, or ready assets return a
conflict response.
Retrying an upload after a transient failed attempt requires a new intent.

### Public delivery

Default immutable path:

```text
/storage/images/assets/{asset}/{variant}.{extension}
```

Plesk should serve these generated files directly. Laravel must not perform a
database lookup for ordinary ready-image delivery.

If Plesk is configured with a custom alias, `/assets/{asset}/{variant}.{extension}`
is acceptable, but `IMAGE_PUBLIC_URL` must match the deployed public base URL.

Required headers:

```text
Cache-Control: public, max-age=31536000, immutable
X-Content-Type-Options: nosniff
```

## 6. Admin UI

Implement the UI with Laravel Blade and conventional server-rendered forms.
Small Alpine.js interactions are acceptable for previews and confirmation
dialogs, but the UI must not require a client-side application framework.

### Authentication and access

- use a dedicated `/admin` route group
- require authenticated administrator accounts stored in the database
- bootstrap the first administrator during setup; do not depend on
  long-lived admin credentials loaded from environment variables
- integrate with the deployment's identity provider when one exists
- otherwise use Laravel session authentication with provisioned database users
- do not expose public registration or password reset in v1
- require CSRF protection, secure cookies, login rate limiting, and session
  timeout
- authorize every action server-side
- audit uploads, variant changes, retries, deletion, and restore

### API client management

Administrators can manage service API clients from the admin UI:

- list API clients/users
- create a client and show the generated secret exactly once
- rotate and revoke credentials
- enable and disable clients
- label clients by consuming application and environment
- view last-used timestamp and basic request counts when available

Persist only hashed API secrets. Environment-loaded service credentials are
acceptable for initial bootstrap only and should be removed from the normal
runtime path once database-backed API clients are implemented.

### Dashboard

Show:

- assets by status
- uploads and failures during the last 24 hours
- source and variant storage usage
- expired or abandoned upload count
- active variants
- database, storage, and image-processor readiness

### Asset browser

Provide a paginated thumbnail grid or table showing:

- thumbnail and asset reference
- owner user ID
- status
- variant snapshot
- source dimensions and byte size
- created and ready dates

Support filters for asset ID/reference, owner user ID, status, and created date
range.

Provide both:

- a table view for operational metadata and filtering
- a gallery view for thumbnail-first browsing and quick visual inspection

The detail page shows source metadata, canonical WebP URL, checksums, failure
information, and every generated WebP variant with its preview, dimensions,
byte size, and public URL.

Basic actions:

- copy `img:<asset-id>` and variant URLs
- securely download the private source
- retry processing for failed assets
- soft-delete a ready asset after confirmation
- restore a soft-deleted asset while its files still exist

Deletion and restore are metadata operations in v1. Warn that immutable files
may remain in public caches.

### Admin upload

Provide a browser-direct upload workflow matching the consumer upload path:

- file
- owner user ID
- all enabled variants selected by the service snapshot
- admin-created upload intent
- raw `PUT` from the browser to `/api/media/uploads/{asset}/content`

Admin uploads use the same upload-token validation, streaming, validation, and
processing path as consumer API uploads. They must not depend on Laravel
multipart file handling or create a second ingestion path. Show generated
previews and actionable validation or processing errors.

### Variant management

Provide:

- list variants
- create, edit, reorder, enable, disable, and remove variants
- preview changes using committed representative fixtures

Saving validates all dimensions and encoding settings. Changes affect future
upload intents only. Existing assets retain their stored snapshot and generated
files; edits do not regenerate or overwrite them.

The v1 UI excludes bulk editing, arbitrary image editing, role-management
screens, permanent purge, and general digital asset management features.

## 7. Variant Definition Model

Seed the database with the existing ecommerce-compatible named variants:

| Variant | Size | Fit |
|---|---:|---|
| `pd` | 400×400 | cover |
| `pdm` | 396×396 | cover |
| `pdt` | 100×100 | cover |
| `pt` | 306×306 | cover |
| `public` | 1366×768 | contain or bounded fit |
| `scoverd` | 1406×351 | cover |
| `scoverm` | 396×192 | cover |
| `scpt` | 125×125 | cover |
| `slogo` | 88×88 | cover |

The seed must be idempotent and WebP-only. It should update/create these
business-compatible names with:

- `webp_quality = 82` unless a specific variant needs a documented override
- `allow_upscale = false`
- `preserve_transparency = true`
- deterministic `display_order`
- no JPEG quality or PNG compression fields

The database is the runtime source of truth. Cache enabled variants briefly and
invalidate the cache after an admin edit. Do not silently fall back to
hard-coded definitions when the database is unavailable.

Every upload snapshots all active enabled variants. Deferred processing
generates WebP output only:

- do not generate JPG fallback variants in v1
- do not generate PNG fallback variants in v1
- do not upscale by default
- use deterministic center crop
- snapshot applicable rules when creating an upload intent

If future consumers require fallback formats, add them behind an explicit config
switch or a second processing profile. They should not be part of the default
shared-hosting v1 path.

Quality values are stored on definitions, not in controller constants.
Establish initial values from visual and byte-size fixtures before production
rollout.

## 8. Storage and Publication

Use these logical locations:

```text
storage/app/private/images/tmp/{asset-id}/
storage/app/private/images/sources/{asset-id}/source
storage/app/public/images/assets/{asset-id}/
```

Publication rules:

- source files are never under the public web root
- filenames come from generated identifiers and allowlisted extensions
- generated files are first written to a temporary directory
- public files move into place only after every required encoding succeeds
- existing public bytes are never overwritten
- failed and expired temporary files are removed by a scheduled command
- all three areas are covered by filesystem backup

## 9. Security Controls

Implement before any external pilot:

- service authentication on intent, status, and delete routes
- 10-minute default upload-token expiry
- single-asset, single-use token hashes compared in constant time
- configured request-byte limit at Plesk and Laravel layers
- actual MIME detection using file contents
- decode validation with Imagick or GD
- maximum width, height, and total pixel count
- rejection of animated or multi-frame images
- JPEG, PNG, and optionally WebP input allowlist
- no original filename in any storage path
- metadata stripping after orientation correction
- per-service and per-user rate limits
- generic client errors with detailed sanitized server logs
- no credentials or upload tokens in URLs or logs
- isolated admin, public-delivery, and service-API route groups
- CSRF-protected admin mutations and secure session handling
- audit records for privileged admin actions

Suggested initial limits, pending production-image sampling:

```text
maximum upload: 10 MiB
maximum dimension: 10,000 px
maximum pixel count: 40 megapixels
upload token lifetime: 10 minutes
```

## 10. Implementation Sequence

### Phase 0 — Bootstrap and environment proof

Deliver:

- Laravel application skeleton
- environment example and configuration validation
- database connection
- private/public storage disks
- Imagick capability check with GD fallback
- `/health/live` and `/health/ready`
- baseline CI commands for linting and tests

Exit criteria:

- application boots under PHP 8.3
- database migrations run
- storage write/read probe passes
- one image can be decoded and encoded to WebP

### Phase 1 — Metadata and reference foundation

Deliver:

- migrations and Eloquent models
- enums and guarded state transitions
- ULID asset identifiers
- asset reference parser/serializer
- variant table
- seeded initial variants
- database-backed variant registry, validation, snapshots, and cache invalidation
- deterministic private and public path generation

Exit criteria:

- schema constraints and model tests pass
- invalid statuses and variant definitions are rejected
- paths cannot contain client-controlled segments
- variant edits affect future snapshots without changing existing assets

### Phase 2 — Upload intent authorization

Deliver:

- consumer service authentication
- create-intent endpoint
- idempotency handling
- random upload token generation and hashing
- expiry and scope validation
- structured audit logging

Exit criteria:

- repeated idempotency keys return the same logical intent
- invalid credentials, expired tokens, and cross-asset tokens are rejected
- raw tokens never appear in persistence or logs

### Phase 3 — Ingestion and processing

Status: in progress. The upload request streams and validates the raw image,
publishes a stripped and oriented canonical WebP, records canonical metadata,
deletes temporary raw bytes, and returns with `uploaded` status. Variant
generation currently exists as a scheduled/manual processor command; next step
is to make generation automatically dispatched after upload while retaining the
scheduled command as a recovery path.

Deliver:

- streamed temporary upload — done
- file and resource-limit validation — done for byte, dimension, and pixel
  limits
- orientation correction and metadata removal — done with EXIF fixture coverage
- canonical WebP publication and canonical checksum/metadata recording before
  response — done
- immediate upload response with `uploaded` or equivalent processing-pending
  status — done
- automatic post-upload variant job dispatch — pending
- scheduler-driven queued job drain for Plesk — pending
- scheduled reconciliation command that claims uploaded assets — done, keep as
  fallback/recovery
- all named variants as WebP only — done
- remove JPG/PNG fallback generation from default path — done
- remove JPG/PNG fields and references from variant model, migrations, admin UI,
  snapshots, processor, seed data, docs, and tests — pending
- atomic publication of generated WebP outputs — cleanup of partial variant
  outputs is done; true publish-after-all-success move remains future hardening
- stable failure codes and cleanup — done for validation failures and deferred
  processor failures

Exit criteria:

- representative fixtures produce all required outputs
- corrupt, spoofed, oversized, and animated inputs are rejected — done
- upload request returns without blocking on variant generation
- upload response includes a canonical WebP URL usable immediately
- uploaded assets move to ready automatically after queued/scheduled processing
  runs
- no public output is visible after partial processing failure
- transparent fixtures produce valid WebP output

### Phase 4 — Asset API and delivery

Status: code-side complete for v1. Implemented the service-authenticated asset
status endpoint, soft-delete endpoint, public delivery URL builder in API
responses, Apache/Plesk header rules, deployment check for the public storage
symlink, explicit 404 policy for missing generated variants, and local static
delivery smoke testing. Final Apache/Plesk runtime header verification remains a
deployment checklist item.

Deliver:

- asset status endpoint — done
- soft-delete endpoint — done
- public URL builder — done for API metadata
- Plesk/static delivery configuration — done for default Laravel/Plesk symlink setup
- immutable cache and MIME-sniffing headers — done in `public/.htaccess`
- placeholder/not-found policy — done; missing generated variants return 404, no placeholder substitution in v1

Exit criteria:

- status accurately reports ready and failed assets
- deleted assets cannot be newly associated
- direct static requests return correct bytes and content type locally
- Apache/Plesk serves immutable cache and nosniff headers in deployment

### Phase 5 — Admin UI

Status: core v1 implementation mostly complete. Core session-protected Blade UI
is implemented and verified with command-bootstrapped database-backed admin login, asset
browsing/filtering in table and gallery modes, asset detail, manual upload
through the same browser-direct raw upload path as consumer uploads,
soft-delete, direct DB-backed variant create/edit/enable/disable forms, API
client management, retry processing for failed assets with stored sources, and
restore for deleted assets with generated variants. Remaining work is hardening
intentionally kept out of the first simple UI pass.

Deliver:

- administrator authentication and route authorization — done with explicitly
  bootstrapped database-backed admin users and Laravel sessions
- remove env admin credential loading from normal runtime after DB admin users
  are implemented — done
- API client/user management — done for create, rotate, enable, disable, revoke,
  last-used timestamp, and request count
- dashboard — done with status and variant counts
- paginated and filtered asset browser — done for owner and status filters
- asset gallery view — done
- asset detail — done for source metadata, generated variants, URLs, failure
  details, and variant snapshot
- admin upload using browser-direct raw `PUT` and the shared ingestion pipeline
  — done
- reference and URL copying — visible values are done; one-click clipboard
  helpers are deferred
- retry, soft-delete, and restore actions — done
- variant create, edit, reorder, enable, disable, and preview flows — create,
  edit, reorder-by-display-order, enable, and disable done; retire/delete and
  previews deferred
- audit records for privileged actions — deferred

Exit criteria:

- unauthenticated and unauthorized users cannot access admin data or actions
- initial administrator can be bootstrapped without committing secrets
- admin login no longer depends on env username/password
- administrators can create, rotate, disable, and revoke service API clients
- an administrator can upload and inspect an asset end to end
- asset filters, pagination, table view, and gallery view work with realistic
  record counts
- variant edits affect future uploads only
- retired variants are excluded from future uploads but retained for historical
  asset snapshots
- variants can be physically deleted only when no historical asset references
  them
- invalid variant definitions cannot be saved
- existing assets retain their stored variant snapshots and URLs

### Phase 6 — Consumer application integration

Deliver in the consumer API repository:

- client for service-authenticated intent creation
- authorization check before requesting an intent
- `img:` reference support
- asset validation on domain mutations
- feature flag to switch new uploads between legacy and internal providers

Exit criteria:

- users cannot create or reuse assets outside consumer-service authorization
- pending, failed, missing, and deleted assets are rejected
- disabling the feature restores legacy upload behavior

### Phase 7 — Frontend integration

Deliver in consumer frontend repositories:

- shared parser and resolver for `img:`, `cf:`, and unprefixed legacy IDs
- provider-neutral `HostedImage`
- WebP image rendering
- direct-upload client with progress
- processing-pending, ready, and validation error states
- polling or refresh until the asset becomes ready
- save blocking until the asset becomes ready unless the consumer explicitly
  supports pending image references

Exit criteria:

- new and legacy references render in every existing image location
- no page component constructs provider-specific URLs directly
- upload errors do not persist unusable references

### Phase 8 — Operations and limited rollout

Status: in progress. Service-specific environment documentation and scheduled
upload cleanup are implemented. Remaining operational work is deployment smoke
checks, Plesk runtime verification, disk alerting, and backup/restore runbooks.

Deliver:

- service-specific environment example — done
- expired-intent and temporary-file cleanup schedule — done with
  `image-service:cleanup-uploads`
- Plesk deployment script — done with `scripts/deploy-plesk.sh`
- Plesk scheduler fallback script — done with `scripts/schedule-run.sh`
- upload, validation, processing, and delivery metrics
- disk capacity alert threshold
- database and filesystem backup job
- restore runbook and tested restore
- Plesk deployment and rollback runbook
- limited-client feature-flag rollout

Exit criteria:

- backup restoration is demonstrated
- storage, processor, and database readiness checks are monitored
- pilot clients pass functional and visual checks
- rollback leaves all legacy images operational

## 11. Test Matrix

### Unit

- reference parsing and serialization
- token hashing and expiry
- idempotency
- state transitions
- path generation
- crop and resize calculations
- WebP-only output assumptions and snapshot shape
- variant definition validation and snapshot immutability

### Feature and integration

- successful intent and upload
- invalid, expired, reused, and wrong-asset tokens
- invalid service credentials
- duplicate idempotency key
- declared versus actual size mismatch
- spoofed MIME type
- corrupt image
- oversized bytes, dimensions, and pixel count
- animated input
- storage and processor failure
- all nine variants
- WebP-only output
- no JPG/PNG fallback output by default
- automatic queued processor moves uploaded assets to ready
- scheduled recovery processor moves stuck uploaded assets to ready
- orientation metadata
- small source without upscaling
- ready asset status and soft deletion
- cache headers and content types
- admin authentication and authorization
- command-bootstrapped database admin users and removal of env admin credential loading
- admin API client/user management
- asset browsing, filtering, pagination, and detail
- asset gallery view
- admin upload through the shared ingestion pipeline
- retry, soft-delete, and restore admin actions
- variant retire/delete admin actions
- variant CRUD validation
- existing assets retaining their original variant snapshot

### Visual

Maintain committed fixtures for:

- square, portrait, and landscape images
- transparent image
- wide image
- small source
- EXIF-rotated source

Create a contact sheet for enabled variants and approve it before pilot rollout.
This is the gate for crop policy and encoding-quality values.

## 12. Deployment Checklist

- configure `images.<domain>` with HTTPS
- point the web root to Laravel `public/`
- configure the public storage link or direct static alias
- set PHP 8.3 and enable Imagick or GD
- confirm WebP encoder availability
- set upload, POST, memory, and execution limits
- configure database and application secrets
- bootstrap the initial administrator or configure the existing identity
  provider
- create or rotate database-backed service API clients
- deny web access to private and temporary storage
- configure immutable headers for generated assets
- run migrations
- schedule cleanup and health jobs
- configure database and filesystem backups
- execute upload and static-delivery smoke tests
- verify disk and inode headroom

## 13. Rollback

The launch must remain reversible through configuration:

1. disable creation of internal upload intents
2. route new uploads back to the legacy provider
3. retain `img:` resolution for assets already created
4. retain `cf:` and unprefixed legacy resolution
5. do not rewrite or delete existing domain references during rollback

Database migrations should be additive. Rollback must not delete asset metadata
or image files.

## 14. Deferred Work

After v1 stability:

- long-running queue workers for higher-throughput asynchronous processing
- AVIF output
- optional non-WebP fallback formats behind explicit configuration
- permanent purge and configurable retention workflow
- full database-to-filesystem reconciliation
- historical migration manifest and batch tooling
- manual focal points
- object storage or CDN origin migration
- richer audit event persistence
- explicit domain-to-asset association tables
- bulk admin operations and richer role management

## 15. Definition of Done

V1 is complete when:

- authorized consumers can upload images
- upload requests return after validated source storage
- automatic queued/scheduled processing publishes all required WebP variants
- public files are immutable, cacheable, and statically served
- domain records persist only validated `img:` references for new uploads
- legacy references continue to render
- unauthorized asset use is rejected by the consumer service
- failed and partial uploads or processing attempts cannot be published or saved
- administrators can browse, upload, inspect, retry, delete, and restore assets
- administrators can browse assets in both table and gallery views
- administrators can manage database-backed service API clients
- administrator authentication uses bootstrapped/provisioned database users instead
  of env-loaded credentials
- administrators can safely manage database-backed variant definitions
- administrators can retire or delete variant definitions according to
  historical-reference constraints
- health checks, logs, cleanup, backups, and restore procedures work
- the Plesk pilot passes functional, security, visual, and rollback checks
