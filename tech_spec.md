# Custom Image Storage Service — Technical Specification

## 1. Status

Proposed v1.

## 2. Purpose

This document defines the technical specification for a custom image storage and delivery service for the ecommerce platform.

The service will replace the current managed image-hosting dependency while supporting:

* product images
* product variant images
* store logos
* store banners
* backoffice previews
* responsive storefront image delivery
* legacy image reference resolution during migration

The first implementation will be deployed on a Plesk-managed hosting environment and will use the hosting filesystem for image storage.

---

## 3. Recommended Technology Stack

### 3.1 Backend Framework

Use:

```text
Laravel
PHP 8.3+
```

Laravel is recommended because it works well with Plesk, supports local filesystem storage cleanly, provides good routing and middleware support, and can easily handle upload endpoints, scheduled cleanup tasks, and configuration-driven behavior.

### 3.2 Image Processing

Use:

```text
Intervention Image
```

Preferred image driver:

```text
Imagick
```

Fallback image driver:

```text
GD
```

The server should verify that at least one supported image driver is available before production deployment.

### 3.3 Database

Use:

```text
MySQL or MariaDB
```

The image service will store asset metadata, upload authorization records, and variant metadata in the database.

### 3.4 Storage

Use the local hosting filesystem.

Private source images should be stored outside the public web root.

Generated public variants may be stored in a public storage directory or exposed through a controlled public route.

Recommended logical storage layout:

```text
storage/app/private/images/sources/<asset-id>/source
storage/app/private/images/tmp/<asset-id>
storage/app/public/images/assets/<asset-id>/<variant>.<extension>
```

Public URL example:

```text
https://images.example.com/storage/images/assets/<asset-id>/<variant>.webp
```

A cleaner URL may be configured later through web server routing:

```text
https://images.example.com/assets/<asset-id>/<variant>.webp
```

---

## 4. Deployment Target

The service will be deployed on:

```text
Plesk Control Panel
```

Recommended image subdomain:

```text
images.example.com
```

The image service may run as a standalone Laravel application or as a Laravel module within an existing backend deployment.

The service must support:

* HTTPS
* PHP upload limits
* writable storage directories
* static file serving
* scheduled cleanup tasks
* database connectivity
* filesystem backup

---

## 5. Core Design

The service will use direct browser upload.

Direct upload means:

```text
Browser -> Image Service Upload Endpoint
```

It does not mean:

```text
Browser -> raw filesystem
```

The browser uploads the file directly to the image service using a short-lived upload authorization token. The image service validates the token, validates the file, processes variants, stores the files, and returns a provider-neutral asset reference.

---

## 6. Main Components

### 6.1 Ecommerce Application API

Responsibilities:

* authenticate seller/admin users
* verify store-level permission
* request image upload intent
* save final image references to products, variants, stores, logos, and banners
* reject invalid or unauthorized asset references during domain mutations

The ecommerce API should not store public image URLs in product or store records.

### 6.2 Image Service

Responsibilities:

* create upload intents
* issue short-lived upload authorization tokens
* receive browser uploads
* validate uploaded files
* process images
* generate configured variants
* store source and variant files
* persist asset metadata
* expose asset metadata/status endpoint
* expose public image delivery paths

### 6.3 Image Processor

Responsibilities:

* decode uploaded image
* apply orientation correction
* strip unnecessary metadata
* resize/crop according to variant profile
* generate WebP output
* generate JPEG or PNG fallback output
* write generated files to storage

### 6.4 Public Delivery Layer

Responsibilities:

* serve generated image variants
* apply cache headers
* return correct content type
* prevent arbitrary file access
* avoid calling the ecommerce API during public image delivery

---

## 7. Asset Reference Model

Application records must store provider-neutral image references.

New image reference format:

```text
img:<asset-id>
```

Legacy image reference format:

```text
cf:<legacy-provider-id>
```

Existing unprefixed legacy identifiers may continue to be resolved during the migration period.

Asset references must:

* contain no storage path
* contain no credentials
* remain stable if storage location changes
* be distinguishable from legacy references
* be resolved only through the shared image resolver

---

## 8. Upload Flow

### 8.1 Flow Summary

```text
Backoffice -> Ecommerce API: request upload intent
Ecommerce API -> Image Service: create upload intent
Image Service -> Ecommerce API/Backoffice: return upload endpoint and token
Backoffice -> Image Service: upload file directly
Image Service -> Filesystem: save source and variants
Image Service -> Backoffice: return img:<asset-id>
Backoffice -> Ecommerce API: save image reference with product/store record
```

