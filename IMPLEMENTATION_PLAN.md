# Custom Image Storage Service — Implementation Plan

## 1. Scope and Source of Truth

This plan implements the v1 service defined by `tech_spec.md`.

Where the two available specifications differ, v1 uses these decisions:

- Laravel on PHP 8.3 or newer
- MySQL or MariaDB
- local filesystem storage on Plesk
- browser-to-image-service uploads using short-lived authorization
- synchronous processing during upload
- Imagick preferred, GD fallback
- WebP plus JPEG/PNG fallback output
- named, eager variants only
- database-backed variant profiles and definitions
- a simple server-rendered administration UI
- soft deletion without permanent purge
- legacy reference resolution, with historical migration deferred

The broader requirements in `CUSTOM_IMAGE_STORAGE_SERVICE_SPEC.md` remain the
post-v1 direction. In particular, AVIF, asynchronous workers, permanent purge,
full reconciliation, and bulk migration are not v1 launch requirements.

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
- asset browsing, inspection, upload, and lifecycle management
- variant profile and definition management

### Ecommerce API

Owns:

- user authentication
- store authorization
- server-to-server upload-intent requests
- validation of asset references during product and store mutations
- persistence of `img:<asset-id>` references

### Storefront and backoffice

Own:

- the shared image reference parser and resolver
- the provider-neutral `HostedImage` component
- upload progress and error states
- blocking form submission until an asset is ready
- continued rendering of `cf:` and unprefixed legacy references

### Image-service admin UI

The image service includes a small operational UI for trusted administrators.
It is separate from the seller backoffice and is not publicly accessible.

It owns:

- browsing and filtering assets
- manually uploading assets for a selected store and purpose
- inspecting source metadata and generated variants
- copying asset references and public URLs
- soft-deleting, restoring, and retrying failed assets
- creating, editing, activating, and retiring variant profiles
- viewing basic storage and processing health

Only the image-service repository is currently present. Ecommerce and frontend
integration work must be applied in their respective repositories.

## 3. Proposed Image-Service Structure

