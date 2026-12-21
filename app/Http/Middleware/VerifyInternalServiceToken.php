<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyInternalServiceToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expectedToken = (string) config('services.internal.token', '');
        if ($expectedToken === '') {
            return new JsonResponse([
                'message' => 'Internal service authentication is not configured.',
            ], 503);
        }

        $providedToken = (string) $request->header('X-Internal-Service-Token', '');
        if ($providedToken === '' || ! hash_equals($expectedToken, $providedToken)) {
            return new JsonResponse([
                'message' => 'Unauthenticated service request.',
            ], 401);
        }

        return $next($request);
    }
}
