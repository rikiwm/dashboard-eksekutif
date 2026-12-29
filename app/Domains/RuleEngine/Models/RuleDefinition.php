<?php

declare(strict_types=1);

namespace App\Domains\RuleEngine\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RuleDefinition extends Model
{
    use HasUuids;

    protected $fillable = [
        'code',
        'module',
        'name',
        'description',
        'severity',
        'is_active',
        'is_shadow_mode',
        'thresholds',
        'recommendation_template',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_shadow_mode' => 'boolean',
            'thresholds' => 'array',
        ];
    }

    public function findings(): HasMany
    {
        return $this->hasMany(Finding::class);
    }
}
