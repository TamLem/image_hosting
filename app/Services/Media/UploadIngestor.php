<?php

namespace App\Services\Media;

use App\Enums\MediaAssetStatus;
use App\Models\MediaAsset;
use App\Models\MediaAssetVariant;
use App\Models\MediaUploadIntent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

final readonly class UploadIngestor
{
    public function __construct(
        private ImageProcessor $processor,
        private UploadAuthorization $authorization,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function ingest(MediaAsset $asset, string $bytes, ?string $authorizationHeader): array
    {
        $asset->loadMissing('uploadIntent');
        $intent = $asset->uploadIntent;

        if (! $intent instanceof MediaUploadIntent) {
            abort(Response::HTTP_NOT_FOUND);
        }

        $this->ensureUploadAllowed($asset, $intent, $authorizationHeader);

        try {
            $this->validateDeclaredBytes($intent, $bytes);
            $metadata = $this->inspectAndValidate($intent, $bytes);

            $asset->transitionTo(MediaAssetStatus::Uploading);

            $variantRows = $this->writeOutputs($asset, $intent, $bytes, (bool) $metadata['transparent']);
            $sourcePath = AssetStoragePath::privateSource($asset->id);

            Storage::disk(config('image_service.storage.sources_disk'))->put($sourcePath, $bytes);

            DB::transaction(function () use ($asset, $intent, $metadata, $sourcePath, $variantRows): void {
                $asset->fill([
                    'detected_media_type' => $metadata['mime'],
                    'source_width' => $metadata['width'],
                    'source_height' => $metadata['height'],
                    'source_bytes' => $metadata['bytes'],
                    'source_checksum' => $metadata['checksum'],
                    'source_storage_path' => $sourcePath,
                    'public_base_path' => AssetStoragePath::publicDirectory($asset->id),
                    'failure_code' => null,
                    'failure_detail' => null,
                ]);
                $asset->save();

                $asset->variants()->delete();

                foreach ($variantRows as $row) {
                    $asset->variants()->create($row);
                }

                $intent->used_at = now();
                $intent->save();
            });

            $asset->transitionTo(MediaAssetStatus::Ready);

            return [
                'assetId' => $asset->id,
                'assetReference' => AssetReference::image($asset->id)->canonical(),
                'status' => $asset->status->value,
                'source' => [
                    'mediaType' => $asset->detected_media_type,
                    'width' => $asset->source_width,
                    'height' => $asset->source_height,
                    'bytes' => $asset->source_bytes,
                    'checksum' => $asset->source_checksum,
                ],
                'variants' => $asset->variants()
                    ->orderBy('variant_name')
                    ->orderBy('format')
                    ->get()
                    ->map(fn (MediaAssetVariant $variant): array => [
                        'name' => $variant->variant_name,
                        'format' => $variant->format,
                        'width' => $variant->width,
                        'height' => $variant->height,
                        'bytes' => $variant->bytes,
                        'checksum' => $variant->checksum,
                        'url' => $variant->public_url_path,
                    ])
                    ->values()
                    ->all(),
            ];
        } catch (ImageProcessingException $exception) {
            $this->cleanupFailedUpload($asset);
            $this->markFailed($asset, $exception);

            abort(Response::HTTP_UNPROCESSABLE_ENTITY, $exception->getMessage());
        } catch (\Throwable $exception) {
            $this->cleanupFailedUpload($asset);
            $this->markFailed(
                $asset,
                new ImageProcessingException('processing_failed', 'The upload could not be processed.'),
            );

            throw $exception;
        } finally {
            Storage::disk(config('image_service.storage.temporary_disk'))
                ->deleteDirectory(AssetStoragePath::temporaryDirectory($asset->id));
        }
    }

    private function ensureUploadAllowed(
        MediaAsset $asset,
        MediaUploadIntent $intent,
        ?string $authorizationHeader,
    ): void {
        if ($asset->status === MediaAssetStatus::Ready) {
            abort(Response::HTTP_CONFLICT, 'Asset is already ready.');
        }

        if ($asset->status !== MediaAssetStatus::Pending) {
            abort(Response::HTTP_CONFLICT, 'Asset is not accepting uploads.');
        }

        if ($intent->used_at !== null) {
            abort(Response::HTTP_CONFLICT, 'Upload token has already been used.');
        }

        if ($intent->expires_at->isPast()) {
            abort(Response::HTTP_GONE, 'Upload token has expired.');
        }

        $token = $this->extractBearerToken($authorizationHeader);

        if (! $this->authorization->tokenMatches($token, $intent->upload_token_hash)) {
            abort(Response::HTTP_UNAUTHORIZED, 'Invalid upload token.');
        }
    }

    private function extractBearerToken(?string $authorizationHeader): string
    {
        if (! is_string($authorizationHeader) || ! str_starts_with($authorizationHeader, 'Bearer ')) {
            abort(Response::HTTP_UNAUTHORIZED, 'Missing upload token.');
        }

        return substr($authorizationHeader, 7);
    }

    private function validateDeclaredBytes(MediaUploadIntent $intent, string $bytes): void
    {
        $actualBytes = strlen($bytes);
        $maximumBytes = config('image_service.limits.maximum_upload_kib') * 1024;

        if ($actualBytes < 1) {
            throw new ImageProcessingException('empty_upload', 'Upload body is empty.');
        }

        if ($actualBytes > $maximumBytes) {
            throw new ImageProcessingException('upload_too_large', 'Upload exceeds the configured byte limit.');
        }

        if ($intent->declared_bytes !== null && $intent->declared_bytes !== $actualBytes) {
            throw new ImageProcessingException('declared_size_mismatch', 'Declared byte count does not match upload body.');
        }
    }

    /**
     * @return array{width: int, height: int, mime: string, bytes: int, checksum: string, transparent: bool}
     */
    private function inspectAndValidate(MediaUploadIntent $intent, string $bytes): array
    {
        $finfoMime = finfo_buffer(finfo_open(FILEINFO_MIME_TYPE), $bytes);

        if (! in_array($finfoMime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw new ImageProcessingException('unsupported_media_type', 'Only JPEG, PNG, and WebP uploads are supported.');
        }

        if ($intent->declared_media_type !== null && $intent->declared_media_type !== $finfoMime) {
            throw new ImageProcessingException('declared_media_type_mismatch', 'Declared media type does not match upload body.');
        }

        $metadata = $this->processor->inspect($bytes);

        if ($metadata['mime'] !== $finfoMime) {
            throw new ImageProcessingException('media_type_mismatch', 'Detected media type is inconsistent.');
        }

        $maximumDimension = config('image_service.limits.maximum_dimension');
        $maximumPixels = config('image_service.limits.maximum_pixels');

        if ($metadata['width'] > $maximumDimension || $metadata['height'] > $maximumDimension) {
            throw new ImageProcessingException('dimensions_too_large', 'Image dimensions exceed the configured limit.');
        }

        if (($metadata['width'] * $metadata['height']) > $maximumPixels) {
            throw new ImageProcessingException('pixel_count_too_large', 'Image pixel count exceeds the configured limit.');
        }

        return $metadata;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function writeOutputs(
        MediaAsset $asset,
        MediaUploadIntent $intent,
        string $bytes,
        bool $hasTransparency,
    ): array {
        $temporaryDisk = Storage::disk(config('image_service.storage.temporary_disk'));
        $publicDisk = Storage::disk(config('image_service.storage.public_disk'));
        $rows = [];
        $fallbackFormat = $hasTransparency ? 'png' : 'jpg';

        foreach ($intent->variant_snapshot as $variant) {
            foreach (['webp', $fallbackFormat] as $format) {
                $processed = $this->processor->process($bytes, $variant, $format);
                $temporaryPath = AssetStoragePath::temporaryVariant($asset->id, $variant['name'], $format);
                $publicPath = AssetStoragePath::publicVariant($asset->id, $variant['name'], $format);

                $temporaryDisk->put($temporaryPath, $processed->bytes);
                $publicDisk->put($publicPath, $temporaryDisk->get($temporaryPath));

                $rows[] = [
                    'variant_name' => $variant['name'],
                    'format' => $format,
                    'width' => $processed->width,
                    'height' => $processed->height,
                    'bytes' => strlen($processed->bytes),
                    'checksum' => hash('sha256', $processed->bytes),
                    'storage_path' => $publicPath,
                    'public_url_path' => $publicDisk->url($publicPath),
                ];
            }
        }

        return $rows;
    }

    private function cleanupFailedUpload(MediaAsset $asset): void
    {
        Storage::disk(config('image_service.storage.sources_disk'))
            ->delete(AssetStoragePath::privateSource($asset->id));
        Storage::disk(config('image_service.storage.public_disk'))
            ->deleteDirectory(AssetStoragePath::publicDirectory($asset->id));
    }

    private function markFailed(MediaAsset $asset, ImageProcessingException $exception): void
    {
        if (! in_array($asset->status, [MediaAssetStatus::Pending, MediaAssetStatus::Uploading], true)) {
            return;
        }

        $asset->failure_code = $exception->codeName;
        $asset->failure_detail = $exception->getMessage();
        $asset->transitionTo(MediaAssetStatus::Failed);
    }
}
