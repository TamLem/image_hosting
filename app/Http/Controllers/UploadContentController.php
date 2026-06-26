<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class UploadContentController extends Controller
{
    public function __invoke(string $asset): JsonResponse
    {
        return response()->json([
            'message' => 'Upload ingestion is not implemented yet.',
            'assetId' => $asset,
        ], Response::HTTP_NOT_IMPLEMENTED);
    }
}
