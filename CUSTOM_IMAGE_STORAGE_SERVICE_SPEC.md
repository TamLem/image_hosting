# Custom Image Storage Service Technical Specification

## Status

Proposed.

## Purpose

Define an implementation-neutral image storage and delivery service that can replace the application's current managed image-hosting dependency.

The service must support the existing ecommerce image use cases:

- product images
- product-variant images
- store logos
- store banners
- backoffice previews
- responsive storefront delivery

This specification defines required behavior, interfaces, security controls, migration strategy, and operational expectations. It intentionally does not prescribe a programming language, framework, database, image-processing library, web server, storage vendor, CDN, or hosting provider.

## Goals

1. Remove application-level dependence on a specific image-hosting provider.
2. Preserve a simple upload experience in the backoffice.
3. Provide deterministic image variants matching current storefront layouts.
4. Serve public images through stable, cacheable URLs.
5. Prevent unauthorized uploads, replacements, and deletions.
6. Support gradual migration from existing Cloudflare image identifiers without downtime.
7. Allow storage, processing, and delivery infrastructure to change independently of product data.
8. Provide enough observability and reconciliation tooling to operate the service safely.

## Non-Goals

The first version does not need to provide:

- a public photo gallery
- social sharing or user profiles
- arbitrary end-user image transformations
- video or audio hosting
- general-purpose document storage
- collaborative digital asset management
- public anonymous uploads
- image editing beyond normalization, orientation correction, cropping, and resizing
- private storefront images

## Existing Application Context

The current application:

- requests an authenticated direct-upload URL from the ecommerce API
- uploads the image from the backoffice browser
- stores the returned provider image identifier as a string
- constructs provider-specific delivery URLs in the storefront and backoffice
- uses named image variants for product, logo, and store-cover layouts

Image references currently appear in:

- `Store.logo`
- `Store.banner`
- `Product.images`
- `ProductVariant.images`

The existing fields contain provider-specific strings. The target design must make newly persisted references provider-neutral and continue resolving legacy references during migration.

## Functional Requirements

### Asset creation

The service must:

- accept an image upload from an authenticated, authorized application caller
- validate the declared and detected content type
- reject unsupported, malformed, or oversized files
- generate an application-owned asset identifier before or during ingestion
- store the original image or a normalized archival representation
- extract image metadata
- correct orientation based on image metadata
- remove sensitive metadata unless explicitly retained
- generate all required eager variants
- return the asset only after required processing has succeeded, or clearly report a processing state
- make repeated requests with the same idempotency key safe

### Asset delivery

The service must:

- expose stable public URLs for active assets
- expose deterministic URLs for named variants
- return the correct media type and content length
- support conditional requests
- provide cache headers suitable for immutable assets
- avoid changing bytes at an existing immutable URL
- return a defined placeholder or not-found response for unavailable assets
- prevent path traversal and arbitrary filesystem access

### Asset lifecycle

The service must support:

- creating an asset
- reading asset metadata
- checking processing status
- listing references for operational tooling
- soft-deleting an asset
- restoring an asset during a retention window
- permanently purging an asset after the retention window
- retrying failed variant generation
- regenerating variants when the variant definition version changes

### Ownership and authorization

Every asset must have an ownership scope.

At minimum, the service must record:

- owning store, when applicable
- actor that initiated the upload
- asset purpose
- creation time

An authenticated seller may only create, replace, or remove assets belonging to stores they are authorized to manage. Administrative actors may operate across stores according to existing platform authorization rules.

Public read access to active storefront images does not require application authentication.

## Architecture

### Logical components

The solution consists of five logical responsibilities:

1. **Application API**
   - authenticates users
   - checks store-level authorization
   - validates upload intent
   - issues upload authorization or proxies upload data
   - associates completed assets with domain records

2. **Image ingestion service**
   - receives authorized image data
   - validates file safety and limits
   - creates the asset record
   - stores the source image
   - invokes processing

3. **Image processor**
   - normalizes source images
   - generates named variants
   - records processing results
   - retries transient failures

4. **Asset metadata store**
   - records identifiers, ownership, status, dimensions, formats, checksums, and storage keys
   - supports reconciliation and lifecycle operations

5. **Public delivery origin**
   - serves source and derivative files
   - applies immutable caching rules
   - may sit behind a separate caching or edge-delivery layer

These responsibilities may initially run in one deployable application. Their contracts must remain separable so processing or delivery can later be scaled independently.

