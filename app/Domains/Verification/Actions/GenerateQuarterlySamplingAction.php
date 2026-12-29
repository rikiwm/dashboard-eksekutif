<?php

declare(strict_types=1);

namespace App\Domains\Verification\Actions;

use App\Domains\AgencyPerformance\Models\PublicService;
use App\Domains\AgencyPerformance\Models\SubActivity;
use App\Domains\FlagshipProgram\Models\ActionPlan;
use App\Domains\Verification\Models\FieldVisit;
use App\Domains\Verification\Models\VerificationCycle;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class GenerateQuarterlySamplingAction
{
    /**
     * @return Collection<int, FieldVisit>
     */
    public function handle(VerificationCycle $cycle, ?int $defaultVerifierUserId = null): Collection
    {
        return DB::transaction(function () use ($cycle, $defaultVerifierUserId): Collection {
            $created = collect();
            $riskRatio = $cycle->risk_ratio_pct / 100.0;

            // 1. Progul Action Plans
            $progulCandidates = ActionPlan::query()
                ->with('flagshipProgram')
                ->whereHas('flagshipProgram', fn ($q) => $q->where('fiscal_year', $cycle->fiscal_year)->where('status', 'active'))
                ->get()
                ->map(function (ActionPlan $plan): array {
                    $gap = max(0.0, $plan->reported_progress_pct - $plan->verified_progress_pct);
                    $budgetFactor = min(30.0, ($plan->flagshipProgram->budget_ceiling / 1_000_000_000) * 5.0);
                    $statusPenalty = match ($plan->verification_status) {
                        'mismatch' => 35.0,
                        'needs_clarification' => 25.0,
                        'reported' => 15.0,
                        default => 0.0,
                    };

                    return [
                        'target_type' => 'action_plan',
                        'target_id' => $plan->id,
                        'risk_score' => round(min(100.0, $gap + $budgetFactor + $statusPenalty), 2),
                    ];
                });

            $created = $created->merge($this->pickAndCreate($cycle, $progulCandidates, $cycle->quota_progul, $riskRatio, $defaultVerifierUserId));

            // 2. OPD Sub Activities
            $opdCandidates = SubActivity::query()
                ->get()
                ->map(function (SubActivity $sub): array {
                    $finPhysGap = max(0.0, $sub->financial_pct - $sub->physical_pct);
                    $budgetFactor = min(30.0, ($sub->budget_ceiling / 1_000_000_000) * 6.0);

                    return [
                        'target_type' => 'sub_activity',
                        'target_id' => $sub->id,
                        'risk_score' => round(min(100.0, $finPhysGap * 1.5 + $budgetFactor), 2),
                    ];
                });

            $created = $created->merge($this->pickAndCreate($cycle, $opdCandidates, $cycle->quota_opd_activity, $riskRatio, $defaultVerifierUserId));

            // 3. Public Services (uji petik SLA)
            $serviceCandidates = PublicService::query()
                ->get()
                ->map(function (PublicService $svc): array {
                    $slaOverrun = $svc->sla_minutes > 0
                        ? max(0.0, (($svc->avg_completion_minutes - $svc->sla_minutes) / $svc->sla_minutes) * 50.0)
                        : 0.0;
                    $complaintRisk = min(40.0, $svc->complaint_count * 2.5);

                    return [
                        'target_type' => 'public_service',
                        'target_id' => $svc->id,
                        'risk_score' => round(min(100.0, $slaOverrun + $complaintRisk), 2),
                    ];
                });

            $created = $created->merge($this->pickAndCreate($cycle, $serviceCandidates, $cycle->quota_public_service, $riskRatio, $defaultVerifierUserId));

            $cycle->update(['status' => 'field_visit']);

            return $created;
        });
    }

    /**
     * @param  Collection<int, array{target_type: string, target_id: string, risk_score: float}>  $candidates
     * @return Collection<int, FieldVisit>
     */
    private function pickAndCreate(
        VerificationCycle $cycle,
        Collection $candidates,
        int $quota,
        float $riskRatio,
        ?int $defaultVerifierUserId,
    ): Collection {
        if ($quota <= 0 || $candidates->isEmpty()) {
            return collect();
        }

        // Exclude targets already scheduled in this cycle
        $existingIds = FieldVisit::query()
            ->where('verification_cycle_id', $cycle->id)
            ->pluck('target_id')
            ->all();

        $available = $candidates->reject(fn (array $c): bool => in_array($c['target_id'], $existingIds, true))->values();
        if ($available->isEmpty()) {
            return collect();
        }

        $riskCount = (int) round($quota * $riskRatio);
        $randomCount = max(0, $quota - $riskCount);

        $sortedByRisk = $available->sortByDesc('risk_score')->values();
        $riskPicks = $sortedByRisk->take($riskCount)->map(fn (array $item): array => [...$item, 'selection_reason' => 'risk']);
        $remaining = $sortedByRisk->slice($riskCount)->values();
        $randomPicks = $remaining->shuffle()->take($randomCount)->map(fn (array $item): array => [...$item, 'selection_reason' => 'random']);

        $selected = $riskPicks->merge($randomPicks);
        $visits = collect();

        foreach ($selected as $pick) {
            $visits->push(FieldVisit::query()->create([
                'verification_cycle_id' => $cycle->id,
                'visit_mode' => 'quarterly',
                'target_type' => $pick['target_type'],
                'target_id' => $pick['target_id'],
                'verifier_user_id' => $defaultVerifierUserId,
                'selection_reason' => $pick['selection_reason'],
                'risk_score' => $pick['risk_score'],
                'scheduled_date' => $cycle->field_visit_deadline->copy()->subDays(5),
                'result' => 'pending',
            ]));
        }

        return $visits;
    }
}
