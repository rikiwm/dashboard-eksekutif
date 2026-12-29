<?php

declare(strict_types=1);

namespace App\Domains\Verification\Actions;

use App\Domains\AgencyPerformance\Models\PublicService;
use App\Domains\AgencyPerformance\Models\SubActivity;
use App\Domains\FlagshipProgram\Actions\RecalculateProgramMetricsAction;
use App\Domains\FlagshipProgram\Actions\RecordIndicatorAchievementAction;
use App\Domains\FlagshipProgram\Models\ActionPlan;
use App\Domains\FlagshipProgram\Models\IndicatorAchievement;
use App\Domains\Verification\Models\FieldVisit;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class CompleteFieldVisitAction
{
    public function __construct(
        private readonly RecalculateProgramMetricsAction $recalculateProgramMetrics,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(FieldVisit $visit, array $data, User $verifier): FieldVisit
    {
        return DB::transaction(function () use ($visit, $data, $verifier): FieldVisit {
            $checkinLat = isset($data['checkin_latitude']) ? (float) $data['checkin_latitude'] : null;
            $checkinLng = isset($data['checkin_longitude']) ? (float) $data['checkin_longitude'] : null;
            $geofenceValid = true;

            $statusMap = match ($data['result']) {
                'sesuai' => 'verified_field',
                'sebagian' => 'needs_clarification',
                'tidak_sesuai' => 'mismatch',
                default => 'reported',
            };

            if ($visit->target_type === 'action_plan') {
                $plan = ActionPlan::query()->find($visit->target_id);
                if ($plan !== null) {
                    if ($plan->latitude !== null && $plan->longitude !== null && $checkinLat !== null && $checkinLng !== null) {
                        $dist = UploadEvidenceAction::haversineMeters($plan->latitude, $plan->longitude, $checkinLat, $checkinLng);
                        $geofenceValid = $dist <= 300.0;
                    }

                    $verifiedProgress = isset($data['verified_value'])
                        ? (float) $data['verified_value']
                        : ($data['result'] === 'sesuai' ? $plan->reported_progress_pct : $plan->verified_progress_pct);

                    $plan->update([
                        'verified_progress_pct' => max(0.0, min(100.0, $verifiedProgress)),
                        'verification_status' => $statusMap,
                    ]);

                    $this->recalculateProgramMetrics->handle($plan->flagshipProgram);
                }
            } elseif ($visit->target_type === 'indicator_achievement') {
                $achievement = IndicatorAchievement::query()->with(['indicator', 'target'])->find($visit->target_id);
                if ($achievement !== null) {
                    $verifiedValue = isset($data['verified_value'])
                        ? (float) $data['verified_value']
                        : ($data['result'] === 'sesuai' ? $achievement->reported_value : 0.0);

                    $verifiedPct = RecordIndicatorAchievementAction::computePerformancePct(
                        actual: $verifiedValue,
                        target: $achievement->target->target_value,
                        direction: $achievement->indicator->direction,
                        cap: $achievement->indicator->max_performance_cap ?? 120.0,
                    );

                    $achievement->update([
                        'verified_value' => $verifiedValue,
                        'verified_performance_pct' => $verifiedPct,
                        'approval_status' => $statusMap,
                    ]);
                }
            } elseif ($visit->target_type === 'sub_activity') {
                $sub = SubActivity::query()->find($visit->target_id);
                if ($sub !== null) {
                    $sub->update([
                        'verified_physical_pct' => isset($data['verified_value']) ? (float) $data['verified_value'] : $sub->physical_pct,
                        'verification_status' => $statusMap,
                    ]);
                }
            } elseif ($visit->target_type === 'public_service') {
                $svc = PublicService::query()->find($visit->target_id);
                if ($svc !== null) {
                    $svc->update([
                        'verified_sla_minutes' => isset($data['verified_value']) ? (int) round((float) $data['verified_value']) : $svc->avg_completion_minutes,
                        'verification_status' => $statusMap,
                    ]);
                }
            }

            $visit->update([
                'verifier_user_id' => $verifier->id,
                'visited_at' => now(),
                'checkin_latitude' => $checkinLat,
                'checkin_longitude' => $checkinLng,
                'geofence_valid' => $geofenceValid,
                'checklist_result' => $data['checklist_result'] ?? null,
                'result' => (string) $data['result'],
                'verified_value' => isset($data['verified_value']) ? (float) $data['verified_value'] : null,
                'notes' => $data['notes'] ?? null,
            ]);

            return $visit->fresh(['verifier', 'cycle']);
        });
    }
}