### Upload flow

The service must support one of these deployment-neutral upload modes:

#### Mode A: API-proxied upload

```text
Backoffice -> Application API -> Image ingestion service -> Storage
```

This is the baseline mode. Credentials and upload authorization remain server-side.

#### Mode B: authorized direct upload

```text
Backoffice -> Application API
Backoffice -> Image ingestion endpoint using short-lived authorization
Image ingestion service -> Application callback or status endpoint
```

This mode may be added where upload size, API bandwidth, or hosting constraints justify it.

Both modes must produce the same asset record and completion semantics. The frontend must not depend on which mode is deployed.

### Delivery flow

```text
Storefront -> Public image URL -> Cache/edge layer -> Delivery origin -> Stored variant
```

Variant generation should be eager for the fixed application presets. Requests must not trigger arbitrary unbounded image transformations.

## Asset Reference Model

### Canonical application reference

Domain records must store an opaque application-owned asset reference rather than a storage path or provider URL.

Recommended serialized form during transition:

```text
img:<asset-id>
```

Legacy references remain distinguishable:

```text
cf:<legacy-provider-id>
```

The exact identifier representation may vary, but it must:

- be globally unique
- be non-sequential or otherwise resistant to enumeration
- remain stable if files move between storage systems
- contain no credentials
- contain no internal filesystem path
- be distinguishable from legacy identifiers and public URLs

### Media asset record

The platform should introduce a first-class media asset record with the following logical fields:

| Field | Requirement |
|---|---|
| `id` | Application-owned immutable identifier |
| `provider` | Current storage provider or `internal` |
| `providerReference` | Optional external-provider identifier during migration |
| `ownerStoreId` | Owning store when applicable |
| `createdByUserId` | Uploading actor |
| `purpose` | Product, variant, logo, banner, or other approved purpose |
| `status` | Pending, processing, ready, failed, deleted, or purged |
| `originalFilename` | Sanitized informational filename |
| `detectedMediaType` | Server-detected media type |
| `sourceWidth` | Source width |
| `sourceHeight` | Source height |
| `sourceBytes` | Source byte count |
| `checksum` | Content checksum for integrity and optional deduplication |
| `storageKey` | Internal logical storage key |
| `variantVersion` | Variant-definition version used for generation |
| `failureCode` | Machine-readable processing failure |
| `failureDetail` | Sanitized operational detail |
| `createdAt` | Creation timestamp |
| `readyAt` | Processing completion timestamp |
| `deletedAt` | Soft-deletion timestamp |
| `purgeAfter` | Earliest permanent-purge timestamp |

Variant metadata should either be stored in a related record or in a structured field containing:

- variant name
- format
- width
- height
- byte count
- checksum
- storage key
- generation status

### Domain associations

The first implementation may continue storing serialized asset references in existing string fields. The preferred long-term model is explicit associations between domain entities and media assets.

Association records should preserve:

- asset identifier
- entity type
- entity identifier
- role, such as `primary`, `gallery`, `logo`, or `banner`
- display order

An asset must not be physically deleted while active domain associations still exist.

## Image Variant Contract

The service must initially support the current named presets:

| Name | Width | Height | Intended use |
|---|---:|---:|---|
| `pd` | 400 | 400 | Product detail |
| `pdm` | 396 | 396 | Product detail mobile |
| `pdt` | 100 | 100 | Product detail thumbnail |
| `pt` | 306 | 306 | Product tile |
| `public` | 1366 | 768 | General large display |
| `scoverd` | 1406 | 351 | Store cover desktop |
| `scoverm` | 396 | 192 | Store cover mobile |
| `scpt` | 125 | 125 | Store-card product tile |
| `slogo` | 88 | 88 | Store logo |

### Resize behavior

Each preset must define:

- target width and height
- fit mode
- crop behavior
- output quality policy
- output format policy
- whether upscaling is allowed
- background behavior for transparent images

The initial behavioral rules are:

- square product and logo variants use a consistent crop-to-fill policy
- store-cover variants use crop-to-fill with their defined wide aspect ratio
- the `public` variant preserves useful image content while fitting its bounding dimensions
- source images smaller than a target should not be upscaled unless the preset explicitly permits it
- crop behavior must be deterministic
- automatic focal-point selection must have a deterministic center fallback

### Variant versioning

Variant definitions must have a version.

