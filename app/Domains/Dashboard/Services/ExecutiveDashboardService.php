<?php

declare(strict_types=1);

namespace App\Domains\Dashboard\Services;

use App\Domains\AgencyPerformance\Models\PublicService;
use App\Domains\AgencyPerformance\Models\SubActivity;
use App\Domains\FlagshipProgram\Models\ActionPlan;
use App\Domains\FlagshipProgram\Models\FlagshipProgram;
use App\Domains\Geospatial\Models\GeoFeature;
use App\Domains\Ingest\Models\DataSource;
use App\Domains\Organization\Models\Agency;
use App\Domains\PublicIssue\Models\PublicIssue;
use App\Domains\RuleEngine\Models\Finding;
use App\Domains\Verification\Models\FieldVisit;
use Illuminate\Support\Facades\Cache;

final class ExecutiveDashboardService
{
    /**
     * @return array<string, mixed>
     */
    public function summary(int $fiscalYear, bool $forceRefresh = false): array
    {
        $cacheKey = "ewk:dashboard:summary:v2:{$fiscalYear}";
        if ($forceRefresh) {
            Cache::forget($cacheKey);
        }

        return Cache::remember($cacheKey, 60, fn (): array => $this->computeSummary($fiscalYear));
    }

    /**
     * @return array<string, mixed>
     */
    private function computeSummary(int $fiscalYear): array
    {
        $programs = FlagshipProgram::query()
            ->with(['leadAgency:id,code,name,short_name', 'picPosition.activeOfficial:id,position_id,name'])
            ->where('fiscal_year', $fiscalYear)
            ->orderBy('sort_order')
            ->orderByDesc('budget_ceiling')
            ->get();

        $activePrograms = $programs->where('status', 'active');
        $avgReported = $activePrograms->isNotEmpty() ? round((float) $activePrograms->avg('reported_progress_pct'), 2) : 0.0;
        $avgVerified = $activePrograms->isNotEmpty() ? round((float) $activePrograms->avg('verified_progress_pct'), 2) : 0.0;
        $avgConfidence = $activePrograms->isNotEmpty() ? round((float) $activePrograms->avg('confidence_score'), 2) : 0.0;

        $totalBudget = (float) SubActivity::query()->sum('budget_ceiling');
        $totalRealized = (float) SubActivity::query()->sum('budget_realized');
        $apbdAbsorptionPct = $totalBudget > 0 ? round(($totalRealized / $totalBudget) * 100.0, 2) : 0.0;

        $openFindings = Finding::query()
            ->with(['ruleDefinition:id,code,name,module', 'agency:id,short_name'])
            ->whereIn('status', ['open', 'escalated'])
            ->orderByDesc('impact_score')
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();

        $findingsBySeverity = Finding::query()
            ->whereIn('status', ['open', 'escalated'])
            ->selectRaw('severity, count(*) as total')
            ->groupBy('severity')
            ->pluck('total', 'severity');

        $agencies = Agency::query()
            ->with(['subActivities', 'publicServices'])
            ->withCount(['flagshipPrograms'])
            ->where('is_active', true)
            ->get()
            ->filter(static fn (Agency $a): bool => $a->subActivities->isNotEmpty() || $a->publicServices->isNotEmpty() || $a->flagship_programs_count > 0)
            ->map(function (Agency $agency): array {
                $ceiling = (float) $agency->subActivities->sum('budget_ceiling');
                $realized = (float) $agency->subActivities->sum('budget_realized');
                $finPct = $ceiling > 0 ? round(($realized / $ceiling) * 100, 2) : 0.0;
                $physPct = $agency->subActivities->isNotEmpty() ? round((float) $agency->subActivities->avg('physical_pct'), 2) : 0.0;
                $verifiedPhys = $agency->subActivities->whereNotNull('verified_physical_pct');
                $verPhysPct = $verifiedPhys->isNotEmpty() ? round((float) $verifiedPhys->avg('verified_physical_pct'), 2) : null;

                return [
                    'id' => $agency->id,
                    'code' => $agency->code,
                    'name' => $agency->name,
                    'short_name' => $agency->short_name,
                    'progul_count' => $agency->flagship_programs_count,
                    'budget_ceiling' => $ceiling,
                    'budget_realized' => $realized,
                    'financial_pct' => $finPct,
                    'physical_pct' => $physPct,
                    'verified_physical_pct' => $verPhysPct,
                    'services_count' => $agency->publicServices->count(),
                ];
            })
            ->sortByDesc('financial_pct')
            ->values();

        $issuesBySource = PublicIssue::query()
            ->selectRaw('source, count(*) as total')
            ->groupBy('source')
            ->pluck('total', 'source');

        $issuesByStatus = PublicIssue::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $padFeatures = GeoFeature::query()->where('layer', 'potensi_pad')->get();
        $padSummary = $padFeatures->map(static fn (GeoFeature $f): array => [
            'id' => $f->id,
            'name' => $f->name,
            'district' => $f->district,
            'potential_idr' => (float) ($f->properties['potential_idr'] ?? 0),
            'realized_idr' => (float) ($f->properties['realized_idr'] ?? 0),
            'latitude' => $f->latitude,
            'longitude' => $f->longitude,
        ])->values();

        $dataSources = DataSource::query()
            ->orderBy('name')
            ->get()
            ->map(static function (DataSource $src): array {
                $isStale = $src->last_synced_at === null
                    || $src->last_synced_at->diffInHours(now()) > $src->freshness_sla_hours;

                return [
                    'id' => $src->id,
                    'code' => $src->code,
                    'name' => $src->name,
                    'module' => $src->module,
                    'active_channel' => $src->active_channel,
                    'freshness_sla_hours' => $src->freshness_sla_hours,
                    'last_synced_at' => $src->last_synced_at?->toIso8601String(),
                    'is_stale' => $isStale,
                ];
            });

        $visitStats = [
            'total' => FieldVisit::query()->count(),
            'completed' => FieldVisit::query()->where('result', '!=', 'pending')->count(),
            'sesuai' => FieldVisit::query()->where('result', 'sesuai')->count(),
            'sebagian' => FieldVisit::query()->where('result', 'sebagian')->count(),
            'tidak_sesuai' => FieldVisit::query()->where('result', 'tidak_sesuai')->count(),
            'dynamic_count' => FieldVisit::query()->where('visit_mode', 'dynamic')->count(),
        ];

        $mapPoints = collect()
            ->merge(
                ActionPlan::query()
                    ->with('flagshipProgram:id,code')
                    ->whereNotNull('latitude')
                    ->whereNotNull('longitude')
                    ->limit(15)
                    ->get()
                    ->map(static fn (ActionPlan $p): array => [
                        'kind' => 'progul',
                        'label' => ($p->flagshipProgram?->code ?? 'PROGUL') . ' — ' . $p->title,
                        'lat' => (float) $p->latitude,
                        'lng' => (float) $p->longitude,
                    ])
            )
            ->merge(
                $padFeatures->whereNotNull('latitude')->whereNotNull('longitude')->map(static fn (GeoFeature $f): array => [
                    'kind' => 'pad',
                    'label' => $f->name,
                    'lat' => (float) $f->latitude,
                    'lng' => (float) $f->longitude,
                ])
            )
            ->merge(
                PublicIssue::query()
                    ->whereNotNull('latitude')
                    ->whereNotNull('longitude')
                    ->latest('reported_at')
                    ->limit(10)
                    ->get()
                    ->map(static fn (PublicIssue $i): array => [
                        'kind' => 'issue',
                        'label' => $i->title,
                        'lat' => (float) $i->latitude,
                        'lng' => (float) $i->longitude,
                    ])
            )
            ->values();

        return [
            'fiscal_year' => $fiscalYear,
            'city_kpis' => [
                'total_progul' => $programs->count(),
                'active_progul' => $activePrograms->count(),
                'avg_reported_progress_pct' => $avgReported,
                'avg_verified_progress_pct' => $avgVerified,
                'verification_gap_pct' => round($avgReported - $avgVerified, 2),
                'apbd_budget_ceiling' => $totalBudget,
                'apbd_budget_realized' => $totalRealized,
                'apbd_absorption_pct' => $apbdAbsorptionPct,
                'city_confidence_score' => $avgConfidence,
                'open_findings_critical' => (int) ($findingsBySeverity['critical'] ?? 0),
                'open_findings_high' => (int) ($findingsBySeverity['high'] ?? 0),
                'open_findings_total' => (int) $findingsBySeverity->sum(),
                'services_total' => PublicService::query()->count(),
            ],
            'progul_comparison' => $programs->map(static fn (FlagshipProgram $p): array => [
                'id' => $p->id,
                'code' => $p->code,
                'name' => $p->name,
                'agency' => $p->leadAgency?->short_name,
                'status' => $p->status,
                'reported_progress_pct' => $p->reported_progress_pct,
                'verified_progress_pct' => $p->verified_progress_pct,
                'verification_gap_pct' => round($p->reported_progress_pct - $p->verified_progress_pct, 2),
                'confidence_score' => $p->confidence_score,
                'verification_status' => $p->verification_status,
                'budget_ceiling' => $p->budget_ceiling,
            ])->values()->all(),
            'attention_findings' => $openFindings->map(static fn (Finding $f): array => [
                'id' => $f->id,
                'rule_code' => $f->ruleDefinition?->code,
                'module' => $f->ruleDefinition?->module,
                'agency' => $f->agency?->short_name,
                'severity' => $f->severity,
                'status' => $f->status,
                'title' => $f->title,
                'recommendation' => $f->recommendation,
                'impact_score' => $f->impact_score,
                'due_at' => $f->due_at?->toIso8601String(),
            ])->values()->all(),
            'agency_ranking' => $agencies->values()->all(),
            'public_issues_summary' => [
                'by_source' => [
                    'sp4n_lapor' => (int) ($issuesBySource['sp4n_lapor'] ?? 0),
                    'social_media' => (int) ($issuesBySource['social_media'] ?? 0),
                    'opd_channel' => (int) ($issuesBySource['opd_channel'] ?? 0),
                ],
                'by_status' => [
                    'open' => (int) ($issuesByStatus['open'] ?? 0),
                    'in_progress' => (int) ($issuesByStatus['in_progress'] ?? 0),
                    'resolved' => (int) ($issuesByStatus['resolved'] ?? 0),
                    'reopened' => (int) ($issuesByStatus['reopened'] ?? 0),
                ],
            ],
            'gis_pad_summary' => $padSummary->values()->all(),
            'map_points' => $mapPoints->values()->all(),
            'field_visit_stats' => $visitStats,
            'data_freshness' => $dataSources->values()->all(),
            'generated_at' => now()->toIso8601String(),
        ];
    }
}
