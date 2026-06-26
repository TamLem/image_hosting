<?php

namespace App\Http\Controllers;

use App\Enums\MediaAssetStatus;
use App\Models\MediaAsset;
use App\Services\Media\AssetRepresentation;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class AssetController extends Controller
{
    public function __construct(private readonly AssetRepresentation $assets) {}

    public function show(string $asset): JsonResponse
    {
        $mediaAsset = MediaAsset::query()
            ->with('variants')
            ->findOrFail($asset);

        return response()->json($this->assets->toArray($mediaAsset));
    }

    public function destroy(string $asset): JsonResponse
    {
        $mediaAsset = MediaAsset::query()
            ->with('variants')
            ->findOrFail($asset);

        if ($mediaAsset->status === MediaAssetStatus::Uploading) {
            abort(Response::HTTP_CONFLICT, 'Asset is currently being processed.');
        }

        if ($mediaAsset->status !== MediaAssetStatus::Deleted) {
            $mediaAsset->transitionTo(MediaAssetStatus::Deleted);
            $mediaAsset->load('variants');
        }

        return response()->json($this->assets->toArray($mediaAsset));
    }
}
