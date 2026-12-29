<?php

declare(strict_types=1);

namespace App\Domains\FlagshipProgram\Actions;

use App\Domains\FlagshipProgram\Models\IndicatorAchievement;
use App\Domains\FlagshipProgram\Models\IndicatorTarget;
use App\Domains\FlagshipProgram\Models\ProgramIndicator;
use App\Domains\RuleEngine\Models\Finding;
use App\Domains\RuleEngine\Models\RuleDefinition;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class ReviseIndicatorTargetAction
{
    public function handle(
        ProgramIndicator $indicator,
        int $fiscalYear,
        string $period,
        float $newTargetValue,
        string $revisionReason,
        User $approver,
    ): IndicatorTarget {
        return DB::transaction(function () use (
            $indicator,
            $fiscalYear,
            $period,
            $newTargetValue,
            $revisionReason,
            $approver
        ): IndicatorTarget {
            $latestVersion = (int) IndicatorTarget::query()
                ->where('program_indicator_id', $indicator->id)
                ->where('fiscal_year', $fiscalYear)
                ->where('period', $period)
                ->max('version');

            $newTarget = IndicatorTarget::query()->create([
                'program_indicator_id' => $indicator->id,
                'fiscal_year' => $fiscalYear,
                'version' => $latestVersion + 1,
                'period' => $period,
                'target_value' => $newTargetValue,
                'is_locked' => true,
                'approved_by' => $approver->id,
                'approved_at' => now(),
                'revision_reason' => $revisionReason,
            ]);

            // Flag R-PRG-05 if an achievement was already reported for this period OR revised in last month of quarter
            $existingAchievement = IndicatorAchievement::query()
                ->where('program_indicator_id', $indicator->id)
                ->where('fiscal_year', $fiscalYear)
                ->where('period', $period)
                ->exists();

            $lastMonthOfPeriod = match ($period) {
                'Q1' => 3,
                'Q2' => 6,
                'Q3' => 9,
                'Q4', 'ANNUAL' => 12,
                default => null,
            };
            $inLastMonthOfQuarter = $fiscalYear === now()->year && $lastMonthOfPeriod !== null && now()->month === $lastMonthOfPeriod;

            if (($existingAchievement || $inLastMonthOfQuarter) && $latestVersion >= 1) {
                $rule = RuleDefinition::query()->where('code', 'R-PRG-05')->where('is_active', true)->first();
                if ($rule !== null) {
                    $triggerDetail = $existingAchievement
                        ? 'setelah capaian diinput'
                        : 'pada bulan terakhir triwulan';
                    Finding::query()->firstOrCreate(
                        [
                            'rule_definition_id' => $rule->id,
                            'subject_type' => 'flagship_program',
                            'subject_id' => $indicator->flagship_program_id,
                            'status' => 'open',
                        ],
                        [
                            'agency_id' => $indicator->flagshipProgram->lead_agency_id,
                            'severity' => $rule->severity,
                            'title' => "Revisi target {$indicator->code} ({$period}) dilakukan {$triggerDetail}",
                            'recommendation' => $rule->recommendation_template,
                            'context' => [
                                'indicator_code' => $indicator->code,
                                'period' => $period,
                                'new_version' => $newTarget->version,
                                'revision_reason' => $revisionReason,
                                'in_last_month_of_quarter' => $inLastMonthOfQuarter,
                            ],
                            'impact_score' => 75.0,
                            'due_at' => now()->addDays(7),
                        ]
                    );
                }
            }

            return $newTarget;
        });
    }
}
