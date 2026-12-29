<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domains\Dashboard\Services\ExecutiveDashboardService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class DashboardController extends Controller
{
    public function summary(Request $request, ExecutiveDashboardService $service): JsonResponse
    {
        $fiscalYear = (int) $request->integer('fiscal_year', 2026);
        $forceRefresh = $request->boolean('refresh', false);

        return response()->json([
            'success' => true,
            'data' => $service->summary($fiscalYear, $forceRefresh),
        ]);
    }
}
