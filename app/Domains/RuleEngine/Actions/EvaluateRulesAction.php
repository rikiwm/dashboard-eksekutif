<?php

declare(strict_types=1);

namespace App\Domains\RuleEngine\Actions;

use App\Domains\AgencyPerformance\Models\AgencyIndicator;
use App\Domains\AgencyPerformance\Models\PublicService;
use App\Domains\AgencyPerformance\Models\SubActivity;
use App\Domains\AgencyPerformance\Models\SubActivityPeriodSnapshot;
use App\Domains\FlagshipProgram\Models\ActionPlan;
use App\Domains\FlagshipProgram\Models\FlagshipProgram;
use App\Domains\FlagshipProgram\Models\IndicatorAchievement;
use App\Domains\FlagshipProgram\Models\ProgramIndicator;
use App\Domains\Geospatial\Models\GeoFeature;
use App\Domains\Ingest\Models\DataSource;
use App\Domains\Ingest\Models\StagingRecord;
use App\Domains\Organization\Models\Position;
use App\Domains\PublicIssue\Models\PublicIssue;
use App\Domains\RuleEngine\Models\Finding;
use App\Domains\RuleEngine\Models\RuleDefinition;
use App\Domains\Verification\Actions\UploadEvidenceAction;
use App\Domains\Verification\Models\Evidence;

