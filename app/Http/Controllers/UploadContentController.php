<?php

namespace App\Http\Controllers;

use App\Models\MediaAsset;
use App\Services\Media\UploadIngestor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class UploadContentController extends Controller
{
    public function __construct(private UploadIngestor $ingestor) {}

    public function __invoke(Request $request, string $asset): JsonResponse
    {
        $mediaAsset = MediaAsset::query()->findOrFail($asset);

        return response()->json(
            $this->ingestor->ingestStream($mediaAsset, $request->getContent(true), $request->header('Authorization')),
        );
    }
}
