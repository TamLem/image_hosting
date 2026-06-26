# Service User Guide

This guide is for applications and administrators that use the image service.
It covers the public service API, browser-direct uploads, and the admin browser
UI.

## Key concepts

- An asset is identified by a stable `assetId` and by the portable reference
  form `img:{assetId}`.
- The consumer application owns user authentication, user authorization, and
  domain ownership. The image service only stores the supplied `owner_user_id`
  for tracking and filtering.
- Uploads are two-step:
  1. the consumer backend creates an upload intent through the authenticated API
  2. the browser uploads raw image bytes directly to the returned upload URL
- The uploaded file is normalized into a public `source.webp`. The raw upload is
  not retained.
- Named variants are WebP-only and are defined in the database. Each upload
  snapshots the enabled variants at intent-creation time.
- The upload response is returned after the source WebP is published and the
  asset is ready. Named variants are generated on demand the first time their
  public URL is requested, then cached as files.

## Supported files and limits

Accepted input types:

- `image/jpeg`
- `image/png`
- `image/webp`

Output files are WebP only:

- source: `/storage/images/assets/{assetId}/source.webp`
- variants: `/images/assets/{assetId}/{variantName}.webp`

The default application upload limit is controlled by:

```env
IMAGE_MAX_UPLOAD_KIB=10240
```

The web server and PHP limits must be greater than or equal to the application
limit. On Plesk, check at least:

- `upload_max_filesize`
- `post_max_size`
- `memory_limit`
- `max_execution_time`
- `max_input_time`

## API authentication

Service API calls use a bearer token created in the admin UI or with:

```bash
php artisan image-service:api-client:create --name="Consumer Production" --client-id=consumer-production
```

Only the consumer backend should hold this API bearer token. Do not expose it in
browser JavaScript or mobile application bundles.

Browser uploads use a separate short-lived upload token returned by the upload
intent API. That token is scoped to one asset upload and is safe to hand to the
browser for the direct upload step.

## Upload workflow for consumer applications

### 1. Consumer backend creates an upload intent

Request:

```bash
curl -X POST "https://img.example.com/api/media/uploads" \
  -H "Authorization: Bearer ${SERVICE_API_TOKEN}" \
  -H "Idempotency-Key: user-123-profile-photo-20260626-001" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{
    "owner_user_id": "user-123",
    "declared_filename": "photo.jpg",
    "declared_media_type": "image/jpeg",
    "declared_bytes": 734122
  }'
```

Rules:

- `owner_user_id` is required.
- `Idempotency-Key` is required and scoped to the API client.
- `declared_filename`, `declared_media_type`, and `declared_bytes` are optional
  for API clients, but recommended.
- If declared type or byte count is supplied, the upload body must match.

Successful response:

```json
{
  "assetId": "01KW2...",
  "assetReference": "img:01KW2...",
  "status": "pending",
  "upload": {
    "url": "https://img.example.com/api/media/uploads/01KW2.../content",
    "method": "PUT",
    "token": "short-lived-upload-token",
    "expiresAt": "2026-06-26T12:15:00.000000Z"
  },
  "variants": [
    {
      "name": "pdt",
      "width": 100,
      "height": 100,
      "fit": "cover",
      "crop_position": "center",
      "allow_upscale": false,
      "webp_quality": 82,
      "preserve_transparency": true
    }
  ]
}
```

Store `assetReference` in the consumer application once the upload succeeds.
Use `assetId` when calling the image service API again.

### 2. Browser uploads the file bytes directly

Use the returned upload URL and upload token. The request body must be the raw
file, not `multipart/form-data`.

```js
async function uploadImage(file, intent) {
  const response = await fetch(intent.upload.url, {
    method: intent.upload.method,
    headers: {
      Authorization: `Bearer ${intent.upload.token}`,
      "Content-Type": file.type || "application/octet-stream",
    },
    body: file,
  });

  const result = await response.json();

  if (!response.ok) {
    throw new Error(result.message || "Image upload failed.");
  }

  return result;
}
```

Successful upload response shape:

```json
{
  "assetId": "01KW2...",
  "assetReference": "img:01KW2...",
  "ownerUserId": "user-123",
  "status": "ready",
  "source": {
    "mediaType": "image/webp",
    "width": 1200,
    "height": 900,
    "bytes": 185432,
      "url": "https://img.example.com/storage/images/assets/01KW2.../source.webp"
  },
  "variants": [
    {
      "name": "pdt",
      "width": 100,
      "height": 100,
      "bytes": null,
      "checksum": null,
      "url": "https://img.example.com/images/assets/01KW2.../pdt.webp",
      "cached": false
    }
  ]
}
```