```text
app/
  Console/Commands/
    CleanupExpiredUploads.php
  Enums/
    AssetPurpose.php
    AssetStatus.php
  Http/Controllers/
    Admin/
      AssetController.php
      DashboardController.php
      UploadController.php
      VariantProfileController.php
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
    VariantDefinition.php
    VariantProfile.php
    VariantProfilePurpose.php
  Services/Media/
    AssetReference.php
    ImageInspector.php
    ImageProcessor.php
    StoragePublisher.php
    UploadAuthorization.php
    VariantProfileRegistry.php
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
| `owner_store_id` | Indexed external store identifier |
| `created_by_user_id` | External actor identifier |
| `purpose` | Product, variant, logo, or banner |
| `variant_profile_id` | Immutable profile version selected at intent creation |
| `variant_version` | Copied from the selected database profile |
| `status` | Pending, uploading, ready, failed, or deleted |
| `original_filename` | Sanitized informational value |
| `detected_media_type` | Server-detected type |
| `source_width` / `source_height` | Nullable until decoded |
| `source_bytes` | Actual uploaded byte count |
| `source_checksum` | SHA-256 |
| `source_storage_path` | Private logical path |
| `public_base_path` | Public logical path |
| `failure_code` | Stable machine-readable code |
| `failure_detail` | Sanitized operational detail |
| `ready_at` / `deleted_at` | Nullable timestamps |
| timestamps | Laravel timestamps |

### `media_asset_variants`

Use one row per asset, variant name, and format. Add a unique constraint on:

```text
(asset_id, variant_name, format, variant_version)
```

Store width, height, byte count, checksum, storage path, public URL path, and
creation time.

### `media_upload_intents`

Store:

- asset ID
- store and actor IDs
- purpose and immutable variant profile ID
- SHA-256 hash of the random upload token
- declared filename, media type, and bytes
- expiry time
- used time
- creation time

Add indexes for expiry cleanup and asset lookup. Never persist the raw token.

### `variant_profiles`

Variant profiles are versioned database records. Store:

- ULID primary key
- stable profile key, such as `product-default`
- display name and optional description
- integer version
- state: draft, active, or retired
- created-by administrator
- activated and retired timestamps
- creation and update timestamps

Add a unique constraint on `(profile_key, version)`. Only one version of a
profile key may be active at a time.

Active profile versions are immutable. Editing an active profile creates a new
draft version so existing asset URLs and generated bytes remain reproducible.

### `variant_definitions`

Store one row per named variant in a profile version:

- profile ID
- unique variant name within the profile
- width and height
- fit mode: `cover` or `contain`
- crop position, initially `center`
- allow-upscale flag
- WebP quality
- JPEG quality
- PNG compression level
- preserve-transparency flag
- display order
- enabled flag

Validate dimensions and quality ranges in both the service layer and admin form
requests. Variant names are restricted to safe lowercase slugs.

### `variant_profile_purposes`

Map each profile to one or more allowed purposes:

```text
product
variant
logo
banner
```

This prevents clients from selecting a profile inappropriate for the requested
upload purpose.

## 5. API Contract

### Service-authenticated routes

```text
POST   /api/media/uploads
GET    /api/media/assets/{asset}
DELETE /api/media/assets/{asset}
```

`POST /api/media/uploads`:

1. authenticate the ecommerce service
2. validate purpose, store, profile, declared size, and idempotency key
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
6. writes source and all required outputs to temporary paths
7. records checksums and variant metadata in a transaction
8. atomically moves complete outputs to final paths
9. marks the intent used and asset ready
10. returns the ready asset reference and variant URLs

Duplicate uploads for an already-ready asset return a conflict response.
Retrying an upload after a transient failed attempt requires a new intent.

### Public delivery

Preferred immutable path:

```text
/assets/{asset}/v{version}/{variant}.{extension}
```

Plesk should serve these generated files directly. Laravel must not perform a
database lookup for ordinary ready-image delivery.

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
- require authenticated administrator accounts
- integrate with the deployment's identity provider when one exists
- otherwise use Laravel session authentication with provisioned users
- do not expose public registration or password reset in v1
- require CSRF protection, secure cookies, login rate limiting, and session
  timeout
- authorize every action server-side
- audit uploads, profile activation, retries, deletion, and restore

### Dashboard

Show:

- assets by status
- uploads and failures during the last 24 hours
- source and variant storage usage
- expired or abandoned upload count
- active variant profiles
- database, storage, and image-processor readiness

### Asset browser

Provide a paginated thumbnail grid or table showing:

- thumbnail and asset reference
- store ID and purpose
- status
- profile and version
- source dimensions and byte size
- created and ready dates

Support filters for asset ID/reference, store ID, purpose, status, profile, and
created date range.

The detail page shows source metadata, checksums, failure information, and every
generated variant with its preview, dimensions, format, byte size, and public
URL.

Basic actions:

- copy `img:<asset-id>` and variant URLs
- securely download the private source
- retry processing for failed assets
- soft-delete a ready asset after confirmation
- restore a soft-deleted asset while its files still exist

Deletion and restore are metadata operations in v1. Warn that immutable files
may remain in public caches.

### Admin upload

Provide a multipart form with:

- file
- owner store ID
- actor/user ID or explicit `admin` actor
- purpose
- compatible active variant profile

Admin uploads use the same validation and processing services as API uploads.
They must not create a second ingestion path. Show generated previews and
actionable validation or processing errors.

### Variant profile management

Provide:

- profiles grouped by stable profile key and version
- draft, active, and retired status
- create profile
- clone an active version into a new draft
- add, edit, reorder, enable, and remove definitions in a draft
- map profiles to allowed purposes
- preview a draft using committed representative fixtures
- activate a valid draft
- retire a version that should no longer be selected

Active versions cannot be edited. Activation must validate definitions and,
within one transaction, retire the previous active version and activate the
draft. Existing assets retain their original profile ID and version; activation
does not regenerate them.

The v1 UI excludes bulk editing, arbitrary image editing, role-management
screens, permanent purge, and general digital asset management features.

## 7. Variant Definition Model

Seed the database with initial versioned profiles containing the existing nine
names so legacy layouts remain stable:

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

The database is the runtime source of truth. Cache active profiles briefly and
invalidate the cache after activation or retirement. Do not silently fall back
to hard-coded definitions when the database is unavailable.

Map purposes to allowlisted active profiles. A product upload must not request
a banner-only profile. Every output includes WebP and either JPEG or PNG:

- use PNG fallback when transparency is present
- otherwise use JPEG fallback
- do not upscale by default
- use deterministic center crop
- create a new profile version when dimensions, crop, or encoding changes

Quality values are stored on definitions, not in controller constants.
Establish initial values from visual and byte-size fixtures before production
rollout.

## 8. Storage and Publication

Use these logical locations:

```text
storage/app/private/images/tmp/{asset-id}/
storage/app/private/images/sources/{asset-id}/source
storage/app/public/images/assets/{asset-id}/v{version}/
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
- per-service and per-store rate limits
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
- variant profile, definition, and purpose tables
- seeded initial profile versions
- database-backed profile registry, validation, and cache invalidation
- deterministic private and public path generation

Exit criteria:

- schema constraints and model tests pass
- invalid statuses, purposes, and profiles are rejected
- paths cannot contain client-controlled segments
- active profiles are immutable and activation is transactional

### Phase 2 — Upload intent authorization

Deliver:

- ecommerce service authentication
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

Deliver:

