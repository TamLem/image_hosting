<?php

namespace App\Http\Middleware;

use App\Models\ApiClient;
use App\Services\Media\UploadAuthorization;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class AuthenticateServiceRequest
{
    public function __construct(private UploadAuthorization $authorization) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $providedToken = $this->authorization->extractBearerToken($request->header('Authorization'));

        if ($providedToken === null) {
            return response()->json([
                'message' => 'Unauthenticated.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $client = ApiClient::query()
            ->where('secret_hash', $this->authorization->hashToken($providedToken))
            ->where('enabled', true)
            ->first();

        if (! $client) {
            return response()->json([
                'message' => 'Unauthenticated.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $client->forceFill([
            'last_used_at' => now(),
            'request_count' => $client->request_count + 1,
        ])->save();

        $request->attributes->set('service_client_id', $client->client_id);

        return $next($request);
    }
}