Changing dimensions, crop behavior, quality, or encoding policy creates a new variant version. Existing immutable URLs must continue serving their original bytes. Regenerated assets must use a new versioned URL or storage key.

### Modern web image formats

Every required variant must be generated in modern web-optimized formats:

- AVIF
- WebP
- a broadly compatible fallback format

The fallback must be:

- JPEG for opaque photographic images
- PNG, or another lossless transparency-capable fallback, when transparency must be preserved

The service must:

- preserve transparency in every output format that supports it
- avoid producing an opaque background unless the preset explicitly defines one
- use separate quality policies for AVIF, WebP, and fallback encodings
- remove unnecessary metadata from delivery variants
- preserve or normalize color profiles so outputs render consistently
- record format, dimensions, byte count, and checksum for every generated output
- fail required variant processing when mandatory encodings cannot be produced

Format-specific files must have distinct immutable URLs and storage keys. The format must be represented by the file extension and response content type.

The application should prefer explicit format sources in this order:

1. AVIF
2. WebP
3. fallback

Content negotiation using the request `Accept` header may additionally be supported. If used, negotiated responses must:

- return a `Vary: Accept` header
- maintain distinct cache entries per selected format
- fall back when the client does not advertise a supported modern format
- never return bytes whose format differs from the response content type

## URL Contract

### Public URLs

Public delivery URLs should follow a deterministic structure equivalent to:

```text
https://<image-host>/assets/<asset-id>/<variant>/<version>.<extension>
```

The exact route may differ, but URLs must:

- be independent of physical storage paths
- include enough version information to be immutable
- be safe to cache publicly
- avoid query parameters for required identity or authorization
- support a custom image hostname

### Cache behavior

Ready immutable variants should use:

- a long public freshness lifetime
- an immutable cache directive
- a stable entity tag or last-modified value
- correct content type
- protection against MIME sniffing
- format-aware cache separation

Mutable aliases, if offered, must use shorter caching and redirect to immutable URLs where practical.

Deletion does not guarantee immediate removal from all public caches. Sensitive or private images are therefore outside the first-version public-delivery model.

### Resolver contract

Application clients must use one shared resolver:

```text
resolveImage(reference, variant) -> public URL
```

The resolver must understand:

- new internal asset references
- legacy provider references during migration
- already-qualified approved URLs where required
- local application placeholders

Provider-specific URL construction must not be duplicated across page components.

## Application API Contract

The following logical endpoints describe behavior rather than a required protocol style.

### Create upload

```text
POST /media/uploads
```

Request metadata:

```json
{
  "filename": "product.jpg",
  "declaredMediaType": "image/jpeg",
  "declaredBytes": 245190,
  "purpose": "product",
  "storeId": "store-reference",
  "idempotencyKey": "client-generated-unique-value"
}
```

Response for proxied upload:

```json
{
  "assetId": "asset-reference",
  "uploadMode": "proxy",
  "uploadEndpoint": "/media/uploads/asset-reference/content",
  "expiresAt": "timestamp"
}
```

Response for authorized direct upload:

```json
{
  "assetId": "asset-reference",
  "uploadMode": "direct",
  "uploadEndpoint": "short-lived-upload-endpoint",
  "uploadAuthorization": "opaque-short-lived-value",
  "expiresAt": "timestamp"
}
```

### Upload content

```text
PUT or POST /media/uploads/<asset-id>/content
```

Requirements:

- accepts one file
- requires upload authorization
- enforces maximum request size before full processing where possible
- verifies ownership and expiry
- is idempotent or safely rejects duplicate completed uploads
- returns a processing state

Example response:

```json
{
  "assetId": "asset-reference",
  "status": "processing"
}
```

### Read asset

```text
GET /media/assets/<asset-id>
```

Example response:

```json
{
  "assetId": "asset-reference",
  "status": "ready",
  "width": 2400,
  "height": 2400,
  "mediaType": "image/jpeg",
  "variants": {
    "pd": {
      "width": 400,
      "height": 400,
      "sources": {
        "avif": "immutable-avif-url",
        "webp": "immutable-webp-url",
        "fallback": "immutable-fallback-url"
      }
    }
  }
}
```

### Delete asset

```text
DELETE /media/assets/<asset-id>
```

The operation must:

- require ownership authorization
- reject deletion while protected references exist, or remove associations in one controlled transaction
- soft-delete first
- record an audit event
- return the retention deadline

