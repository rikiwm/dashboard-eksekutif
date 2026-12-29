<?php

declare(strict_types=1);

namespace App\Domains\AgencyPerformance\Models;

use App\Domains\Organization\Models\Agency;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AgencyProgram extends Model
{
    use HasUuids;

    protected $fillable = [
        'sipd_nomenclature_id',
        'agency_id',
        'fiscal_year',
        'code',
        'name',
        'budget_ceiling',
        'input_channel',
        'external_ref',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fiscal_year' => 'integer',
            'budget_ceiling' => 'float',
        ];
    }

    public function nomenclature(): BelongsTo
    {
        return $this->belongsTo(SipdNomenclature::class, 'sipd_nomenclature_id');
    }

    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }
}
