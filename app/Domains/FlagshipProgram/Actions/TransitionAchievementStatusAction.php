<?php

declare(strict_types=1);

namespace App\Domains\FlagshipProgram\Actions;

use App\Domains\FlagshipProgram\Models\IndicatorAchievement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class TransitionAchievementStatusAction
{
    /**
     * State machine §2d: Draft -> Diajukan -> Disetujui OPD -> Desk Review -> Lolos Desk / Klarifikasi / Verifikasi Lapangan.
     *
     * @var array<string, array<int, string>>
     */
    private const array ALLOWED_TRANSITIONS = [
        'draft' => ['submitted'],
        'submitted' => ['draft', 'approved_opd'],
        'approved_opd' => ['desk_reviewed', 'needs_clarification', 'verified_doc', 'approved_opd'],
        'needs_clarification' => ['submitted', 'desk_reviewed'],
        'desk_reviewed' => ['verified_doc', 'needs_clarification', 'verified_field', 'mismatch'],
        'verified_doc' => ['verified_field', 'mismatch'],
        'verified_field' => [],
        'mismatch' => ['submitted', 'needs_clarification'],
    ];

    public function __construct(
        private readonly RecalculateProgramMetricsAction $recalculate,
    ) {}

    public function handle(
        IndicatorAchievement $achievement,
        string $targetStatus,
        User $actor,
        ?string $note = null,
    ): IndicatorAchievement {
        $current = $achievement->approval_status;
        $allowed = self::ALLOWED_TRANSITIONS[$current] ?? [];

        if (! in_array($targetStatus, $allowed, true)) {
            throw ValidationException::withMessages([
                'status' => "Transisi status capaian dari '{$current}' ke '{$targetStatus}' tidak diizinkan.",
            ]);
        }

        if ($targetStatus === 'submitted' && ! $actor->can('achievement.submit')) {
            throw ValidationException::withMessages([
                'status' => 'Anda tidak memiliki izin achievement.submit untuk mengajukan capaian.',
            ]);
        }

        if (in_array($targetStatus, ['approved_opd'], true) || ($current === 'submitted' && $targetStatus === 'draft')) {
            if (! $actor->can('achievement.approve_opd')) {
                throw ValidationException::withMessages([
                    'status' => 'Hanya Kepala OPD yang berwenang menyetujui atau mengembalikan capaian OPD.',
                ]);
            }
        }

        if (in_array($targetStatus, ['desk_reviewed', 'needs_clarification', 'verified_doc', 'verified_field', 'mismatch'], true)) {
            if (! $actor->can('evidence.review') && ! $actor->can('verification.conduct')) {
                throw ValidationException::withMessages([
                    'status' => 'Hanya Tim Verifikasi Khusus yang dapat melakukan desk review atau verifikasi capaian.',
                ]);
            }
        }

        return DB::transaction(function () use ($achievement, $targetStatus, $actor, $note): IndicatorAchievement {
            $payload = [
                'approval_status' => $targetStatus,
            ];

            if ($targetStatus === 'approved_opd') {
                $payload['approved_by_opd'] = $actor->id;
                $payload['approved_opd_at'] = now();
            }

            if (in_array($targetStatus, ['verified_doc', 'verified_field'], true) && $achievement->verified_value === null) {
                $payload['verified_value'] = $achievement->reported_value;
                $payload['verified_performance_pct'] = $achievement->reported_performance_pct;
            }

            if ($note !== null && trim($note) !== '') {
                $existingNotes = trim((string) ($achievement->notes ?? ''));
                $prefix = "[{$targetStatus} - {$actor->name}]: " . trim($note);
                $payload['notes'] = $existingNotes !== '' ? "{$existingNotes}\n{$prefix}" : $prefix;
            }

            $achievement->update($payload);

            $program = $achievement->indicator?->flagshipProgram;
            if ($program !== null) {
                $this->recalculate->handle($program);
            }

            return $achievement->fresh(['target', 'submitter:id,name', 'evidences.checks', 'evidences.media']);
        });
    }
}