### 8.2 Create Upload Intent

Endpoint:

```text
POST /media/uploads
```

Request:

```json
{
  "filename": "product.jpg",
  "declaredMediaType": "image/jpeg",
  "declaredBytes": 245190,
  "purpose": "product",
  "storeId": "store-id",
  "variantProfile": "product-default",
  "idempotencyKey": "client-generated-key"
}
```

Response:

```json
{
  "assetId": "asset-id",
  "assetReference": "img:asset-id",
  "uploadEndpoint": "https://images.example.com/media/uploads/asset-id/content",
  "uploadAuthorization": "short-lived-token",
  "expiresAt": "2026-06-25T15:00:00Z"
}
```

The upload authorization must be:

* short-lived
* scoped to a single asset
* scoped to a single store
* scoped to a single upload purpose
* safe to expose to the browser
* rejected after expiry

### 8.3 Upload Content

Endpoint:

```text
PUT /media/uploads/<asset-id>/content
```

Requirements:

* accepts one file
* requires upload authorization token
* verifies authorization expiry
* validates file size
* validates detected media type
* validates image decoding
* rejects malformed or unsupported images
* generates variants from the selected variant profile
* returns final asset status

Successful response:

```json
{
  "assetId": "asset-id",
  "assetReference": "img:asset-id",
  "status": "ready",
  "variants": {
    "product-md": {
      "webp": "https://images.example.com/assets/asset-id/product-md.webp",
      "fallback": "https://images.example.com/assets/asset-id/product-md.jpg"
    }
  }
}
```

Failed response:

```json
{
  "assetId": "asset-id",
  "status": "failed",
  "failureCode": "UNSUPPORTED_MEDIA_TYPE"
}
```

---

## 9. Variant Definition Model

Variant definitions must be configurable.

They must not be hard-coded inside storefront or backoffice components.

Variant definitions may initially live in a Laravel config file:

```text
config/image_variants.php
```

Later, they may be moved to database-backed configuration if admin UI control is needed.

### 9.1 Example Product Variant Profile

```php
return [
    'product-default' => [
        'version' => 1,
        'variants' => [
            'product-lg' => [
                'width' => 800,
                'height' => 800,
                'fit' => 'cover',
                'allowUpscale' => false,
                'formats' => ['webp', 'fallback'],
            ],
            'product-md' => [
                'width' => 400,
                'height' => 400,
                'fit' => 'cover',
                'allowUpscale' => false,
                'formats' => ['webp', 'fallback'],
            ],
            'product-thumb' => [
                'width' => 120,
                'height' => 120,
                'fit' => 'cover',
                'allowUpscale' => false,
                'formats' => ['webp', 'fallback'],
            ],
        ],
    ],
];
```

### 9.2 Example Store Variant Profile

```php
return [
    'store-default' => [
        'version' => 1,
        'variants' => [
            'store-logo' => [
                'width' => 88,
                'height' => 88,
                'fit' => 'cover',
                'allowUpscale' => false,
                'formats' => ['webp', 'fallback'],
            ],
            'store-cover-desktop' => [
                'width' => 1406,
                'height' => 351,
                'fit' => 'cover',
                'allowUpscale' => false,
                'formats' => ['webp', 'fallback'],
            ],
            'store-cover-mobile' => [
                'width' => 396,
                'height' => 192,
                'fit' => 'cover',
                'allowUpscale' => false,
                'formats' => ['webp', 'fallback'],
            ],
        ],
    ],
];
```

### 9.3 Variant Rules

The service supports named variants only.

The service must not expose arbitrary public transformations such as:

```text
/assets/img123?w=1000&h=1000
```

This avoids:

* CPU abuse
* cache fragmentation
* unpredictable layouts
* unbounded generated files
* difficult cost control

When a variant definition changes, the profile version should increase.

Existing files should not be modified in place. If image bytes need to change, create a new asset or generate versioned variant paths.

---

## 10. Output Format Policy

V1 output formats:

```text
WebP
JPEG or PNG fallback
```

Rules:

* WebP should be generated for all supported variants.
* JPEG fallback should be used for opaque photographic images.
* PNG fallback should be used when transparency must be preserved.
* AVIF is postponed.
* Accept-header content negotiation is postponed.
* The frontend should use explicit `<picture>` sources.

Example frontend output:

```html
<picture>
  <source srcset="image.webp" type="image/webp">
  <img src="image.jpg" alt="Product image">
</picture>
```

---

## 11. Database Schema

### 11.1 `media_assets`

Required fields:

```text
id
owner_store_id
created_by_user_id
purpose
variant_profile
status
source_width
source_height
source_bytes
detected_media_type
source_storage_path
public_base_path
failure_code
created_at
ready_at
deleted_at
```

Recommended statuses:

```text
pending
uploading
ready
failed
deleted
```

### 11.2 `media_asset_variants`

Recommended fields:

```text
id
asset_id
variant_name
format
width
height
bytes
storage_path
public_url_path
created_at
```

For a simpler first implementation, variant metadata may be stored as JSON inside `media_assets`, but a separate table is cleaner.

### 11.3 `media_upload_intents`

Recommended fields:

```text
id
asset_id
store_id
created_by_user_id
purpose
variant_profile
authorization_hash
expires_at
used_at
created_at
```

The raw upload token must not be stored directly. Store only a hash of the token.

---

## 12. Public URL Contract

Generated URLs should be deterministic and cacheable.

Recommended format:

```text
https://images.example.com/assets/<asset-id>/<variant>.webp
https://images.example.com/assets/<asset-id>/<variant>.jpg
https://images.example.com/assets/<asset-id>/<variant>.png
```

Optional versioned format:

```text
https://images.example.com/assets/<asset-id>/v1/<variant>.webp
```

Rules:

* URLs must contain no credentials.
* URLs must not expose private filesystem paths.
* Ready variant files should be immutable.
* Replacing an image creates a new asset ID.
* Existing bytes should not change at the same URL.
* Missing assets should return 404 or a controlled placeholder response.

Recommended cache headers:

```text
Cache-Control: public, max-age=31536000, immutable
X-Content-Type-Options: nosniff
```

---

## 13. Shared Resolver Contract

All frontend and backend clients must use one image resolver.

Function:

```text
resolveImage(reference, variant)
```

The resolver must support:

```text
img:<asset-id>
cf:<legacy-provider-id>
unprefixed legacy identifiers
placeholder references
```

The resolver should return image sources, not just one URL.

Example response:

```json
{
  "webp": "https://images.example.com/assets/asset-id/product-md.webp",
  "fallback": "https://images.example.com/assets/asset-id/product-md.jpg"
}
```

Frontend components must not construct Cloudflare URLs, local file paths, or provider-specific URLs directly.

---

## 14. Frontend Integration

Create a shared image component.

Suggested component name:

```text
HostedImage
```

Props:

```text
reference
variant
alt
width
height
fill
sizes
priority
fallback
```

The upload component must:

* request upload intent
* upload the file directly to the image service
* show upload progress
* display validation errors
* receive `img:<asset-id>` on success
* call `onChange` only with a ready asset reference
* prevent saving forms with failed or pending assets

---

## 15. Security Requirements

The image service must validate:

* authenticated upload intent
* seller permission for the target store
* upload authorization token
* upload authorization expiry
* declared file size
* actual file size
* detected media type
* successful image decode
* maximum dimensions
* maximum pixel count
* allowed input formats

File extensions must not be trusted.

Initial allowed input formats:

```text
JPEG
PNG
WebP, only if server processing supports it reliably
```

Animated images should be rejected in v1 unless specifically supported.

Metadata handling:

* apply orientation metadata before resizing
* remove geolocation/device metadata
* preserve or normalize color information needed for correct display
* never use the original filename as a storage path

---

## 16. Authorization Rules

Every asset must belong to an ownership scope.

At minimum, each asset records:

```text
owner_store_id
created_by_user_id
purpose
created_at
```

A seller may only upload, replace, or delete assets for stores they are authorized to manage.

Domain mutations must verify submitted image references:

* exist
* are ready
* belong to the correct store
* match the expected purpose
* are not deleted

Client-submitted public URLs must not bypass this validation.

---

## 17. Local Filesystem Storage Requirements

The storage implementation must provide:

* durable source image storage
* durable generated variant storage
* separation between private source files and public generated files
* no partially written public files
* predictable storage paths
* cleanup for abandoned temporary uploads
* backup coverage

Recommended write behavior:

1. upload to temporary path
2. validate and process
3. write variants to temporary generated path
4. move completed variants to public path
5. mark asset as ready

The service must not publish partially processed files.

---

## 18. Plesk Configuration Requirements

The hosting environment must verify:

```text
PHP 8.3+
Composer support
Laravel deployment support
GD or Imagick extension
Writable storage directory
MySQL/MariaDB database
HTTPS enabled
Scheduled task support
Sufficient disk space
Backup coverage
```

Recommended PHP limits:

```text
upload_max_filesize = 10M
post_max_size = 12M
memory_limit = 256M
max_execution_time = 60
```

These values should be adjusted based on actual image sizes and processing time.

Generated public image files should have long-lived cache headers.

---

## 19. Lifecycle

V1 lifecycle:

```text
pending -> uploading -> ready
pending -> uploading -> failed
ready -> deleted
```

Deletion is soft deletion.

Soft delete means:

* mark asset as deleted in metadata
* prevent new use of the asset
* optionally stop resolving it in application UI
* do not immediately delete physical files

Permanent purge is postponed.

---

## 20. Migration Strategy

### Phase 1: Resolver Abstraction

* add image reference parser
* add shared resolver
* support `img:` references
* support `cf:` references
* support existing unprefixed legacy IDs
* replace provider-specific frontend image components

### Phase 2: New Uploads

* deploy image service
* enable direct uploads
* store new images as `img:<asset-id>`
* keep legacy images rendering
* monitor upload failures and storefront rendering

### Phase 3: Historical Migration

Historical migration is postponed until the new upload service is stable.

When needed:

* collect unique legacy references
* download best available source
* create new media asset
* generate configured variants
* update domain records in batches
* verify public rendering

No big-bang migration is required.

---

## 21. Logging and Monitoring

V1 logs should include:

```text
asset_id
store_id
actor_id
operation
status
failure_code
duration
```

Track basic counts:

```text
successful uploads
failed uploads
validation failures
processing failures
storage used
missing asset requests
```

Health checks:

```text
application is running
database is reachable
storage is writable
public delivery path works
```

---

## 22. Backup Requirements

Backups must include:

```text
media asset database tables
upload intent records if still relevant
source image files
generated variant files
variant profile configuration
domain records containing image references
```

Local filesystem storage is acceptable only if filesystem backup is included.

A database-only backup is not enough.

---

## 23. Testing Requirements

V1 tests must cover:

* upload intent creation
* expired token rejection
* invalid token rejection
* unauthorized store upload rejection
* valid image upload
* corrupt image rejection
* oversized file rejection
* unsupported type rejection
* variant generation from config
* WebP generation
* JPEG fallback generation
* PNG fallback for transparency
* resolver behavior for `img:` references
* resolver behavior for legacy references
* domain mutation rejection for unauthorized assets
* soft delete behavior
* public URL generation

Representative test images:

```text
square product image
portrait product image
landscape product image
transparent logo
wide store banner
small source image
image with orientation metadata
```

---

## 24. Rollout Plan

1. Create media asset tables.
2. Create upload intent table.
3. Add variant profile configuration.
4. Implement image reference parser.
5. Implement shared resolver.
6. Update frontend image component.
7. Keep legacy images working.
8. Implement direct upload intent endpoint.
9. Implement direct upload content endpoint.
10. Add validation and image processing.
11. Generate configured WebP and fallback variants.
12. Enable internal test uploads.
13. Enable uploads for limited stores.
14. Enable uploads for all stores.
15. Postpone historical migration until stable.

Rollback requirements:

* legacy image resolution remains available
* custom upload feature can be disabled
* existing storefront images continue rendering
* product/store records using legacy references remain valid

---

## 25. Acceptance Criteria

The v1 service is acceptable when:

* sellers can upload images directly from the browser
* upload tokens are short-lived and store-scoped
* unauthorized cross-store uploads are rejected
* uploaded images generate configured variants
* WebP and fallback files are created correctly
* transparent images preserve transparency
* new records store `img:<asset-id>` references
* legacy references still render
* public image URLs are stable and cacheable
* frontend components use the shared resolver
* failed uploads are not published
* domain mutations reject missing, failed, deleted, or unauthorized assets
* basic logs exist
* storage health can be checked
* image files and database records are backed up
* rollout can be reversed without breaking old images

---

## 26. Postponed Features

The following are intentionally postponed:

```text
AVIF generation
Accept-header content negotiation
arbitrary public transformations
background processing queue
manual focal points
global deduplication
full audit event system
full reconciliation engine
permanent purge workflow
bulk historical migration tool
visual regression automation
multi-provider storage abstraction
object storage migration
```

These can be added after the direct upload flow, local storage, variant generation, and provider-neutral references are stable.