- streamed temporary upload
- file and resource-limit validation
- orientation correction and metadata removal
- all named variants
- WebP and correct fallback generation
- checksum and metadata recording
- atomic publication
- stable failure codes and cleanup

Exit criteria:

- representative fixtures produce all required outputs
- corrupt, spoofed, oversized, and animated inputs are rejected
- no public output is visible after partial processing failure
- transparency is retained for logo fixtures

### Phase 4 — Asset API and delivery

Deliver:

- asset status endpoint
- soft-delete endpoint
- public URL builder
- Plesk/static delivery configuration
- immutable cache and MIME-sniffing headers
- placeholder/not-found policy

Exit criteria:

- status accurately reports ready and failed assets
- deleted assets cannot be newly associated
- direct static requests return correct bytes, content type, and headers

### Phase 5 — Admin UI

Deliver:

- administrator authentication and route authorization
- dashboard
- paginated and filtered asset browser
- asset detail and authorized source download
- admin upload using the shared ingestion pipeline
- reference and URL copying
- retry, soft-delete, and restore actions
- variant profile draft, clone, edit, preview, activate, and retire flows
- audit records for privileged actions

Exit criteria:

- unauthenticated and unauthorized users cannot access admin data or actions
- an administrator can upload and inspect an asset end to end
- asset filters and pagination work with realistic record counts
- active profiles cannot be edited in place
- invalid definitions cannot be activated
- activation preserves existing asset URLs and definitions

### Phase 6 — Ecommerce integration

Deliver in the ecommerce API repository:

- client for service-authenticated intent creation
- authorization check before requesting an intent
- `img:` reference support
- asset validation on product, variant, logo, and banner mutations
- feature flag to switch new uploads between legacy and internal providers

Exit criteria:

- a seller cannot create or reuse an asset for another store
- pending, failed, missing, deleted, and wrong-purpose assets are rejected
- disabling the feature restores legacy upload behavior

### Phase 7 — Frontend integration

Deliver in storefront/backoffice repositories:

- shared parser and resolver for `img:`, `cf:`, and unprefixed legacy IDs
- provider-neutral `HostedImage`
- explicit WebP and fallback `<picture>` sources
- direct-upload client with progress
- processing and validation errors
- save blocking until the upload returns ready

Exit criteria:

- new and legacy references render in every existing image location
- no page component constructs provider-specific URLs directly
- upload errors do not persist unusable references

### Phase 8 — Operations and limited rollout

Deliver:

- expired-intent and temporary-file cleanup schedule
- upload, validation, processing, and delivery metrics
- disk capacity alert threshold
- database and filesystem backup job
- restore runbook and tested restore
- Plesk deployment and rollback runbook
- limited-store feature-flag rollout

Exit criteria:

- backup restoration is demonstrated
- storage, processor, and database readiness checks are monitored
- pilot stores pass functional and visual checks
- rollback leaves all legacy images operational

## 11. Test Matrix

### Unit

- reference parsing and serialization
- token hashing and expiry
- idempotency
- state transitions
- purpose-to-profile authorization
- path generation
- crop and resize calculations
- output-format choice from transparency
- profile versioning, immutability, purpose mapping, and activation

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
- WebP plus JPEG fallback
- WebP plus PNG fallback with transparency
- orientation metadata
- small source without upscaling
- ready asset status and soft deletion
- cache headers and content types
- admin authentication and authorization
- asset browsing, filtering, pagination, and detail
- admin upload through the shared ingestion pipeline
- retry, soft-delete, and restore admin actions
- draft profile CRUD and activation validation
- transactional replacement of an active profile
- existing assets retaining their original profile version

### Visual

Maintain committed fixtures for:

- square, portrait, and landscape products
- transparent logo
- wide banner
- small source
- EXIF-rotated source

Create a contact sheet for each variant profile and approve it before pilot
rollout. This is the gate for crop policy and encoding-quality values.

## 12. Deployment Checklist

- configure `images.<domain>` with HTTPS
- point the web root to Laravel `public/`
- configure the public storage link or direct static alias
- set PHP 8.3 and enable Imagick or GD
- confirm WebP encoder availability
- set upload, POST, memory, and execution limits
- configure database and application secrets
- provision administrators or configure the existing identity provider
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

- asynchronous processing and retry workers
- AVIF output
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

- authorized sellers can upload every supported image purpose
- all required variants and formats are atomically published
- public files are immutable, cacheable, and statically served
- domain records persist only validated `img:` references for new uploads
- legacy references continue to render
- cross-store and wrong-purpose asset use is rejected
- failed and partial uploads cannot be published or saved
- administrators can browse, upload, inspect, retry, delete, and restore assets
- administrators can safely version and activate database-backed definitions
- health checks, logs, cleanup, backups, and restore procedures work
- the Plesk pilot passes functional, security, visual, and rollback checks
