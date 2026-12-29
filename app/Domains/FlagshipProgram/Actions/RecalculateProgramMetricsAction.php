<?php

declare(strict_types=1);

namespace App\Domains\FlagshipProgram\Actions;

use App\Domains\FlagshipProgram\Models\FlagshipProgram;
use App\Domains\Ingest\Models\SystemSetting;
use App\Domains\RuleEngine\Models\Finding;

final class RecalculateProgramMetricsAction
{
    public function handle(FlagshipProgram $program): FlagshipProgram
    {
        $plans = $program->actionPlans()->with(['evidences.checks', 'subActivity'])->get();

        $totalWeight = (float) $plans->sum('weight_pct');
        $reportedProgress = 0.0;
        $verifiedProgress = 0.0;

        if ($totalWeight > 0) {
            foreach ($plans as $plan) {
                $ratio = $plan->weight_pct / $totalWeight;
                $reportedProgress += $ratio * $plan->reported_progress_pct;
                $verifiedProgress += $ratio * $plan->verified_progress_pct;
            }
        }

        $weights = SystemSetting::getJson('confidence_weights', [
            'w1_completeness' => 0.30,
            'w2_validity' => 0.30,
            'w3_consistency' => 0.25,
            'w4_freshness' => 0.15,
            'penalty_high_finding' => 8.0,
            'penalty_critical_finding' => 15.0,
        ]);

        // 1. Completeness: % of action plans with at least 1 evidence
        $plansCount = max($plans->count(), 1);
        $plansWithEvidence = $plans->filter(fn ($p) => $p->evidences->isNotEmpty())->count();
        $completenessScore = ($plansWithEvidence / $plansCount) * 100.0;

        // 2. Validity: combine evidence validity & §2d achievement/plan final status weights
        $allEvidences = $plans->flatMap(fn ($p) => $p->evidences);
        $evidenceValidityScore = $allEvidences->isEmpty()
            ? 40.0
            : ($allEvidences->where('verification_status', 'valid')->count() / $allEvidences->count()) * 100.0;

        $achievements = $program->indicators()->with('achievements')->get()->flatMap(fn ($i) => $i->achievements);
        if ($achievements->isNotEmpty()) {
            $achWeightSum = $achievements->sum(function ($ach): float {
                return match ($ach->approval_status) {
                    'verified_field' => 100.0,
                    'verified_doc' => 70.0,
                    'desk_reviewed', 'approved_opd', 'submitted' => 30.0,
                    'needs_clarification' => 20.0,
                    default => 0.0,
                };
            });
            $achTrustScore = $achWeightSum / $achievements->count();
            $validityScore = ($evidenceValidityScore * 0.6) + ($achTrustScore * 0.4);
        } else {
            $validityScore = $evidenceValidityScore;
        }

        // 3. Consistency: 100 - verification gap * 1.5
        $gap = max(0.0, $reportedProgress - $verifiedProgress);
        $consistencyScore = max(0.0, 100.0 - ($gap * 1.5));

        // 4. Freshness: % of plans updated within 14 days
        $freshPlans = $plans->filter(
            fn ($p) => $p->last_reported_at !== null && $p->last_reported_at->gt(now()->subDays(14))
        )->count();
        $freshnessScore = ($freshPlans / $plansCount) * 100.0;

        // Finding penalties
        $openFindings = Finding::query()
            ->where('subject_type', 'flagship_program')
            ->where('subject_id', $program->id)
            ->whereIn('status', ['open', 'escalated'])
            ->get();

        $penalty = ($openFindings->where('severity', 'high')->count() * (float) $weights['penalty_high_finding'])
            + ($openFindings->where('severity', 'critical')->count() * (float) $weights['penalty_critical_finding']);

        $rawConfidence = ((float) $weights['w1_completeness'] * $completenessScore)
            + ((float) $weights['w2_validity'] * $validityScore)
            + ((float) $weights['w3_consistency'] * $consistencyScore)
            + ((float) $weights['w4_freshness'] * $freshnessScore)
            - $penalty;

        $confidenceScore = round(max(0.0, min(100.0, $rawConfidence)), 2);

        $verificationStatus = 'reported';
        if ($plans->contains('verification_status', 'mismatch')) {
            $verificationStatus = 'mismatch';
        } elseif ($plans->contains('verification_status', 'needs_clarification') || $gap > 15.0) {
            $verificationStatus = 'needs_clarification';
        } elseif ($plans->isNotEmpty() && $plans->every(fn ($p) => $p->verification_status === 'verified_field')) {
            $verificationStatus = 'verified_field';
        } elseif ($plans->contains(fn ($p) => in_array($p->verification_status, ['verified_field', 'verified_doc'], true))) {
            $verificationStatus = 'verified_doc';
        }

        $program->update([
            'reported_progress_pct' => round($reportedProgress, 2),
            'verified_progress_pct' => round($verifiedProgress, 2),
            'confidence_score' => $confidenceScore,
            'verification_status' => $verificationStatus,
        ]);

        return $program->fresh();
    }
}