At this point the source URL is available and the asset can be persisted by the
consumer application. Named variant URLs are also available. If `cached` is
`false`, the first request to that variant URL generates the WebP variant and
caches it.

### 3. Fetch asset metadata when URLs or cache state are needed

Request:

```bash
curl "https://img.example.com/api/media/assets/01KW2..." \
  -H "Authorization: Bearer ${SERVICE_API_TOKEN}" \
  -H "Accept: application/json"
```

Typical ready response:

```json
{
  "assetId": "01KW2...",
  "assetReference": "img:01KW2...",
  "status": "ready",
  "source": {
    "url": "https://img.example.com/storage/images/assets/01KW2.../source.webp"
  },
  "variants": [
    {
      "name": "pdt",
      "width": 100,
      "height": 100,
      "bytes": 6422,
      "url": "https://img.example.com/images/assets/01KW2.../pdt.webp",
      "cached": true
    }
  ]
}
```

Recommended browser behavior:

- show the source preview immediately after upload
- render named variants through the returned `/images/assets/...` URLs
- expect the first request for an uncached variant to be slower than a cached
  request
- refresh asset metadata only when the UI needs current cache size/checksum
  information

### 4. Persist the reference in the consumer app

Persist the provider-neutral value:

```text
img:01KW2...
```

Do not persist direct variant URLs as the primary domain value. URLs are useful
for rendering, but the reference is the stable application-level identifier.

## Rendering in browsers and apps

For simple rendering, use the desired variant URL from the asset API:

```html
<img
  src="https://img.example.com/images/assets/01KW2.../pdt.webp"
  width="100"
  height="100"
  alt="Product image"
>
```

For responsive browser rendering, use multiple named variant URLs:

```html
<picture>
  <source
    type="image/webp"
    media="(max-width: 600px)"
    srcset="https://img.example.com/images/assets/01KW2.../scoverm.webp"
  >
  <img
    src="https://img.example.com/images/assets/01KW2.../scoverd.webp"
    alt="Store cover"
    loading="lazy"
  >
</picture>
```

Modern browsers and mobile app image components support WebP. If an older
consumer cannot render WebP, that consumer needs an application-level fallback
strategy. This service does not generate JPG or PNG output variants in v1.

## Admin browser UI

Open:

```text
https://img.example.com/admin
```

The admin UI supports:

- dashboard counts
- table and gallery asset browsing
- manual browser upload
- source and variant previews
- retry, restore, and soft-delete asset actions
- manual generation of one variant or all variants for an asset
- database-backed variant management
- API client creation, rotation, enable/disable, and revocation

Admin uploads use the same direct-upload model as a consumer browser:

1. the admin form creates an upload intent through the authenticated admin
   session
2. the browser sends a raw `PUT` request to the upload URL
3. the asset detail page displays the source immediately and variant URLs from
   the asset snapshot

This means admin uploads are subject to the same file type, file size, PHP, and
web-server request-body limits as consumer uploads.

## Error handling

Common responses:

| Status | Meaning | Typical action |
|---:|---|---|
| `401` | Missing or invalid bearer token | Refresh credentials or login again |
| `404` | Asset or upload intent not found | Check the asset ID |
| `409` | Idempotency conflict, reused upload token, or invalid asset state | Create a new intent or fetch current asset state |
| `410` | Upload token expired | Create a new upload intent |
| `422` | Unsupported type, size mismatch, invalid bytes, dimensions too large, or processing validation failure | Show validation error to user |

The upload endpoint validates the actual file bytes. Do not trust the browser
`File.type` value alone.

## Delete workflow

Service API delete:

```bash
curl -X DELETE "https://img.example.com/api/media/assets/01KW2..." \
  -H "Authorization: Bearer ${SERVICE_API_TOKEN}" \
  -H "Accept: application/json"
```

Deletion is soft delete in v1. Deleted assets return no variants in the API
representation.

## Operational notes for integrators

- Run `php artisan image-service:check` after deployment.
- Keep Laravel scheduler enabled for cleanup tasks. Normal variant generation
  does not require cron, SSH, or a queue worker.
- If ModSecurity blocks raw image uploads, allow the relevant image
  `Content-Type` values for the upload endpoint or ask the hosting provider to
  adjust the WAF rule.
- Keep `IMAGE_MAX_UPLOAD_KIB` aligned with Plesk/PHP upload limits. If PHP
  allows 12 MiB and the application is configured for 10 MiB, the application
  will reject files over 10 MiB.
