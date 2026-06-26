<?php

namespace App\Services\Media;

use App\Enums\MediaAssetStatus;
use App\Models\MediaAsset;
use App\Models\MediaUploadIntent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

final readonly class UploadIngestor
{
    public function __construct(
        private ImageProcessor $processor,
        private UploadAuthorization $authorization,
        private AssetRepresentation $assets,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function ingest(MediaAsset $asset, string $bytes, ?string $authorizationHeader): array
    {
        $stream = fopen('php://temp', 'w+b');

        if (! is_resource($stream)) {
            throw new \RuntimeException('Unable to create temporary upload stream.');
        }

        try {
            fwrite($stream, $bytes);
            rewind($stream);

            return $this->ingestStream($asset, $stream, $authorizationHeader);
        } finally {
            fclose($stream);
        }
    }

    /**
     * @param  resource  $stream
     * @return array<string, mixed>
     */
    public function ingestStream(MediaAsset $asset, mixed $stream, ?string $authorizationHeader): array
    {
        $asset->loadMissing('uploadIntent');
        $intent = $asset->uploadIntent;

        if (! $intent instanceof MediaUploadIntent) {
            abort(Response::HTTP_NOT_FOUND);
        }

        if (! is_resource($stream)) {
            throw new \InvalidArgumentException('Upload stream must be a resource.');
        }

        $this->ensureUploadAllowed($asset, $intent, $authorizationHeader);

        try {
            $temporarySourcePath = $this->streamToTemporarySource($asset, $intent, $stream);
            $bytes = Storage::disk(config('image_service.storage.temporary_disk'))->get($temporarySourcePath);
            $metadata = $this->inspectAndValidate($intent, $bytes);

            $asset->transitionTo(MediaAssetStatus::Uploading);

            $variantRows = $this->writeOutputs($asset, $intent, $bytes, (bool) $metadata['transparent']);
            $sourcePath = AssetStoragePath::privateSource($asset->id);

            $sourceStream = Storage::disk(config('image_service.storage.temporary_disk'))
                ->readStream($temporarySourcePath);

            if (! is_resource($sourceStream)) {
                throw new ImageProcessingException('source_write_failed', 'The uploaded source could not be stored.');
            }

            try {
                Storage::disk(config('image_service.storage.sources_disk'))->put($sourcePath, $sourceStream);
            } finally {
                fclose($sourceStream);
            }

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

            return $this->assets->toArray($asset);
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

    /**
     * @param  resource  $stream
     */
    private function streamToTemporarySource(MediaAsset $asset, MediaUploadIntent $intent, mixed $stream): string
    {
        $temporaryDisk = Storage::disk(config('image_service.storage.temporary_disk'));
        $temporarySourcePath = AssetStoragePath::temporarySource($asset->id);
        $absolutePath = $temporaryDisk->path($temporarySourcePath);
        $directory = dirname($absolutePath);

        if (! is_dir($directory) && ! mkdir($directory, 0755, true) && ! is_dir($directory)) {
            throw new ImageProcessingException('temporary_write_failed', 'The upload could not be written to temporary storage.');
        }

        $destination = fopen($absolutePath, 'wb');

        if (! is_resource($destination)) {
            throw new ImageProcessingException('temporary_write_failed', 'The upload could not be written to temporary storage.');
        }

        $actualBytes = 0;
        $maximumBytes = config('image_service.limits.maximum_upload_kib') * 1024;

        try {
            while (! feof($stream)) {
                $chunk = fread($stream, 1024 * 1024);

                if ($chunk === false) {
                    throw new ImageProcessingException('upload_read_failed', 'The upload body could not be read.');
                }

                if ($chunk === '') {
                    continue;
                }

                $actualBytes += strlen($chunk);

                if ($actualBytes > $maximumBytes) {
                    throw new ImageProcessingException('upload_too_large', 'Upload exceeds the configured byte limit.');
                }

                $this->writeChunk($destination, $chunk);
            }
        } catch (ImageProcessingException $exception) {
            fclose($destination);
            $temporaryDisk->delete($temporarySourcePath);

            throw $exception;
        }

        fclose($destination);

        $this->validateDeclaredBytes($intent, $actualBytes);

        return $temporarySourcePath;
    }

    /**
     * @param  resource  $destination
     */
    private function writeChunk(mixed $destination, string $chunk): void
    {
        $offset = 0;
        $length = strlen($chunk);

        while ($offset < $length) {
            $written = fwrite($destination, substr($chunk, $offset));

            if ($written === false || $written === 0) {
                throw new ImageProcessingException('temporary_write_failed', 'The upload could not be written to temporary storage.');
            }

            $offset += $written;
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

    private function validateDeclaredBytes(MediaUploadIntent $intent, int $actualBytes): void
    {
        if ($actualBytes < 1) {
            throw new ImageProcessingException('empty_upload', 'Upload body is empty.');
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