### Internal migration endpoint

Bulk migration may use an internal-only ingestion operation that accepts:

- a trusted source URL or streamed source bytes
- the legacy provider identifier
- ownership metadata
- purpose
- idempotency key

The migration operation must not be exposed as a general public URL-import feature.

## Upload Validation and Security

### Required validation

The ingestion service must validate:

- authenticated upload authorization
- actor permission for the target store
- authorization expiry
- single-use or idempotent authorization semantics
- maximum file size
- maximum pixel count
- maximum width and height
- allowed detected media types
- consistency between declared and detected types
- successful decode by the image processor
- absence of trailing or embedded unsupported payloads where detectable

File extensions are informational and must not determine trust.

### Resource-exhaustion controls

The service must protect against:

- decompression bombs
- extremely large dimensions
- excessive frame counts
- excessive animation duration
- malformed metadata
- repeated failed uploads
- excessive concurrent processing per actor or store
- arbitrary variant generation

Limits must be configurable and enforced consistently at the HTTP, ingestion, and processing layers.

### Supported formats

The exact initial allowlist is a deployment decision. It should be intentionally small and based on formats the processor can safely decode and normalize.

Supported upload formats and generated delivery formats are separate policies. The service is not required to accept AVIF or WebP uploads merely because it generates AVIF and WebP delivery variants.

Animated images must either:

- be rejected, or
- be explicitly supported with documented limits and variant behavior

The service must not silently preserve animation if generated variants only contain the first frame.

### Metadata handling

By default:

- orientation metadata is applied before resizing
- geolocation and device metadata are removed
- color information required for correct display is preserved or normalized
- original filenames are sanitized and never used directly as storage paths

### Service authentication

Communication between the application API and image service must use a rotatable service credential or signed request scheme.

Requests must include replay protection through a combination of:

- short expiry
- unique request identifier
- idempotency key
- request signature or opaque authorization

Credentials must not appear in public image URLs or client-visible logs.

### Audit events

Record structured audit events for:

- upload authorization issued
- upload completed
- upload rejected
- processing completed
- processing failed
- asset associated
- asset disassociated
- asset deleted
- asset restored
- asset purged
- migration completed or failed

## Storage Requirements

The storage implementation must provide:

- durable source and variant storage
- atomic publication of completed files
- no partially written public files
- deterministic logical keys
- checksum verification
- backup and restore support
- capacity monitoring
- separation between temporary uploads and ready assets

Suggested logical layout:

```text
temporary/<upload-id>
sources/<asset-id>/<source-version>
variants/<asset-id>/<variant-version>/<variant-name>.<extension>
deleted/<asset-id>/...
```

This is a logical convention, not a required filesystem layout.

Temporary uploads must expire automatically. Failed processing artifacts must not remain indefinitely.

## Processing Semantics

### State machine

```text
pending -> uploading -> processing -> ready
                         |             |
                         v             v
                       failed       deleted -> purged
                                      |
                                      v
                                    ready
```

Invalid state transitions must be rejected.

### Publication

An asset becomes `ready` only when:

- the source is durable
- metadata extraction succeeded
- every required variant succeeded
- variant checksums and metadata are recorded
- public delivery paths are available

Variants should be written to temporary keys and atomically published after successful encoding.

### Failure handling

Failures must distinguish at least:

- invalid input
- unsupported media
- resource limit exceeded
- storage failure
- processing failure
- authorization failure
- transient dependency failure

Transient failures may be retried with bounded attempts and backoff. Invalid input must not be retried automatically.

## Frontend Integration

### Provider-neutral component

Replace provider-named image components with a shared `HostedImage` or equivalent component.

Its public properties should remain conceptually similar:

```text
reference
alt
variant
width
height
fill
sizes
priority
quality hint
fallback
```

The component must not know storage credentials or ingestion details.

For rendered storefront images, the component must expose AVIF and WebP sources with a compatible fallback, using browser-native format selection where available. Responsive source sets must not mix dimensions or crop policies under the same variant name.

### Upload component

The existing crop and progress experience should be preserved.

The upload client must:

- request an authorized upload intent
- upload the cropped or original file
- report progress where the transport supports it
- wait for or poll processing completion
- call `onChange` only with an application asset reference
- display actionable validation and processing errors
- prevent form submission from persisting an asset still in a failed state

### Product and store updates

Domain mutation endpoints must verify that submitted asset references:

- exist
- are ready
- belong to the appropriate store or are explicitly reusable
- are valid for the requested purpose

Client-submitted public URLs must not bypass this validation.

## Migration Strategy

### Principles

- no storefront downtime
- no big-bang database rewrite
- migration must be restartable
- every migrated asset must be verifiable
- legacy delivery remains available until migration is complete
- rollback must not require restoring an entire database backup

### Phase 1: abstraction

1. Introduce the shared image-reference parser and URL resolver.
2. Rename provider-specific frontend components.
3. Continue resolving existing unprefixed identifiers as legacy references.
4. Add support for `img:` references.
5. Add asset metadata storage without changing existing records.

### Phase 2: new uploads

1. Deploy the custom ingestion and delivery service.
2. Route new uploads to the custom service.
3. Store new references as `img:<asset-id>`.
4. Retain dual-read delivery for old references.
5. Monitor upload, processing, and delivery behavior.

### Phase 3: historical migration

For each unique legacy image reference:

1. Find every domain record that references it.
2. Fetch the highest-quality available source.
3. Verify successful decoding and checksum the source.
4. Create or reuse an idempotent media asset record.
5. Generate and verify all variants.
6. Record the legacy-to-new mapping.
7. update domain references in bounded batches.
8. verify public delivery after the database update.
9. record success or a machine-readable failure.

Migration must deduplicate repeated references before downloading and processing.

### Phase 4: cleanup

1. Confirm no active domain records depend on unresolved legacy references.
2. Run a complete database-to-storage reconciliation.
3. Keep a defined rollback window.
4. Remove legacy upload credentials.
5. Remove provider-specific frontend configuration.
6. Retire legacy storage only after business approval and backup verification.

### Migration manifest

Maintain a durable migration manifest containing:

- legacy reference
- target asset identifier
- owning entities
- source checksum
- migration state
- attempt count
- last error
- migrated timestamp
- verification timestamp

## Operational Requirements

### Metrics

At minimum, collect:

- upload requests by result
- upload bytes
- validation rejections by reason
- processing duration
- processing queue depth, if asynchronous
- processing failures by reason
- variant generation duration and bytes
- storage usage by source and variants
- delivery requests by status
- delivery bytes
- cache-hit information where available
- missing asset and missing variant counts
- soft-deleted assets awaiting purge
- reconciliation mismatches

### Logging

Structured logs should include:

- request identifier
- asset identifier
- store identifier
- actor identifier where applicable
- operation
- result
- duration
- failure code

Do not log image bytes, credentials, upload authorization values, or unnecessary personal metadata.

### Health checks

Expose:

- liveness status
- readiness status
- storage write/read verification
- metadata-store connectivity
- processor availability
- available disk or storage capacity threshold

Public delivery health should be checked independently from upload health.

### Reconciliation

A scheduled reconciliation process must detect:

- metadata records without source files
- ready assets missing required variants
- stored files without metadata records
- domain references without media assets
- deleted assets still actively referenced
- checksum mismatches
- temporary uploads older than their allowed lifetime

Reconciliation must report discrepancies before destructive cleanup.

### Backup and recovery

Backups must cover:

- source images
- generated variants or the ability to regenerate them
- asset metadata
- domain associations
- migration manifest
- configuration defining variant versions

Recovery objectives must be defined before production launch. Restoration must be tested, not only documented.

## Performance and Capacity Requirements

Initial service objectives:

- upload authorization should complete without image processing
- accepted uploads should begin processing promptly
- ordinary images should become ready within a user-tolerable backoffice interval
- public image delivery must not depend on the ecommerce API
- cached image delivery must not perform metadata-store queries
- repeated requests for a ready immutable variant must not trigger reprocessing

Capacity planning must account for:

- average source size
- nine eager variants per image
- temporary processing space
- duplicate and abandoned uploads
- backup copies
- cache fill traffic
- growth in products and stores

Before production rollout, measure:

- total unique existing images
- total source bytes
- expected variant expansion ratio
- monthly image delivery volume
- peak upload concurrency
- peak storefront request rate

## Configuration

The service must make the following policies configurable without code changes:

- public image hostname
- maximum upload bytes
- maximum pixel count
- allowed media types
- temporary-upload lifetime
- soft-delete retention
- service authentication keys
- rate limits
- variant-definition version
- output encoding and quality policies
- storage capacity warning thresholds
- processing retry limits

