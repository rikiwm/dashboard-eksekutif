<?php

declare(strict_types=1);

namespace App\Domains\AgencyPerformance\Models;

use App\Domains\Organization\Models\Agency;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgencyIndicator extends Model
{
    use HasUuids;

    protected $fillable = [
        'agency_id',
        'sub_activity_id',
        'fiscal_year',
        'code',
        'name',
        'unit',
        'target_value',
        'realized_value',
        'achievement_pct',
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
            'target_value' => 'float',
            'realized_value' => 'float',
            'achievement_pct' => 'float',
        ];
    }

    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    public function subActivity(): BelongsTo
    {
        return $this->belongsTo(SubActivity::class);
    }
}
