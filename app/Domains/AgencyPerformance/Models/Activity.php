<?php

declare(strict_types=1);

namespace App\Domains\AgencyPerformance\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Activity extends Model
{
    use HasUuids;

    protected $fillable = [
        'sipd_nomenclature_id',
        'agency_program_id',
        'code',
        'name',
        'budget_ceiling',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'budget_ceiling' => 'float',
        ];
    }

    public function nomenclature(): BelongsTo
    {
        return $this->belongsTo(SipdNomenclature::class, 'sipd_nomenclature_id');
    }

    public function agencyProgram(): BelongsTo
    {
        return $this->belongsTo(AgencyProgram::class);
    }

    public function subActivities(): HasMany
    {
        return $this->hasMany(SubActivity::class);
    }
}
