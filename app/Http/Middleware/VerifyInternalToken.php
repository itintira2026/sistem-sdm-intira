<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyInternalToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expectedToken = config('services.internal_sync.token');

        if (!is_string($expectedToken) || trim($expectedToken) === '') {
            return response()->json([
                'success' => false,
                'message' => 'Internal sync token is not configured.',
            ], 500);
        }

        $providedToken = (string) $request->header('X-Internal-Token', '');

        if ($providedToken === '' || !hash_equals($expectedToken, $providedToken)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized: invalid internal token.',
            ], 401);
        }

        return $next($request);
    }
}
