<?php

declare(strict_types=1);

namespace App\Domains\Organization\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Position extends Model
{
    use HasUuids;

    protected $fillable = [
        'agency_id',
        'code',
        'title',
        'echelon',
        'is_vacant',
        'is_acting_plt',
        'acting_since',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_vacant' => 'boolean',
            'is_acting_plt' => 'boolean',
            'acting_since' => 'date',
        ];
    }

    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    public function activeOfficial(): HasOne
    {
        return $this->hasOne(Official::class)->where('is_active', true);
    }
}
