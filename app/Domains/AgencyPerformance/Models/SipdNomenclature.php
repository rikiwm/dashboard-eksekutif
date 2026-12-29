<?php

declare(strict_types=1);

namespace App\Domains\AgencyPerformance\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SipdNomenclature extends Model
{
    use HasUuids;

    protected $fillable = [
        'id',
        'external_id',
        'parent_id',
        'fiscal_year',
        'level',
        'code',
        'urusan_code',
        'bidang_code',
        'name',
        'performance_desc',
        'indicator_name',
        'unit',
        'is_reguler_kabkota',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'external_id' => 'integer',
            'fiscal_year' => 'integer',
            'is_reguler_kabkota' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }
}
