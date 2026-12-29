<?php

declare(strict_types=1);

namespace App\Domains\Verification\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VerificationCycle extends Model
{
    use HasUuids;

    protected $fillable = [
        'fiscal_year',
        'period',
        'input_deadline',
        'desk_review_deadline',
        'field_visit_deadline',
        'quota_progul',
        'quota_opd_activity',
        'quota_public_service',
        'risk_ratio_pct',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fiscal_year' => 'integer',
            'input_deadline' => 'date',
            'desk_review_deadline' => 'date',
            'field_visit_deadline' => 'date',
            'quota_progul' => 'integer',
            'quota_opd_activity' => 'integer',
            'quota_public_service' => 'integer',
            'risk_ratio_pct' => 'integer',
        ];
    }

    public function fieldVisits(): HasMany
    {
        return $this->hasMany(FieldVisit::class);
    }
}
