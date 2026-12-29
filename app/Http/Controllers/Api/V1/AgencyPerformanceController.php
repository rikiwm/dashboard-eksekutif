<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domains\AgencyPerformance\Models\Activity;
use App\Domains\AgencyPerformance\Models\AgencyIndicator;
use App\Domains\AgencyPerformance\Models\AgencyProgram;
use App\Domains\AgencyPerformance\Models\PublicService;
use App\Domains\AgencyPerformance\Models\SipdNomenclature;
use App\Domains\AgencyPerformance\Models\SubActivity;
use App\Domains\AgencyPerformance\Models\SubActivityPeriodSnapshot;
use App\Domains\Organization\Models\Agency;
use App\Domains\Organization\Services\AgencyScopeGuard;
use App\Domains\RuleEngine\Models\Finding;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AgencyPerformanceController extends Controller
{
    private const float FIN_PHYS_ANOMALY_THRESHOLD = 15.0;

    private const float CURVE_LAG_ANOMALY_THRESHOLD = 15.0;

    public function index(Request $request): JsonResponse
    {
        $agencyId = $request->filled('agency_id') ? (string) $request->string('agency_id') : null;

        $subActivities = SubActivity::query()
            ->with([
                'nomenclature:id,code,name,performance_desc,indicator_name,unit',
                'agency:id,code,name,short_name',
                'activity:id,agency_program_id,code,name',
                'activity.agencyProgram:id,code,name',
                'linkedActionPlans:id,flagship_program_id,sub_activity_id,title,reported_progress_pct,verified_progress_pct',
                'linkedActionPlans.flagshipProgram:id,code,name',
                'fieldVisits' => static fn ($q) => $q->with('verifier:id,name')->orderByDesc('created_at')->limit(5),
            ])
            ->when($agencyId, static fn ($q) => $q->where('agency_id', $agencyId))
            ->orderByDesc('budget_ceiling')
            ->get()
            ->map(function (SubActivity $sub): array {
                $effectivePhysical = $sub->verified_physical_pct ?? $sub->physical_pct;
                $finPhysGap = round((float) $sub->financial_pct - (float) $effectivePhysical, 2);
                $curveLag = round((float) $sub->planned_pct - (float) $sub->financial_pct, 2);
                $linkedPlans = $sub->linkedActionPlans;

                return array_merge($sub->toArray(), [
                    'fin_phys_gap' => $finPhysGap,
                    'is_fin_phys_anomaly' => $finPhysGap >= self::FIN_PHYS_ANOMALY_THRESHOLD,
                    'plan_deviation' => round((float) $effectivePhysical - (float) $sub->planned_pct, 2),
                    'comparison_mode' => $linkedPlans->isNotEmpty() ? 'progul_linked' : 'scurve',
                    'linked_progul_verified_pct' => $linkedPlans->isNotEmpty()
                        ? round((float) $linkedPlans->avg('verified_progress_pct'), 1)
                        : null,
                    'curve_lag_pct' => $curveLag,
                    'is_curve_lag_anomaly' => $curveLag > self::CURVE_LAG_ANOMALY_THRESHOLD,
                ]);
            })
            ->values();

        $services = PublicService::query()
            ->with([
                'agency:id,code,name,short_name',
                'fieldVisits' => static fn ($q) => $q->with('verifier:id,name')->orderByDesc('created_at')->limit(5),
            ])
            ->withCount('publicIssues')
            ->when($agencyId, static fn ($q) => $q->where('agency_id', $agencyId))
            ->orderBy('name')
            ->get()
            ->map(function (PublicService $svc): array {
                $effectiveSla = (int) ($svc->verified_sla_minutes ?? $svc->avg_completion_minutes);
                $slaGap = $effectiveSla - (int) $svc->sla_minutes;

                return array_merge($svc->toArray(), [
                    'effective_sla_minutes' => $effectiveSla,
                    'sla_breached' => $slaGap > 0,
                    'sla_gap_minutes' => $slaGap,
                ]);
            })
            ->values();

        $agencyIndicators = AgencyIndicator::query()
            ->with([
                'agency:id,code,name,short_name',
                'subActivity:id,code,name,verification_status,physical_pct,verified_physical_pct',
            ])
            ->when($agencyId, static fn ($q) => $q->where('agency_id', $agencyId))
            ->orderBy('code')
            ->get()
            ->map(function (AgencyIndicator $ind): array {
                $unverifiedSub = $ind->subActivity !== null
                    && ! in_array($ind->subActivity->verification_status, ['verified_field', 'verified_doc'], true);

                return array_merge($ind->toArray(), [
                    'is_r_opd_03_anomaly' => $ind->achievement_pct >= 100.0 && $unverifiedSub,
                ]);
            })
            ->values();

        $findings = Finding::query()
            ->with(['ruleDefinition:id,code,name,module', 'agency:id,short_name'])
            ->whereIn('status', ['open', 'escalated', 'in_progress'])
            ->when($agencyId, static fn ($q) => $q->where('agency_id', $agencyId))
            ->orderByDesc('created_at')
            ->get();

        $agencies = Agency::query()
            ->select(['id', 'code', 'name', 'short_name', 'type'])
            ->orderBy('name')
            ->get();

        $subByAgency = $subActivities->groupBy('agency_id');
        $svcByAgency = $services->groupBy('agency_id');
        $indByAgency = $agencyIndicators->groupBy('agency_id');
        $findingsByAgency = $findings->groupBy('agency_id');

        $agencyScorecards = $agencies
            ->when($agencyId, static fn ($col) => $col->where('id', $agencyId))
            ->map(function (Agency $agency) use ($subByAgency, $svcByAgency, $indByAgency, $findingsByAgency): array {
                $subs = $subByAgency->get($agency->id, collect());
                $svcs = $svcByAgency->get($agency->id, collect());
                $inds = $indByAgency->get($agency->id, collect());
                $opdFindings = $findingsByAgency->get($agency->id, collect());

                $ceiling = (float) $subs->sum('budget_ceiling');
                $realized = (float) $subs->sum('budget_realized');
                $financialPct = $ceiling > 0.0 ? round(($realized / $ceiling) * 100, 1) : 0.0;

                $avgPhysical = $subs->isNotEmpty() ? round((float) $subs->avg('physical_pct'), 1) : 0.0;
                $verifiedSubs = $subs->filter(static fn (array $s): bool => $s['verified_physical_pct'] !== null);
                $avgVerifiedPhysical = $verifiedSubs->isNotEmpty()
                    ? round((float) $verifiedSubs->avg('verified_physical_pct'), 1)
                    : null;
                $avgPlanned = $subs->isNotEmpty() ? round((float) $subs->avg('planned_pct'), 1) : 0.0;

                $effectivePhysical = $avgVerifiedPhysical ?? $avgPhysical;
                $finPhysGap = round($financialPct - $effectivePhysical, 1);

                $slaBreachedCount = $svcs->filter(static fn (array $s): bool => (bool) $s['sla_breached'])->count();
                $slaCompliantCount = $svcs->count() - $slaBreachedCount;

                $scoredSvcs = $svcs->filter(static fn (array $s): bool => $s['satisfaction_score'] !== null);
                $avgSatisfaction = $scoredSvcs->isNotEmpty()
                    ? round((float) $scoredSvcs->avg('satisfaction_score'), 1)
                    : null;

                $ekinerjaAvg = $inds->isNotEmpty() ? round((float) $inds->avg('achievement_pct'), 1) : null;
                $rOpd03Count = $inds->filter(static fn (array $i): bool => (bool) $i['is_r_opd_03_anomaly'])->count();

                $allVisits = $subs->flatMap(static fn (array $s): array => $s['field_visits'] ?? [])
                    ->merge($svcs->flatMap(static fn (array $s): array => $s['field_visits'] ?? []));

                $visitSummary = [
                    'total' => $allVisits->count(),
                    'sesuai' => $allVisits->where('result', 'sesuai')->count(),
                    'sebagian' => $allVisits->where('result', 'sebagian')->count(),
                    'tidak_sesuai' => $allVisits->where('result', 'tidak_sesuai')->count(),
                    'pending' => $allVisits->where('result', 'pending')->count(),
                ];

                $verifiedSamples = $subs->filter(fn (array $s): bool => $this->isVerifiedOrSampled((string) $s['verification_status']))->count()
                    + $svcs->filter(fn (array $s): bool => $this->isVerifiedOrSampled((string) $s['verification_status']))->count();

                $hasActivity = $subs->isNotEmpty() || $svcs->isNotEmpty() || $inds->isNotEmpty();

                $slaCompliancePct = $svcs->isNotEmpty() ? ($slaCompliantCount / $svcs->count()) * 100.0 : 100.0;
                $rawConfidence = $hasActivity
                    ? max(
                        0.0,
                        min(
                            100.0,
                            90.0 - max(0.0, $finPhysGap) * 0.8 - ($opdFindings->count() * 8.0) - ($slaBreachedCount * 10.0),
                        ),
                    )
                    : 0.0;
                $confidenceScore = round($rawConfidence, 1);

                $compositeScore = $hasActivity
                    ? round(
                        ($financialPct * 0.25)
                        + ($effectivePhysical * 0.30)
                        + (($ekinerjaAvg ?? $effectivePhysical) * 0.20)
                        + ($slaCompliancePct * 0.15)
                        + ($confidenceScore * 0.10),
                        1,
                    )
                    : 0.0;

                return [
                    'agency_id' => $agency->id,
                    'code' => $agency->code,
                    'name' => $agency->name,
                    'short_name' => $agency->short_name,
                    'type' => $agency->type,
                    'has_activity' => $hasActivity,
                    'sub_activities_count' => $subs->count(),
                    'total_budget_ceiling' => $ceiling,
                    'total_budget_realized' => $realized,
                    'financial_pct' => $financialPct,
                    'avg_physical_pct' => $avgPhysical,
                    'avg_verified_physical_pct' => $avgVerifiedPhysical,
                    'avg_planned_pct' => $avgPlanned,
                    'fin_phys_gap' => $finPhysGap,
                    'fin_phys_anomaly_count' => $subs->filter(static fn (array $s): bool => (bool) $s['is_fin_phys_anomaly'])->count(),
                    'services_count' => $svcs->count(),
                    'sla_compliant_count' => $slaCompliantCount,
                    'sla_breached_count' => $slaBreachedCount,
                    'avg_satisfaction_score' => $avgSatisfaction,
                    'ekinerja_count' => $inds->count(),
                    'ekinerja_avg_pct' => $ekinerjaAvg,
                    'r_opd_03_count' => $rOpd03Count,
                    'open_findings_count' => $opdFindings->count(),
                    'verified_samples_count' => $verifiedSamples,
                    'field_visit_summary' => $visitSummary,
                    'confidence_score' => $confidenceScore,
                    'composite_score' => $compositeScore,
                ];
            })
            ->sortByDesc(static fn (array $row): array => [$row['has_activity'] ? 1 : 0, $row['composite_score']])
            ->values()
            ->map(static function (array $row, int $idx): array {
                $row['rank'] = $idx + 1;

                return $row;
            });

        $totalCeiling = (float) $subActivities->sum('budget_ceiling');
        $totalRealized = (float) $subActivities->sum('budget_realized');
        $overallFinancialPct = $totalCeiling > 0.0 ? round(($totalRealized / $totalCeiling) * 100, 1) : 0.0;
        $verifiedSubList = $subActivities->filter(static fn (array $s): bool => $s['verified_physical_pct'] !== null);
        $scoredSvcList = $services->filter(static fn (array $s): bool => $s['satisfaction_score'] !== null);
        $slaBreachedTotal = $services->filter(static fn (array $s): bool => (bool) $s['sla_breached'])->count();

        $verifiedSamplesTotal = $subActivities->filter(fn (array $s): bool => $this->isVerifiedOrSampled((string) $s['verification_status']))->count()
            + $services->filter(fn (array $s): bool => $this->isVerifiedOrSampled((string) $s['verification_status']))->count();

        $avgPhysical = $subActivities->isNotEmpty() ? round((float) $subActivities->avg('physical_pct'), 1) : 0.0;
        $avgVerifiedPhysical = $verifiedSubList->isNotEmpty() ? round((float) $verifiedSubList->avg('verified_physical_pct'), 1) : null;
        $avgPlanned = $subActivities->isNotEmpty() ? round((float) $subActivities->avg('planned_pct'), 1) : 0.0;
        $activeScorecards = $agencyScorecards->where('has_activity', true);

        $summary = [
            'total_agencies' => $agencyScorecards->count(),
            'total_sub_activities' => $subActivities->count(),
            'total_budget_ceiling' => $totalCeiling,
            'total_budget_realized' => $totalRealized,
            'overall_financial_pct' => $overallFinancialPct,
            'avg_physical_pct' => $avgPhysical,
            'avg_verified_physical_pct' => $avgVerifiedPhysical,
            'avg_planned_pct' => $avgPlanned,
            'fin_phys_anomaly_count' => $subActivities->filter(static fn (array $s): bool => (bool) $s['is_fin_phys_anomaly'])->count(),
            'r_opd_01_count' => $subActivities->filter(static fn (array $s): bool => (bool) $s['is_curve_lag_anomaly'])->count(),
            'total_ekinerja_indicators' => $agencyIndicators->count(),
            'avg_ekinerja_pct' => $agencyIndicators->isNotEmpty() ? round((float) $agencyIndicators->avg('achievement_pct'), 1) : null,
            'r_opd_03_count' => $agencyIndicators->filter(static fn (array $i): bool => (bool) $i['is_r_opd_03_anomaly'])->count(),
            'total_services' => $services->count(),
            'sla_compliant_count' => $services->count() - $slaBreachedTotal,
            'sla_breached_count' => $slaBreachedTotal,
            'avg_satisfaction_score' => $scoredSvcList->isNotEmpty() ? round((float) $scoredSvcList->avg('satisfaction_score'), 1) : null,
            'verified_samples_count' => $verifiedSamplesTotal,
            'total_sampleable_count' => $subActivities->count() + $services->count(),
            'open_findings_count' => $findings->count(),
            'avg_confidence_score' => $activeScorecards->isNotEmpty() ? round((float) $activeScorecards->avg('confidence_score'), 1) : null,
        ];

        $sCurve = $this->buildSCurve($agencyId, $avgPlanned, $overallFinancialPct, $avgPhysical, $avgVerifiedPhysical ?? $avgPhysical);

        return response()->json([
            'success' => true,
            'data' => [
                'summary' => $summary,
                'agencies' => $agencies,
                'agency_scorecards' => $agencyScorecards,
                'sub_activities' => $subActivities,
                'public_services' => $services,
                'agency_indicators' => $agencyIndicators,
                's_curve' => $sCurve,
                'findings' => $findings,
            ],
        ]);
    }

    public function storeSubActivity(Request $request, AgencyScopeGuard $scopeGuard): JsonResponse
    {
        $data = $request->validate([
            'agency_id' => ['required', 'uuid', 'exists:agencies,id'],
            'sipd_nomenclature_id' => ['required', 'uuid', 'exists:sipd_nomenclatures,id'],
            'fiscal_year' => ['sometimes', 'integer', 'min:2024', 'max:2035'],
            'name' => ['nullable', 'string', 'max:255'],
            'budget_ceiling' => ['required', 'numeric', 'min:0'],
            'budget_realized' => ['sometimes', 'numeric', 'min:0'],
            'physical_pct' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'planned_pct' => ['sometimes', 'numeric', 'min:0', 'max:100'],
        ]);

        $scopeGuard->assertCanAccessAgency($request->user(), (string) $data['agency_id']);

        $nomenclature = SipdNomenclature::query()
            ->with('parent.parent')
            ->findOrFail($data['sipd_nomenclature_id']);

        $fiscalYear = (int) ($data['fiscal_year'] ?? 2026);
        $kegNom = $nomenclature->parent;
        $progNom = $kegNom?->parent;
        $progCode = $progNom?->code ?? substr($nomenclature->code, 0, 7);
        $kegCode = $kegNom?->code ?? substr($nomenclature->code, 0, 12);
        $ceiling = (float) $data['budget_ceiling'];
        $realized = (float) ($data['budget_realized'] ?? 0);
        $financialPct = $ceiling > 0.0 ? round(min(100.0, ($realized / $ceiling) * 100.0), 2) : 0.0;

        $program = AgencyProgram::query()->firstOrCreate(
            ['agency_id' => $data['agency_id'], 'fiscal_year' => $fiscalYear, 'code' => $progCode],
            [
                'sipd_nomenclature_id' => $progNom?->id,
                'name' => $progNom?->name ?? "Program {$progCode}",
                'budget_ceiling' => $ceiling,
                'input_channel' => 'manual',
            ]
        );

        $activity = Activity::query()->firstOrCreate(
            ['agency_program_id' => $program->id, 'code' => $kegCode],
            [
                'sipd_nomenclature_id' => $kegNom?->id,
                'name' => $kegNom?->name ?? "Kegiatan {$kegCode}",
                'budget_ceiling' => $ceiling,
            ]
        );

        $subActivity = SubActivity::query()->updateOrCreate(
            ['code' => $nomenclature->code],
            [
                'sipd_nomenclature_id' => $nomenclature->id,
                'activity_id' => $activity->id,
                'agency_id' => $data['agency_id'],
                'name' => $data['name'] ?? $nomenclature->name,
                'budget_ceiling' => $ceiling,
                'budget_realized' => $realized,
                'financial_pct' => $financialPct,
                'physical_pct' => (float) ($data['physical_pct'] ?? 0),
                'planned_pct' => (float) ($data['planned_pct'] ?? 0),
                'verification_status' => 'reported',
                'input_channel' => 'manual',
            ]
        );

        return response()->json([
            'success' => true,
            'data' => $subActivity->fresh(['agency:id,code,name,short_name', 'activity.agencyProgram:id,code,name', 'nomenclature:id,code,name']),
        ], 201);
    }

    public function updateSubActivity(Request $request, SubActivity $subActivity, AgencyScopeGuard $scopeGuard): JsonResponse
    {
        $scopeGuard->assertCanAccessAgency($request->user(), $subActivity->agency_id);
        $data = $request->validate([
            'budget_realized' => ['required', 'numeric', 'min:0'],
            'physical_pct' => ['required', 'numeric', 'min:0', 'max:100'],
            'planned_pct' => ['sometimes', 'numeric', 'min:0', 'max:100'],
        ]);

        $budgetRealized = (float) $data['budget_realized'];
        $financialPct = $subActivity->budget_ceiling > 0.0
            ? round(min(100.0, ($budgetRealized / $subActivity->budget_ceiling) * 100.0), 2)
            : 0.0;

        $payload = [
            'budget_realized' => $budgetRealized,
            'financial_pct' => $financialPct,
            'physical_pct' => (float) $data['physical_pct'],
        ];

        if (array_key_exists('planned_pct', $data)) {
            $payload['planned_pct'] = (float) $data['planned_pct'];
        }

        $subActivity->update($payload);

        return response()->json([
            'success' => true,
            'data' => $subActivity->fresh(['agency:id,code,name,short_name', 'activity.agencyProgram:id,code,name']),
        ]);
    }

    public function updatePublicService(Request $request, PublicService $publicService, AgencyScopeGuard $scopeGuard): JsonResponse
    {
        $scopeGuard->assertCanAccessAgency($request->user(), $publicService->agency_id);
        $data = $request->validate([
            'avg_completion_minutes' => ['required', 'integer', 'min:1'],
            'monthly_volume' => ['required', 'integer', 'min:0'],
            'complaint_count' => ['required', 'integer', 'min:0'],
            'satisfaction_score' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        $publicService->update([
            'avg_completion_minutes' => (int) $data['avg_completion_minutes'],
            'monthly_volume' => (int) $data['monthly_volume'],
            'complaint_count' => (int) $data['complaint_count'],
            'satisfaction_score' => $data['satisfaction_score'] !== null ? (float) $data['satisfaction_score'] : null,
        ]);

        return response()->json([
            'success' => true,
            'data' => $publicService->fresh(['agency:id,code,name,short_name']),
        ]);
    }

    public function updateIndicator(Request $request, AgencyIndicator $agencyIndicator, AgencyScopeGuard $scopeGuard): JsonResponse
    {
        $scopeGuard->assertCanAccessAgency($request->user(), $agencyIndicator->agency_id);
        $data = $request->validate([
            'realized_value' => ['required', 'numeric', 'min:0'],
            'target_value' => ['sometimes', 'numeric', 'min:0.01'],
        ]);

        $targetValue = array_key_exists('target_value', $data)
            ? (float) $data['target_value']
            : (float) $agencyIndicator->target_value;
        $realizedValue = (float) $data['realized_value'];
        $achievementPct = $targetValue > 0.0
            ? round(min(120.0, ($realizedValue / $targetValue) * 100.0), 2)
            : 0.0;

        $agencyIndicator->update([
            'target_value' => $targetValue,
            'realized_value' => $realizedValue,
            'achievement_pct' => $achievementPct,
        ]);

        return response()->json([
            'success' => true,
            'data' => $agencyIndicator->fresh(['agency:id,code,name,short_name', 'subActivity:id,code,name,verification_status']),
        ]);
    }

    public function nomenclatures(Request $request): JsonResponse
    {
        $onlyKabkota = $request->boolean('only_kabkota', true);
        $status = (string) $request->string('status', 'active');
        $perPage = max(1, min(100, (int) $request->integer('per_page', 25)));

        $query = SipdNomenclature::query()
            ->with('parent:id,code,name,level')
            ->withCount('children')
            ->when($onlyKabkota, static fn ($q) => $q->where('is_reguler_kabkota', true))
            ->when($status === 'active', static fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', static fn ($q) => $q->where('is_active', false))
            ->when($request->filled('level'), static fn ($q) => $q->where('level', (string) $request->string('level')))
            ->when($request->filled('urusan_code'), static fn ($q) => $q->where('urusan_code', (string) $request->string('urusan_code')))
            ->when($request->filled('bidang_code'), static fn ($q) => $q->where('bidang_code', (string) $request->string('bidang_code')))
            ->when($request->filled('parent_id'), static fn ($q) => $q->where('parent_id', (string) $request->string('parent_id')))
            ->when($request->filled('search'), static function ($q) use ($request): void {
                $term = '%' . trim((string) $request->string('search')) . '%';
                $q->where(static function ($sub) use ($term): void {
                    $sub->where('code', 'ilike', $term)
                        ->orWhere('name', 'ilike', $term)
                        ->orWhere('indicator_name', 'ilike', $term);
                });
            })
            ->orderBy('code');

        $paginated = $query->paginate($perPage);

        $countsByLevel = SipdNomenclature::query()
            ->when($onlyKabkota, static fn ($q) => $q->where('is_reguler_kabkota', true))
            ->when($status === 'active', static fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', static fn ($q) => $q->where('is_active', false))
            ->selectRaw('level, COUNT(*) as total')
            ->groupBy('level')
            ->pluck('total', 'level');

        $activeCount = SipdNomenclature::query()
            ->when($onlyKabkota, static fn ($q) => $q->where('is_reguler_kabkota', true))
            ->where('is_active', true)
            ->count();

        $inactiveCount = SipdNomenclature::query()
            ->when($onlyKabkota, static fn ($q) => $q->where('is_reguler_kabkota', true))
            ->where('is_active', false)
            ->count();

        return response()->json([
            'success' => true,
            'data' => $paginated->items(),
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
                'counts_by_level' => $countsByLevel,
                'active_count' => $activeCount,
                'inactive_count' => $inactiveCount,
            ],
        ]);
    }

    public function updateNomenclatureStatus(Request $request, SipdNomenclature $nomenclature): JsonResponse
    {
        $data = $request->validate([
            'is_active' => ['required', 'boolean'],
            'cascade' => ['sometimes', 'boolean'],
        ]);

        $isActive = (bool) $data['is_active'];
        $cascade = (bool) ($data['cascade'] ?? false);

        $nomenclature->update(['is_active' => $isActive]);
        $affectedCount = 1;

        if ($cascade) {
            $descendantsUpdated = SipdNomenclature::query()
                ->where('fiscal_year', $nomenclature->fiscal_year)
                ->where('code', 'like', $nomenclature->code . '.%')
                ->update(['is_active' => $isActive]);
            $affectedCount += $descendantsUpdated;
        }

        return response()->json([
            'success' => true,
            'data' => $nomenclature->fresh(['parent:id,code,name,level'])->loadCount('children'),
            'affected_count' => $affectedCount,
        ]);
    }

    private function isVerifiedOrSampled(string $status): bool
    {
        return in_array($status, ['verified_field', 'verified_doc', 'mismatch', 'needs_clarification'], true);
    }

    /**
     * @return array<int, array{period: string, planned_pct: float, financial_pct: float, physical_pct: float, verified_physical_pct: float}>
     */
    private function buildSCurve(
        ?string $agencyId,
        float $avgPlanned,
        float $overallFinancial,
        float $avgPhysical,
        float $avgVerifiedPhysical,
    ): array {
        $snapshots = SubActivityPeriodSnapshot::query()
            ->when($agencyId !== null, static function ($query) use ($agencyId): void {
                $query->whereHas('subActivity', static fn ($sub) => $sub->where('agency_id', $agencyId));
            })
            ->selectRaw('period, AVG(planned_pct) as planned_pct, AVG(financial_pct) as financial_pct, AVG(physical_pct) as physical_pct, AVG(COALESCE(verified_physical_pct, physical_pct)) as verified_physical_pct')
            ->groupBy('period')
            ->get()
            ->keyBy('period');

        $weights = [
            'Q1' => 0.22,
            'Q2' => 0.52,
            'Q3' => 0.78,
            'Q4' => 1.00,
        ];

        $curve = [];
        foreach ($weights as $period => $factor) {
            $snap = $snapshots->get($period);
            if ($snap !== null) {
                $curve[] = [
                    'period' => $period,
                    'planned_pct' => round((float) $snap->planned_pct, 1),
                    'financial_pct' => round((float) $snap->financial_pct, 1),
                    'physical_pct' => round((float) $snap->physical_pct, 1),
                    'verified_physical_pct' => round((float) $snap->verified_physical_pct, 1),
                ];

                continue;
            }

            $curve[] = [
                'period' => $period,
                'planned_pct' => round(($avgPlanned > 0 ? $avgPlanned : 85.0) * $factor, 1),
                'financial_pct' => round($overallFinancial * $factor, 1),
                'physical_pct' => round($avgPhysical * $factor, 1),
                'verified_physical_pct' => round($avgVerifiedPhysical * $factor, 1),
            ];
        }

        return $curve;
    }
}
