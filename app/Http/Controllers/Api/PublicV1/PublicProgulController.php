<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\PublicV1;

use App\Domains\FlagshipProgram\Models\FlagshipProgram;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PublicProgulController extends Controller
{
    public function summary(Request $request): JsonResponse
    {
        $fiscalYear = (int) $request->integer('fiscal_year', 2026);

        $programs = FlagshipProgram::query()
            ->where('fiscal_year', $fiscalYear)
            ->where('status', 'active')
            ->where('is_public_published', true)
            ->get(['verified_progress_pct', 'verification_status', 'updated_at']);

        return response()->json([
            'success' => true,
            'data' => [
                'fiscal_year' => $fiscalYear,
                'published_programs_count' => $programs->count(),
                'avg_verified_progress_pct' => $programs->isNotEmpty()
                    ? round((float) $programs->avg('verified_progress_pct'), 2)
                    : 0.0,
                'verified_field_count' => $programs->where('verification_status', 'verified_field')->count(),
                'last_updated_at' => $programs->max('updated_at')?->toIso8601String(),
            ],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $fiscalYear = (int) $request->integer('fiscal_year', 2026);

        $programs = FlagshipProgram::query()
            ->with(['leadAgency:id,name,short_name'])
            ->withCount('activations')
            ->where('fiscal_year', $fiscalYear)
            ->where('status', 'active')
            ->where('is_public_published', true)
            ->orderBy('sort_order')
            ->orderBy('code')
            ->get()
            ->map(fn (FlagshipProgram $p): array => [
                'code' => $p->code,
                'fiscal_year' => $p->fiscal_year,
                'start_year' => $p->start_year,
                'end_year' => $p->end_year,
                'name' => $p->name,
                'description' => $p->description,
                'lead_agency' => $p->leadAgency?->name,
                'activations_count' => $p->activations_count,
                'verified_progress_pct' => $p->verified_progress_pct,
                'verification_status' => $p->verification_status,
                'updated_at' => $p->updated_at?->toIso8601String(),
            ]);

        return response()->json([
            'success' => true,
            'meta' => [
                'source' => 'E-Wali Kota Padang (Public Read-Only API)',
                'fiscal_year' => $fiscalYear,
                'note' => 'Hanya menampilkan capaian Program Unggulan yang telah diverifikasi.',
            ],
            'data' => $programs,
        ]);
    }

    public function show(string $code): JsonResponse
    {
        $program = FlagshipProgram::query()
            ->with([
                'leadAgency:id,name,short_name',
                'activations:id,flagship_program_id,code,name',
                'indicators.achievements' => fn ($q) => $q->whereIn('approval_status', ['verified_field', 'verified_doc']),
            ])
            ->where('code', $code)
            ->where('status', 'active')
            ->where('is_public_published', true)
            ->firstOrFail();

        return response()->json([
            'success' => true,
            'data' => [
                'code' => $program->code,
                'fiscal_year' => $program->fiscal_year,
                'start_year' => $program->start_year,
                'end_year' => $program->end_year,
                'name' => $program->name,
                'description' => $program->description,
                'lead_agency' => $program->leadAgency?->name,
                'activations' => $program->activations->map(fn ($act): array => [
                    'code' => $act->code,
                    'name' => $act->name,
                ]),
                'verified_progress_pct' => $program->verified_progress_pct,
                'verification_status' => $program->verification_status,
                'verified_indicators' => $program->indicators->map(fn ($ind): array => [
                    'level' => $ind->level,
                    'name' => $ind->name,
                    'unit' => $ind->unit,
                    'verified_achievements' => $ind->achievements->map(fn ($ach): array => [
                        'period' => $ach->period,
                        'verified_value' => $ach->verified_value ?? $ach->reported_value,
                        'verified_performance_pct' => $ach->verified_performance_pct ?? $ach->reported_performance_pct,
                        'status' => $ach->approval_status,
                    ]),
                ]),
            ],
        ]);
    }
}