Secrets must be managed separately from non-secret configuration.

## Deployment Constraints

The design must be deployable in a constrained managed-hosting environment, but must not assume that environment forever.

The first deployment must verify:

- ability to accept configured upload sizes
- availability of required image decoding and encoding capabilities
- control over request-body and execution limits
- writable durable storage
- support for scheduled maintenance tasks
- ability to set cache and security headers
- ability to create a dedicated image hostname
- backup coverage for image files and metadata
- sufficient CPU, memory, storage, inode, and bandwidth quotas

If the hosting environment cannot reliably process images within its resource limits, processing may be moved to a separate worker while preserving the contracts in this specification.

## Testing Strategy

### Unit tests

Cover:

- reference parsing
- URL generation
- state transitions
- authorization decisions
- variant dimension calculations
- crop behavior
- storage-key generation
- idempotency behavior
- validation limits

### Integration tests

Cover:

- valid upload through ready state
- each supported input format
- each named variant
- AVIF, WebP, and fallback generation for every named variant
- correct content type and file signature for every generated format
- transparency preservation across supported outputs
- fallback selection when AVIF or WebP is unsupported
- `Accept` negotiation and `Vary` behavior when negotiation is enabled
- cache separation between output formats
- invalid and spoofed media types
- corrupt images
- oversized dimensions and files
- duplicate upload requests
- storage failure
- processor failure and retry
- soft delete, restore, and purge
- ownership enforcement
- immutable caching headers

### Visual regression tests

Use representative:

- square product images
- portrait product images
- landscape product images
- transparent logos
- wide store banners
- small source images
- images with orientation metadata

Verify all nine variants for crop correctness, sharpness, transparency, and layout compatibility.

Compare AVIF, WebP, and fallback outputs for visible regressions, color shifts, transparency artifacts, and unacceptable compression damage.

### Migration tests

Run migration against a representative sample before full execution:

- repeated references
- missing legacy assets
- malformed legacy identifiers
- products with many images
- variants inheriting product images
- store logos and banners
- interrupted and resumed batches

## Rollout Plan

1. Implement asset metadata and reference resolution.
2. Implement ingestion, processing, and delivery behind non-production configuration.
3. Run security, performance, and visual tests.
4. Enable internal test uploads.
5. Enable new uploads for a limited set of stores.
6. Expand new uploads to all stores.
7. Migrate a small historical batch.
8. Validate metrics, storage growth, and storefront output.
9. Migrate remaining historical assets in bounded batches.
10. Complete reconciliation and rollback window.
11. Remove legacy provider coupling.

Every rollout stage must have a configuration-level rollback that restores legacy resolution or legacy uploads where still available.

## Acceptance Criteria

The custom image service is production-ready when:

- authorized sellers can upload product, variant, logo, and banner images
- unauthorized cross-store uploads and asset reuse are rejected
- all nine named variants are generated correctly
- every named variant has AVIF, WebP, and compatible fallback outputs
- storefront clients prefer AVIF, then WebP, while retaining a working fallback
- transparency and color rendering remain correct across generated formats
- format-specific responses use correct content types and independent immutable cache entries
- storefront and backoffice clients render provider-neutral references
- public URLs are immutable and cacheable
- failed or partial uploads are not published
- domain mutations cannot reference missing, failed, or unauthorized assets
- deletion follows the defined retention policy
- metrics, logs, health checks, backups, and reconciliation are operational
- migration can stop and resume without duplicating assets
- legacy and new references render during the transition
- a representative migration batch passes automated and visual verification
- production capacity measurements fit within documented hosting limits

## Open Decisions

The following decisions must be made during implementation:

1. Whether initial uploads are API-proxied or use short-lived direct authorization.
2. Whether processing is synchronous for small images or always asynchronous.
3. Which input formats are accepted.
4. The encoding quality and effort policy for each required output format.
5. Whether format selection uses explicit browser sources only or also supports `Accept` negotiation.
6. Whether the original upload or a normalized source is retained.
7. Whether checksum-based deduplication is global or scoped per store.
8. Exact upload, dimension, and pixel-count limits.
9. Soft-delete retention duration.
10. Whether focal points can be selected manually.
11. Whether existing string fields remain the long-term association model.
12. Recovery-time and recovery-point objectives.
13. Capacity thresholds that trigger migration from constrained hosting.

These decisions must not alter the provider-neutral asset reference or public resolver contracts.
