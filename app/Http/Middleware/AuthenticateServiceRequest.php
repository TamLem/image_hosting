<?php

namespace App\Http\Middleware;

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
        $configuredToken = config('image_service.service_api.bearer_token');

        if (! $this->authorization->bearerTokenMatches($configuredToken, $request->header('Authorization'))) {
            return response()->json([
                'message' => 'Unauthenticated.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $request->attributes->set(
            'service_client_id',
            config('image_service.service_api.client_id', 'ecommerce'),
        );

        return $next($request);
    }
}
