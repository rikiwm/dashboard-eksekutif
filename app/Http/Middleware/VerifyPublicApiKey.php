<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class VerifyPublicApiKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $configuredKey = (string) env('PUBLIC_API_KEY', 'ewk-padang-public-dev-key-2026');
        $providedKey = (string) $request->header('X-API-Key', '');

        if ($providedKey === '' || ! hash_equals($configuredKey, $providedKey)) {
            return new JsonResponse([
                'success' => false,
                'error' => [
                    'code' => 'UNAUTHORIZED_API_KEY',
                    'message' => 'X-API-Key header tidak valid atau tidak ditemukan.',
                    'details' => [],
                ],
            ], 401);
        }

        return $next($request);
    }
}
