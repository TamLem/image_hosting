<?php

namespace App\Http\Controllers;

use App\Enums\MediaAssetStatus;
use App\Models\MediaAsset;
use App\Services\Media\AssetVariantProcessor;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

final class AssetVariantController extends Controller
{
    public function __construct(private readonly AssetVariantProcessor $variants) {}

    public function __invoke(string $asset, string $variant): Response
    {
        $mediaAsset = MediaAsset::query()
            ->with('variants')
            ->findOrFail($asset);

        if ($mediaAsset->status === MediaAssetStatus::Deleted) {
            abort(SymfonyResponse::HTTP_NOT_FOUND);
        }

        $generated = $this->variants->cachedOrGenerate($mediaAsset, $variant);
        $disk = Storage::disk(config('image_service.storage.public_disk'));

        if (! $disk->exists($generated->storage_path)) {
            abort(SymfonyResponse::HTTP_NOT_FOUND);
        }

        return response($disk->get($generated->storage_path), SymfonyResponse::HTTP_OK, [
            'Content-Type' => 'image/webp',
            'Content-Length' => (string) $generated->bytes,
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
