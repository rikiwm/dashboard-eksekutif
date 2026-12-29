<?php

declare(strict_types=1);

namespace App\Domains\AgencyPerformance\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubActivityPeriodSnapshot extends Model
{
    use HasUuids;

    protected $fillable = [
        'sub_activity_id',
        'fiscal_year',
        'period',
        'planned_pct',
        'financial_pct',
        'physical_pct',
        'verified_physical_pct',
        'is_locked',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fiscal_year' => 'integer',
            'planned_pct' => 'float',
            'financial_pct' => 'float',
            'physical_pct' => 'float',
            'verified_physical_pct' => 'float',
            'is_locked' => 'boolean',
        ];
    }

    public function subActivity(): BelongsTo
    {
        return $this->belongsTo(SubActivity::class);
    }
}
