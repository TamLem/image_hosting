<?php

namespace App\Http\Controllers;

use App\Services\System\ReadinessProbe;
use Illuminate\Http\JsonResponse;

class HealthController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'service' => config('app.name'),
            'status' => 'ok',
        ]);
    }

    public function live(): JsonResponse
    {
        return response()->json(['status' => 'live']);
    }

    public function ready(ReadinessProbe $probe): JsonResponse
    {
        $result = $probe->inspect();

        return response()->json(
            ['status' => $result['ready'] ? 'ready' : 'not_ready'] + $result,
            $result['ready'] ? 200 : 503,
        );
    }
}
