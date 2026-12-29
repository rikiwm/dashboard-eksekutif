<?php

declare(strict_types=1);

namespace App\Domains\FlagshipProgram\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProgramIndicator extends Model
{
    use HasUuids, SoftDeletes;

    protected $fillable = [
        'flagship_program_id',
        'level',
        'code',
        'name',
        'operational_definition',
        'unit',
        'direction',
        'aggregation_method',
        'measurement_method',
        'max_performance_cap',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'max_performance_cap' => 'float',
        ];
    }

    public function flagshipProgram(): BelongsTo
    {
        return $this->belongsTo(FlagshipProgram::class);
    }

    public function targets(): HasMany
    {
        return $this->hasMany(IndicatorTarget::class);
    }

    public function achievements(): HasMany
    {
        return $this->hasMany(IndicatorAchievement::class);
    }
}