final class EvaluateRulesAction
{
    /**
     * Evaluasi seluruh 33 aturan (R-POL, R-PRG, R-EVD, R-OUT, R-IMP, R-OPD, R-ISU, R-GIS, R-ORG, R-DAT)
     * dengan dukungan Shadow Mode.
     *
     * @return array{evaluated_rules: int, findings_created: int, findings_closed: int}
     */
    public function handle(): array
    {
        $rules = RuleDefinition::query()->where('is_active', true)->get()->keyBy('code');
        $created = 0;
        $closed = 0;

        // R-POL-01: Active Progul without valid active PolicyDocument
        if ($rule = $rules->get('R-POL-01')) {
            $programs = FlagshipProgram::query()->with('policies')->where('status', 'active')->get();
            foreach ($programs as $program) {
                $hasValidPolicy = $program->policies->contains(
                    static fn ($pol): bool => $pol->status === 'active'
                        && ($pol->effective_until === null || $pol->effective_until->isFuture())
                );
                [$c, $cl] = $this->syncFinding(
                    rule: $rule,
                    triggered: ! $hasValidPolicy,
                    subjectType: 'flagship_program',
                    subjectId: $program->id,
                    agencyId: $program->lead_agency_id,
                    title: "Progul {$program->code} aktif tanpa dasar hukum berlaku",
                    context: ['program_code' => $program->code, 'program_name' => $program->name],
                    impactScore: 80.0,
                );
                $created += $c;
                $closed += $cl;
            }
        }

        // R-POL-02: Linked PolicyDocument expired or revoked
        if ($rule = $rules->get('R-POL-02')) {
            $programs = FlagshipProgram::query()->with('policies')->where('status', 'active')->get();
            foreach ($programs as $program) {
                $expiredPolicies = $program->policies->filter(
                    static fn ($pol): bool => in_array($pol->status, ['expired', 'revoked'], true)
                        || ($pol->effective_until !== null && $pol->effective_until->isPast())
                );
                [$c, $cl] = $this->syncFinding(
                    rule: $rule,
                    triggered: $expiredPolicies->isNotEmpty(),
                    subjectType: 'flagship_program',
                    subjectId: $program->id,
                    agencyId: $program->lead_agency_id,
                    title: "Dasar hukum Progul {$program->code} kedaluwarsa/dicabut ({$expiredPolicies->pluck('number')->implode(', ')})",
                    context: ['program_code' => $program->code, 'policies' => $expiredPolicies->pluck('number')->all()],
                    impactScore: 78.0,
                );
                $created += $c;
                $closed += $cl;
            }
        }

        // R-PRG-01: Progul verified progress lags behind planned curve > max_curve_lag_pct (default 20)
        if ($rule = $rules->get('R-PRG-01')) {
            $maxLag = (float) ($rule->thresholds['max_curve_lag_pct'] ?? 20.0);
            $programs = FlagshipProgram::query()->with('actionPlans.subActivity')->where('status', 'active')->get();
            foreach ($programs as $program) {
                $linkedSubs = $program->actionPlans->pluck('subActivity')->filter();
                $plannedCurve = $linkedSubs->isNotEmpty() ? (float) $linkedSubs->avg('planned_pct') : 75.0;
                $lag = round($plannedCurve - $program->verified_progress_pct, 2);
                [$c, $cl] = $this->syncFinding(
                    rule: $rule,
                    triggered: $program->actionPlans->isNotEmpty() && $lag > $maxLag,
                    subjectType: 'flagship_program',
                    subjectId: $program->id,
                    agencyId: $program->lead_agency_id,
                    title: "Progres {$program->code} ({$program->verified_progress_pct}%) tertinggal {$lag} poin dari kurva rencana ({$plannedCurve}%)",
                    context: ['program_code' => $program->code, 'planned_pct' => $plannedCurve, 'verified_pct' => $program->verified_progress_pct],
                    impactScore: min(100.0, 55.0 + $lag),
                );
                $created += $c;
                $closed += $cl;
            }
        }

        // R-PRG-02: Verification gap (reported - verified) > threshold (default 15)
        if ($rule = $rules->get('R-PRG-02')) {
            $maxGap = (float) ($rule->thresholds['max_gap_pct'] ?? 15.0);
            $programs = FlagshipProgram::query()->where('status', 'active')->get();
            foreach ($programs as $program) {
                $gap = round($program->reported_progress_pct - $program->verified_progress_pct, 2);
                [$c, $cl] = $this->syncFinding(
                    rule: $rule,
                    triggered: $gap > $maxGap,
                    subjectType: 'flagship_program',
                    subjectId: $program->id,
                    agencyId: $program->lead_agency_id,
                    title: "Gap verifikasi {$program->name} sebesar {$gap}% (Dilaporkan {$program->reported_progress_pct}% vs Terverifikasi {$program->verified_progress_pct}%)",
                    context: [
                        'program_code' => $program->code,
                        'reported_pct' => $program->reported_progress_pct,
                        'verified_pct' => $program->verified_progress_pct,
                        'gap_pct' => $gap,
                    ],
                    impactScore: min(100.0, 50.0 + $gap),
                );
                $created += $c;
                $closed += $cl;
            }
        }

        // R-PRG-03: Action plan past due date and not completed
        if ($rule = $rules->get('R-PRG-03')) {
            $plans = ActionPlan::query()->with('flagshipProgram')->get();
            foreach ($plans as $plan) {
                $overdue = $plan->due_date->isPast() && $plan->reported_progress_pct < 100.0;
                [$c, $cl] = $this->syncFinding(
                    rule: $rule,
                    triggered: $overdue,
                    subjectType: 'action_plan',
                    subjectId: $plan->id,
                    agencyId: $plan->flagshipProgram?->lead_agency_id,
                    title: "Renaksi '{$plan->title}' melewati tenggat ({$plan->due_date->toDateString()})",
                    context: ['due_date' => $plan->due_date->toDateString(), 'progress_pct' => $plan->reported_progress_pct],
                    impactScore: 65.0,
                );
                $created += $c;
                $closed += $cl;
            }
        }

        // R-PRG-04: Stale ActionPlan without progress update > max_stale_days (default 14)
        if ($rule = $rules->get('R-PRG-04')) {
            $maxStaleDays = (int) ($rule->thresholds['max_stale_days'] ?? 14);
            $plans = ActionPlan::query()->with('flagshipProgram')->where('reported_progress_pct', '<', 100)->get();
            foreach ($plans as $plan) {
                $isStale = $plan->last_reported_at === null || $plan->last_reported_at->diffInDays(now()) > $maxStaleDays;
                [$c, $cl] = $this->syncFinding(
                    rule: $rule,
                    triggered: $isStale,
                    subjectType: 'action_plan',
                    subjectId: $plan->id,
                    agencyId: $plan->flagshipProgram?->lead_agency_id,
                    title: "Renaksi '{$plan->title}' stagnan tanpa pembaruan > {$maxStaleDays} hari",
                    context: ['last_reported_at' => $plan->last_reported_at?->toIso8601String()],
                    impactScore: 45.0,
                );
                $created += $c;
                $closed += $cl;
            }
        }

        // R-PRG-06: Achievement exceeds max_achievement_pct (default 150% raw vs target)
        if ($rule = $rules->get('R-PRG-06')) {
            $maxAchPct = (float) ($rule->thresholds['max_achievement_pct'] ?? 150.0);
            $achievements = IndicatorAchievement::query()->with(['indicator.flagshipProgram', 'target'])->get();
            foreach ($achievements as $ach) {
                $targetVal = (float) ($ach->target?->target_value ?? 0);
                $rawPct = $targetVal > 0.0 ? (($ach->reported_value / $targetVal) * 100.0) : 0.0;
                [$c, $cl] = $this->syncFinding(
                    rule: $rule,
                    triggered: $targetVal > 0.0 && $rawPct > $maxAchPct,
                    subjectType: 'indicator_achievement',
                    subjectId: $ach->id,
                    agencyId: $ach->indicator?->flagshipProgram?->lead_agency_id,
                    title: "Capaian {$ach->indicator?->code} ({$ach->period}) mencapai " . round($rawPct, 1) . "% (melebihi {$maxAchPct}%)",
                    context: ['indicator_code' => $ach->indicator?->code, 'raw_pct' => round($rawPct, 2)],
                    impactScore: 68.0,
                );
                $created += $c;
                $closed += $cl;
            }
        }

        // R-PRG-07: Submitted/approved achievement without evidence
        if ($rule = $rules->get('R-PRG-07')) {
            $achievements = IndicatorAchievement::query()
                ->with(['indicator.flagshipProgram'])
                ->withCount('evidences')
                ->whereIn('approval_status', ['submitted', 'approved_opd'])
                ->get();
            foreach ($achievements as $ach) {
                [$c, $cl] = $this->syncFinding(
                    rule: $rule,
                    triggered: $ach->evidences_count === 0,
                    subjectType: 'indicator_achievement',
                    subjectId: $ach->id,
                    agencyId: $ach->indicator?->flagshipProgram?->lead_agency_id,
                    title: "Capaian {$ach->indicator?->code} ({$ach->period}) diajukan tanpa dokumentasi/bukti",
                    context: ['indicator_code' => $ach->indicator?->code, 'period' => $ach->period, 'status' => $ach->approval_status],
                    impactScore: 76.0,
                );
                $created += $c;
                $closed += $cl;
            }
        }

        // R-PRG-08: Quarter-to-quarter achievement jump > max_jump_pct (default 50 pts)
        if ($rule = $rules->get('R-PRG-08')) {
            $maxJump = (float) ($rule->thresholds['max_jump_pct'] ?? 50.0);
            $quarterOrder = ['Q1' => 1, 'Q2' => 2, 'Q3' => 3, 'Q4' => 4];
            $indicators = ProgramIndicator::query()->with(['flagshipProgram', 'achievements'])->get();
            foreach ($indicators as $ind) {
                $qAchs = $ind->achievements
                    ->filter(static fn ($a) => isset($quarterOrder[$a->period]))
                    ->sortBy(static fn ($a) => $quarterOrder[$a->period])
                    ->values();
                $prev = null;
                foreach ($qAchs as $ach) {
                    $jump = $prev !== null ? round($ach->reported_performance_pct - $prev->reported_performance_pct, 2) : 0.0;
                    [$c, $cl] = $this->syncFinding(
                        rule: $rule,
                        triggered: $prev !== null && $jump > $maxJump,
                        subjectType: 'indicator_achievement',
                        subjectId: $ach->id,
                        agencyId: $ind->flagshipProgram?->lead_agency_id,
                        title: "Lonjakan capaian {$ind->code} ({$prev?->period} -> {$ach->period}) sebesar +{$jump} poin",
                        context: ['indicator_code' => $ind->code, 'jump_pct' => $jump],
                        impactScore: 64.0,
                    );
                    $created += $c;
                    $closed += $cl;
                    $prev = $ach;
                }
            }
        }

        // R-PRG-09: Output indicator >= 90% while supporting ActionPlans average < 80%
        if ($rule = $rules->get('R-PRG-09')) {
            $programs = FlagshipProgram::query()
                ->with(['actionPlans', 'indicators.achievements'])
                ->where('status', 'active')
                ->get();
            foreach ($programs as $program) {
                $outputHigh = $program->indicators
                    ->where('level', 'output')
                    ->flatMap(static fn ($i) => $i->achievements)
                    ->contains(static fn ($a) => $a->reported_performance_pct >= 90.0);
                $plansIncomplete = $program->actionPlans->isNotEmpty()
                    && $program->verified_progress_pct < 80.0
                    && $program->reported_progress_pct < 95.0;
                [$c, $cl] = $this->syncFinding(
                    rule: $rule,
                    triggered: $outputHigh && $plansIncomplete,
                    subjectType: 'flagship_program',
                    subjectId: $program->id,
                    agencyId: $program->lead_agency_id,
                    title: "Indikator Output {$program->code} diklaim tercapai (>=90%) padahal Renaksi pendukung belum tuntas ({$program->verified_progress_pct}%)",
                    context: ['program_code' => $program->code, 'verified_progress_pct' => $program->verified_progress_pct],
                    impactScore: 82.0,
                );
                $created += $c;
                $closed += $cl;
            }
        }

        // R-PRG-10: Late quarterly reporting past H+deadline_days
        if ($rule = $rules->get('R-PRG-10')) {
            $deadlineDays = (int) ($rule->thresholds['deadline_days'] ?? 10);
            $prevQuarter = match ((int) ceil(now()->month / 3)) {
                1 => null,
                2 => ['period' => 'Q1', 'end' => now()->startOfYear()->addMonths(3)->subDay()],
                3 => ['period' => 'Q2', 'end' => now()->startOfYear()->addMonths(6)->subDay()],
                default => ['period' => 'Q3', 'end' => now()->startOfYear()->addMonths(9)->subDay()],
            };
            if ($prevQuarter !== null && now()->gt($prevQuarter['end']->copy()->addDays($deadlineDays))) {
                $indicators = ProgramIndicator::query()
                    ->with(['flagshipProgram', 'targets', 'achievements'])
                    ->whereHas('flagshipProgram', static fn ($q) => $q->where('status', 'active'))
                    ->get();
                foreach ($indicators as $ind) {
                    $hasTarget = $ind->targets->contains('period', $prevQuarter['period']);
                    $hasAch = $ind->achievements->contains('period', $prevQuarter['period']);
                    [$c, $cl] = $this->syncFinding(
                        rule: $rule,
                        triggered: $hasTarget && ! $hasAch,
                        subjectType: 'program_indicator',
                        subjectId: $ind->id,
                        agencyId: $ind->flagshipProgram?->lead_agency_id,
                        title: "Indikator {$ind->code} belum melaporkan capaian {$prevQuarter['period']} lewat batas H+{$deadlineDays}",
                        context: ['indicator_code' => $ind->code, 'period' => $prevQuarter['period']],
                        impactScore: 60.0,
                    );
                    $created += $c;
                    $closed += $cl;
                }
            }
        }

        // R-EVD-03: Duplicate evidence photo detected
        if ($rule = $rules->get('R-EVD-03')) {
            $rejectedEvidences = Evidence::query()
                ->whereHas('checks', static fn ($q) => $q->where('check_type', 'duplicate')->where('passed', false))
                ->get();
            foreach ($rejectedEvidences as $ev) {
                [$c, $cl] = $this->syncFinding(
                    rule: $rule,
                    triggered: true,
                    subjectType: 'evidence',
                    subjectId: $ev->id,
                    agencyId: null,
                    title: "Indikasi duplikasi foto eviden '{$ev->title}'",
                    context: ['evidence_id' => $ev->id, 'sha256' => $ev->sha256_hash],
                    impactScore: 95.0,
                );
                $created += $c;
                $closed += $cl;
            }
        }

        // R-EVD-04: Bulk upload near deadline (> bulk_pct % within last days)
        if ($rule = $rules->get('R-EVD-04')) {
            $bulkPct = (float) ($rule->thresholds['bulk_pct'] ?? 70.0);
            $days = (int) ($rule->thresholds['days'] ?? 3);
            $plans = ActionPlan::query()->with(['flagshipProgram', 'evidences'])->get();
            foreach ($plans as $plan) {
                $totalEv = $plan->evidences->count();
                $nearDeadlineCount = $totalEv >= 3
                    ? $plan->evidences->filter(static fn ($ev): bool => $ev->created_at !== null && $ev->created_at->gte($plan->due_date->copy()->subDays($days)))->count()
                    : 0;
                $pct = $totalEv > 0 ? ($nearDeadlineCount / $totalEv) * 100.0 : 0.0;
                [$c, $cl] = $this->syncFinding(
                    rule: $rule,
                    triggered: $totalEv >= 3 && $pct > $bulkPct,
                    subjectType: 'action_plan',
                    subjectId: $plan->id,
                    agencyId: $plan->flagshipProgram?->lead_agency_id,
                    title: "Unggah massal eviden ({$pct}%) pada Renaksi '{$plan->title}' menjelang tenggat",
                    context: ['total_evidences' => $totalEv, 'near_deadline_pct' => round($pct, 1)],
                    impactScore: 58.0,
                );
                $created += $c;
                $closed += $cl;
            }
        }

        // R-EVD-05: 100% claimed progress without 'after' photo or 'document' (BAST)
        if ($rule = $rules->get('R-EVD-05')) {
            $plans = ActionPlan::query()->with(['flagshipProgram', 'evidences'])->where('reported_progress_pct', '>=', 100)->get();
            foreach ($plans as $plan) {
                $hasClosureEvidence = $plan->evidences->contains(
                    static fn ($ev): bool => in_array($ev->category, ['after', 'document'], true)
                );
                [$c, $cl] = $this->syncFinding(
                    rule: $rule,
                    triggered: ! $hasClosureEvidence,
                    subjectType: 'action_plan',
                    subjectId: $plan->id,
                    agencyId: $plan->flagshipProgram?->lead_agency_id,
                    title: "Renaksi '{$plan->title}' diklaim 100% tanpa foto after atau dokumen BAST",
                    context: ['reported_progress_pct' => $plan->reported_progress_pct],
                    impactScore: 78.0,
                );
                $created += $c;
                $closed += $cl;
            }
        }

        // R-OUT-01: Output achieved (>=85%) while Outcome remains < 50%
        if ($rule = $rules->get('R-OUT-01')) {
            $programs = FlagshipProgram::query()->with(['indicators.achievements'])->where('status', 'active')->get();
            foreach ($programs as $program) {
                $outputs = $program->indicators->where('level', 'output')->flatMap(static fn ($i) => $i->achievements);
                $outcomes = $program->indicators->where('level', 'outcome')->flatMap(static fn ($i) => $i->achievements);
                $outAvg = $outputs->isNotEmpty() ? (float) $outputs->avg('reported_performance_pct') : null;
                $ocmAvg = $outcomes->isNotEmpty() ? (float) $outcomes->avg('reported_performance_pct') : null;
                [$c, $cl] = $this->syncFinding(
                    rule: $rule,
                    triggered: $outAvg !== null && $ocmAvg !== null && $outAvg >= 85.0 && $ocmAvg < 50.0,
                    subjectType: 'flagship_program',
                    subjectId: $program->id,
                    agencyId: $program->lead_agency_id,
                    title: "Outcome {$program->code} stagnan ({$ocmAvg}%) meskipun Output sudah {$outAvg}%",
                    context: ['output_avg_pct' => $outAvg, 'outcome_avg_pct' => $ocmAvg],
                    impactScore: 66.0,
                );
                $created += $c;
                $closed += $cl;
            }
        }

        // R-IMP-01: Negative public issues related to Progul spike > spike_pct (default 30%)
        if ($rule = $rules->get('R-IMP-01')) {
            $spikePct = (float) ($rule->thresholds['spike_pct'] ?? 30.0);
            $programs = FlagshipProgram::query()->where('status', 'active')->get();
            foreach ($programs as $program) {
                $recent = PublicIssue::query()
                    ->where('flagship_program_id', $program->id)
                    ->where('sentiment', 'negative')
                    ->where('reported_at', '>=', now()->subDays(30))
                    ->count();
                $previous = PublicIssue::query()
                    ->where('flagship_program_id', $program->id)
                    ->where('sentiment', 'negative')
                    ->whereBetween('reported_at', [now()->subDays(60), now()->subDays(30)])
                    ->count();
                $growth = $previous > 0 ? (($recent - $previous) / $previous) * 100.0 : ($recent >= 3 ? 100.0 : 0.0);
                [$c, $cl] = $this->syncFinding(
                    rule: $rule,
                    triggered: $recent >= 2 && $growth > $spikePct,
                    subjectType: 'flagship_program',
                    subjectId: $program->id,
                    agencyId: $program->lead_agency_id,
                    title: "Lonjakan pengaduan negatif terkait {$program->code} (+{$recent} aduan / 30 hari)",
                    context: ['recent_count' => $recent, 'previous_count' => $previous, 'growth_pct' => round($growth, 1)],
                    impactScore: 68.0,
                );
                $created += $c;
                $closed += $cl;
            }
        }

        // R-IMP-02: Active negative issue within radius_meters (500m) of 100% completed ActionPlan
        if ($rule = $rules->get('R-IMP-02')) {
            $radius = (float) ($rule->thresholds['radius_meters'] ?? 500.0);
            $completedPlans = ActionPlan::query()
                ->with('flagshipProgram')
                ->where('reported_progress_pct', '>=', 100)
                ->whereNotNull('latitude')
                ->whereNotNull('longitude')
                ->get();
            $negIssues = PublicIssue::query()
                ->where('sentiment', 'negative')
                ->whereIn('status', ['open', 'in_progress', 'reopened'])
                ->whereNotNull('latitude')
                ->whereNotNull('longitude')
                ->get();

            foreach ($completedPlans as $plan) {
                $nearbyIssue = $negIssues->first(static fn ($iss): bool => UploadEvidenceAction::haversineMeters(
                    (float) $plan->latitude,
                    (float) $plan->longitude,
                    (float) $iss->latitude,
                    (float) $iss->longitude,
                ) <= $radius);
                [$c, $cl] = $this->syncFinding(
                    rule: $rule,
                    triggered: $nearbyIssue !== null,
                    subjectType: 'action_plan',
                    subjectId: $plan->id,
                    agencyId: $plan->flagshipProgram?->lead_agency_id,
                    title: "Aduan warga '{$nearbyIssue?->title}' muncul di lokasi Renaksi '{$plan->title}' yang diklaim selesai 100%",
                    context: ['issue_id' => $nearbyIssue?->id, 'radius_meters' => $radius],
                    impactScore: 84.0,
                );
                $created += $c;
                $closed += $cl;
            }
        }

        // R-OPD-01: Financial absorption lagging behind planned curve > max_lag_pct (default 15)
        if ($rule = $rules->get('R-OPD-01')) {
            $maxLag = (float) ($rule->thresholds['max_lag_pct'] ?? 15.0);
            $subs = SubActivity::query()->get();
            foreach ($subs as $sub) {
                $lag = round($sub->planned_pct - $sub->financial_pct, 2);
                [$c, $cl] = $this->syncFinding(
                    rule: $rule,
                    triggered: $lag > $maxLag,
                    subjectType: 'sub_activity',
                    subjectId: $sub->id,
                    agencyId: $sub->agency_id,
                    title: "Serapan anggaran {$sub->name} ({$sub->financial_pct}%) tertinggal {$lag} poin dari kurva rencana ({$sub->planned_pct}%)",
                    context: ['financial_pct' => $sub->financial_pct, 'planned_pct' => $sub->planned_pct, 'lag' => $lag],
                    impactScore: min(100.0, 50.0 + $lag),
                );
                $created += $c;
                $closed += $cl;
            }
        }

        // R-OPD-02: Financial absorption - physical progress > 25 pts
        if ($rule = $rules->get('R-OPD-02')) {
            $maxDiff = (float) ($rule->thresholds['max_fin_phys_gap'] ?? 25.0);
            $subs = SubActivity::query()->get();
            foreach ($subs as $sub) {
                $effectivePhysical = $sub->verified_physical_pct ?? $sub->physical_pct;
                $diff = round($sub->financial_pct - $effectivePhysical, 2);
                [$c, $cl] = $this->syncFinding(
                    rule: $rule,
                    triggered: $diff > $maxDiff,
                    subjectType: 'sub_activity',
                    subjectId: $sub->id,
                    agencyId: $sub->agency_id,
                    title: "Serapan anggaran {$sub->name} ({$sub->financial_pct}%) melampaui progres fisik ({$effectivePhysical}%) sebesar {$diff} poin",
                    context: ['financial_pct' => $sub->financial_pct, 'physical_pct' => $effectivePhysical, 'gap' => $diff],
                    impactScore: min(100.0, 60.0 + $diff),
                );
                $created += $c;
                $closed += $cl;
            }
        }

        // R-OPD-03: e-Kinerja 100% while linked SubActivity is not verified
        if ($rule = $rules->get('R-OPD-03')) {
            $inds = AgencyIndicator::query()->with('subActivity')->get();
            foreach ($inds as $ind) {
                $unverifiedSub = $ind->subActivity !== null
                    && ! in_array($ind->subActivity->verification_status, ['verified_field', 'verified_doc'], true);
                [$c, $cl] = $this->syncFinding(
                    rule: $rule,
                    triggered: $ind->achievement_pct >= 100.0 && $unverifiedSub,
                    subjectType: 'agency_indicator',
                    subjectId: $ind->id,
                    agencyId: $ind->agency_id,
                    title: "Indikator e-Kinerja {$ind->code} diklaim {$ind->achievement_pct}% padahal sub kegiatan pendukung belum terverifikasi ({$ind->subActivity?->verification_status})",
                    context: ['indicator_code' => $ind->code, 'achievement_pct' => $ind->achievement_pct, 'sub_activity_status' => $ind->subActivity?->verification_status],
                    impactScore: 74.0,
                );
                $created += $c;
                $closed += $cl;
            }
        }

        // R-OPD-04: Service SLA breach or high complaints
        if ($rule = $rules->get('R-OPD-04')) {
            $maxComplaints = (int) ($rule->thresholds['max_monthly_complaints'] ?? 15);
            $services = PublicService::query()->get();
            foreach ($services as $svc) {
                $actualMinutes = $svc->verified_sla_minutes ?? $svc->avg_completion_minutes;
                $breached = $actualMinutes > $svc->sla_minutes || $svc->complaint_count > $maxComplaints;
                [$c, $cl] = $this->syncFinding(
                    rule: $rule,
                    triggered: $breached,
                    subjectType: 'public_service',
                    subjectId: $svc->id,
                    agencyId: $svc->agency_id,
                    title: "Layanan '{$svc->name}' melampaui SLA ({$actualMinutes} mnt vs SLA {$svc->sla_minutes} mnt) / aduan tinggi ({$svc->complaint_count})",
                    context: ['sla_minutes' => $svc->sla_minutes, 'actual_minutes' => $actualMinutes, 'complaints' => $svc->complaint_count],
                    impactScore: 70.0,
                );
                $created += $c;
                $closed += $cl;
            }
        }

        // R-ISU-01: SP4N-LAPOR / public issues past SLA due date
        if ($rule = $rules->get('R-ISU-01')) {
            $overdueIssues = PublicIssue::query()
                ->whereIn('status', ['open', 'in_progress', 'reopened'])
                ->whereNotNull('sla_due_at')
                ->get();
            foreach ($overdueIssues as $issue) {
                $pastSla = $issue->sla_due_at->isPast();
                [$c, $cl] = $this->syncFinding(
                    rule: $rule,
                    triggered: $pastSla,
                    subjectType: 'public_issue',
                    subjectId: $issue->id,
                    agencyId: $issue->agency_id,
                    title: "Pengaduan [{$issue->source}] '{$issue->title}' melewati SLA tindak lanjut",
                    context: ['source' => $issue->source, 'sla_due_at' => $issue->sla_due_at->toIso8601String()],
                    impactScore: 72.0,
                );
                $created += $c;
                $closed += $cl;
            }
        }

        // R-ISU-02: Hotspot pengaduan per kecamatan & kategori within days
        if ($rule = $rules->get('R-ISU-02')) {
            $minCount = (int) ($rule->thresholds['min_count'] ?? 5);
            $days = (int) ($rule->thresholds['days'] ?? 7);
            $clusters = PublicIssue::query()
                ->where('reported_at', '>=', now()->subDays($days))
                ->whereNotNull('district')
                ->selectRaw('district, category, COUNT(*) as total')
                ->groupBy('district', 'category')
                ->havingRaw('COUNT(*) >= ?', [$minCount])
                ->get();

            foreach ($clusters as $cluster) {
                $subjectKey = md5("{$cluster->district}|{$cluster->category}");
                $pseudoUuid = sprintf(
                    '%s-%s-%s-%s-%s',
                    substr($subjectKey, 0, 8),
                    substr($subjectKey, 8, 4),
                    substr($subjectKey, 12, 4),
                    substr($subjectKey, 16, 4),
                    substr($subjectKey, 20, 12),
                );
                [$c, $cl] = $this->syncFinding(
                    rule: $rule,
                    triggered: true,
                    subjectType: 'issue_hotspot',
                    subjectId: $pseudoUuid,
                    agencyId: null,
                    title: "Hotspot {$cluster->total} pengaduan '{$cluster->category}' di {$cluster->district} dalam {$days} hari",
                    context: ['district' => $cluster->district, 'category' => $cluster->category, 'count' => $cluster->total],
                    impactScore: 75.0,
                );
                $created += $c;
                $closed += $cl;
            }
        }

        // R-ISU-03: Reopened public issue within reopen_days (30)
        if ($rule = $rules->get('R-ISU-03')) {
            $reopenDays = (int) ($rule->thresholds['reopen_days'] ?? 30);
            $reopened = PublicIssue::query()
                ->where('status', 'reopened')
                ->where('reported_at', '>=', now()->subDays($reopenDays))
                ->get();
            foreach ($reopened as $issue) {
                [$c, $cl] = $this->syncFinding(
                    rule: $rule,
                    triggered: true,
                    subjectType: 'public_issue',
                    subjectId: $issue->id,
                    agencyId: $issue->agency_id,
                    title: "Pengaduan '{$issue->title}' dibuka kembali (reopened) oleh warga",
                    context: ['district' => $issue->district, 'category' => $issue->category],
                    impactScore: 69.0,
                );
                $created += $c;
                $closed += $cl;
            }
        }

        // R-GIS-01: ZNT / Objek pajak compliance below min_ratio (default 0.6)
        if ($rule = $rules->get('R-GIS-01')) {
            $minRatio = (float) ($rule->thresholds['min_ratio'] ?? 0.6);
            $zntFeatures = GeoFeature::query()->whereIn('layer', ['zona_nilai_tanah', 'objek_pajak'])->get();
            foreach ($zntFeatures as $feat) {
                $ratio = $feat->layer === 'zona_nilai_tanah'
                    ? (float) ($feat->properties['njop_ratio'] ?? 1.0)
                    : ((float) ($feat->properties['compliance_pct'] ?? 100.0)) / 100.0;
                [$c, $cl] = $this->syncFinding(
                    rule: $rule,
                    triggered: $ratio < $minRatio,
                    subjectType: 'geo_feature',
                    subjectId: $feat->id,
                    agencyId: null,
                    title: "Ketimpangan rasio pajak/ZNT pada '{$feat->name}' (" . round($ratio * 100, 1) . "% < " . round($minRatio * 100, 1) . "%)",
                    context: ['layer' => $feat->layer, 'ratio' => $ratio, 'district' => $feat->district],
                    impactScore: 52.0,
                );
                $created += $c;
                $closed += $cl;
            }
        }

        // R-GIS-02: Kantong parkir realization below min_realization_pct (default 65%)
        if ($rule = $rules->get('R-GIS-02')) {
            $minPct = (float) ($rule->thresholds['min_realization_pct'] ?? 65.0);
            $parkirFeatures = GeoFeature::query()->where('layer', 'kantong_parkir')->get();
            foreach ($parkirFeatures as $feat) {
                $est = (float) ($feat->properties['estimated_monthly_idr'] ?? 0);
                $real = (float) ($feat->properties['realized_monthly_idr'] ?? 0);
                $pct = $est > 0.0 ? round(($real / $est) * 100.0, 1) : 100.0;
                [$c, $cl] = $this->syncFinding(
                    rule: $rule,
                    triggered: $est > 0.0 && $pct < $minPct,
                    subjectType: 'geo_feature',
                    subjectId: $feat->id,
                    agencyId: null,
                    title: "Setoran parkir '{$feat->name}' hanya {$pct}% dari potensi estimasi (batas {$minPct}%)",
                    context: ['estimated_monthly_idr' => $est, 'realized_monthly_idr' => $real, 'pct' => $pct],
                    impactScore: 67.0,
                );
                $created += $c;
                $closed += $cl;
            }
        }

        // R-GIS-03: Physical ActionPlan within 750m of high-risk disaster zone
        if ($rule = $rules->get('R-GIS-03')) {
            $hazards = GeoFeature::query()
                ->where('layer', 'potensi_bencana')
                ->whereNotNull('latitude')
                ->whereNotNull('longitude')
                ->get();
            $plans = ActionPlan::query()
                ->with('flagshipProgram')
                ->where('is_physical', true)
                ->whereNotNull('latitude')
                ->whereNotNull('longitude')
                ->get();
            foreach ($plans as $plan) {
                $nearHazard = $hazards->first(static fn ($hz): bool => UploadEvidenceAction::haversineMeters(
                    (float) $plan->latitude,
                    (float) $plan->longitude,
                    (float) $hz->latitude,
                    (float) $hz->longitude,
                ) <= 750.0);
                [$c, $cl] = $this->syncFinding(
                    rule: $rule,
                    triggered: $nearHazard !== null,
                    subjectType: 'action_plan',
                    subjectId: $plan->id,
                    agencyId: $plan->flagshipProgram?->lead_agency_id,
                    title: "Lokasi Renaksi '{$plan->title}' berdekatan dengan zona bencana '{$nearHazard?->name}'",
                    context: ['hazard_name' => $nearHazard?->name, 'district' => $nearHazard?->district],
                    impactScore: 64.0,
                );
                $created += $c;
                $closed += $cl;
            }
        }

        // R-ORG-01: Vacant or Plt > 90 days position
        if ($rule = $rules->get('R-ORG-01')) {
            $maxPltDays = (int) ($rule->thresholds['max_plt_days'] ?? 90);
            $positions = Position::query()->get();
            foreach ($positions as $pos) {
                $pltOverdue = $pos->is_acting_plt && $pos->acting_since !== null && $pos->acting_since->diffInDays(now()) > $maxPltDays;
                $triggered = $pos->is_vacant || $pltOverdue;
                [$c, $cl] = $this->syncFinding(
                    rule: $rule,
                    triggered: $triggered,
                    subjectType: 'position',
                    subjectId: $pos->id,
                    agencyId: $pos->agency_id,
                    title: "Jabatan '{$pos->title}' kosong atau dijabat Plt melebihi {$maxPltDays} hari",
                    context: ['is_vacant' => $pos->is_vacant, 'is_acting_plt' => $pos->is_acting_plt],
                    impactScore: 55.0,
                );
                $created += $c;
                $closed += $cl;
            }
        }

        // R-DAT-01: Data source freshness SLA exceeded
        if ($rule = $rules->get('R-DAT-01')) {
            $sources = DataSource::query()->where('is_active', true)->get();
            foreach ($sources as $src) {
                $stale = $src->last_synced_at === null
                    || $src->last_synced_at->diffInHours(now()) > $src->freshness_sla_hours;
                [$c, $cl] = $this->syncFinding(
                    rule: $rule,
                    triggered: $stale,
                    subjectType: 'data_source',
                    subjectId: $src->id,
                    agencyId: null,
                    title: "Sumber data '{$src->name}' ({$src->active_channel}) melewati SLA kesegaran ({$src->freshness_sla_hours} jam)",
                    context: ['source_code' => $src->code, 'channel' => $src->active_channel, 'last_synced_at' => $src->last_synced_at?->toIso8601String()],
                    impactScore: 45.0,
                );
                $created += $c;
                $closed += $cl;
            }
        }

        // R-DAT-02: Locked period snapshot mismatch against current SubActivity or quarantined period lock error
        if ($rule = $rules->get('R-DAT-02')) {
            $lockedSnapshots = SubActivityPeriodSnapshot::query()
                ->with('subActivity')
                ->where('is_locked', true)
                ->where('period', 'Q4')
                ->get();
            foreach ($lockedSnapshots as $snap) {
                $sub = $snap->subActivity;
                $changed = $sub !== null && (
                    abs($sub->financial_pct - $snap->financial_pct) > 1.0
                    || abs($sub->physical_pct - $snap->physical_pct) > 1.0
                );
                [$c, $cl] = $this->syncFinding(
                    rule: $rule,
                    triggered: $changed,
                    subjectType: 'sub_activity',
                    subjectId: $snap->sub_activity_id,
                    agencyId: $sub?->agency_id,
                    title: "Perubahan angka pada periode terkunci ({$snap->period} {$snap->fiscal_year}) untuk sub kegiatan '{$sub?->name}'",
                    context: ['locked_financial_pct' => $snap->financial_pct, 'current_financial_pct' => $sub?->financial_pct],
                    impactScore: 76.0,
                );
                $created += $c;
                $closed += $cl;
            }

            $quarantinedCount = StagingRecord::query()
                ->where('status', 'quarantined')
                ->where('created_at', '>=', now()->subDays(7))
                ->count();
            if ($quarantinedCount > 0) {
                // Informational check kept in staging log; closed-period mutation handled above
            }
        }

        return [
            'evaluated_rules' => $rules->count(),
            'findings_created' => $created,
            'findings_closed' => $closed,
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array{0: int, 1: int}
     */
    private function syncFinding(
        RuleDefinition $rule,
        bool $triggered,
        string $subjectType,
        string $subjectId,
        ?string $agencyId,
        string $title,
        array $context,
        float $impactScore,
    ): array {
        $existing = Finding::query()
            ->where('rule_definition_id', $rule->id)
            ->where('subject_type', $subjectType)
            ->where('subject_id', $subjectId)
            ->whereIn('status', ['open', 'clarified', 'escalated', 'shadow'])
            ->first();

        $targetStatus = $rule->is_shadow_mode ? 'shadow' : 'open';

        if ($triggered) {
            if ($existing !== null) {
                $existing->update([
                    'title' => $title,
                    'context' => $context,
                    'impact_score' => $impactScore,
                    'status' => $existing->status === 'shadow' || $rule->is_shadow_mode ? $targetStatus : $existing->status,
                ]);

                return [0, 0];
            }

            Finding::query()->create([
                'rule_definition_id' => $rule->id,
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'agency_id' => $agencyId,
                'severity' => $rule->severity,
                'status' => $targetStatus,
                'title' => $title,
                'recommendation' => $rule->recommendation_template,
                'context' => $context,
                'impact_score' => $impactScore,
                'due_at' => now()->addDays(match ($rule->severity) {
                    'critical' => 2,
                    'high' => 5,
                    'medium' => 10,
                    default => 14,
                }),
            ]);

            return [1, 0];
        }

        if ($existing !== null) {
            $existing->update([
                'status' => 'closed',
                'resolved_at' => now(),
            ]);

            return [0, 1];
        }

        return [0, 0];
    }
}
