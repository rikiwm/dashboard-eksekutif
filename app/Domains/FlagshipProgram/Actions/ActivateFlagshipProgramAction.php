<?php

declare(strict_types=1);

namespace App\Domains\FlagshipProgram\Actions;

use App\Domains\FlagshipProgram\Models\FlagshipProgram;
use App\Domains\FlagshipProgram\Models\IndicatorTarget;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ActivateFlagshipProgramAction
{
    /**
     * @var array<string, array<int, string>>
     */
    private const ALLOWED_TRANSITIONS = [
        'draft' => ['submitted', 'active'],
        'submitted' => ['draft', 'active'],
        'active' => ['suspended', 'completed'],
        'suspended' => ['active'],
        'completed' => [],
    ];

    public function handle(FlagshipProgram $program, string $targetStatus, User $actor, ?string $note = null): FlagshipProgram
    {
        $allowed = self::ALLOWED_TRANSITIONS[$program->status] ?? [];
        if (! in_array($targetStatus, $allowed, true)) {
            throw ValidationException::withMessages([
                'status' => "Transisi status dari '{$program->status}' ke '{$targetStatus}' tidak diizinkan.",
            ]);
        }

        if (in_array($targetStatus, ['active', 'suspended', 'completed'], true) && ! $actor->can('progul.activate')) {
            throw ValidationException::withMessages([
                'status' => 'Anda tidak memiliki izin progul.activate untuk mengubah status aktivasi Progul.',
            ]);
        }

        return DB::transaction(function () use ($program, $targetStatus, $actor, $note): FlagshipProgram {
            $payload = [
                'status' => $targetStatus,
                'activation_note' => $note,
            ];

            if ($targetStatus === 'active' && $program->activated_at === null) {
                $payload['activated_at'] = now();
                $payload['activated_by'] = $actor->id;

                // Lock v1 baseline targets upon activation
                IndicatorTarget::query()
                    ->whereIn('program_indicator_id', $program->indicators()->pluck('id'))
                    ->where('fiscal_year', $program->fiscal_year)
                    ->where('is_locked', false)
                    ->update([
                        'is_locked' => true,
                        'approved_by' => $actor->id,
                        'approved_at' => now(),
                    ]);
            }

            $program->update($payload);

            return $program->fresh(['leadAgency', 'picPosition.activeOfficial', 'policies', 'activator']);
        });
    }
}
