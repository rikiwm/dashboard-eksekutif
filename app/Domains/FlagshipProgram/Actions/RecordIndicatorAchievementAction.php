<?php

declare(strict_types=1);

namespace App\Domains\FlagshipProgram\Actions;

use App\Domains\FlagshipProgram\Models\IndicatorAchievement;
use App\Domains\FlagshipProgram\Models\IndicatorTarget;
use App\Domains\FlagshipProgram\Models\ProgramIndicator;
use App\Models\User;

final class RecordIndicatorAchievementAction
{
    /**
     * @param  array<string, mixed>|null  $surveyMetadata
     */
    public function handle(
        ProgramIndicator $indicator,
        IndicatorTarget $target,
        float $reportedValue,
        User $submitter,
        ?array $surveyMetadata = null,
        ?string $notes = null,
        string $approvalStatus = 'submitted',
    ): IndicatorAchievement {
        $performancePct = self::computePerformancePct(
            actual: $reportedValue,
            target: $target->target_value,
            direction: $indicator->direction,
            cap: $indicator->max_performance_cap ?? 120.0,
        );

        return IndicatorAchievement::query()->updateOrCreate(
            [
                'program_indicator_id' => $indicator->id,
                'fiscal_year' => $target->fiscal_year,
                'period' => $target->period,
            ],
            [
                'indicator_target_id' => $target->id,
                'reported_value' => $reportedValue,
                'reported_performance_pct' => $performancePct,
                'survey_metadata' => $surveyMetadata,
                'approval_status' => $approvalStatus,
                'input_channel' => 'manual',
                'submitted_by' => $submitter->id,
                'notes' => $notes,
            ]
        );
    }

    public static function computePerformancePct(
        float $actual,
        float $target,
        string $direction,
        float $cap = 120.0,
    ): float {
        if ($target == 0.0) {
            return $actual > 0 ? $cap : 0.0;
        }

        $raw = $direction === 'lower_better'
            ? (2.0 - ($actual / $target)) * 100.0
            : ($actual / $target) * 100.0;

        return round(max(0.0, min($cap, $raw)), 2);
    }
}
