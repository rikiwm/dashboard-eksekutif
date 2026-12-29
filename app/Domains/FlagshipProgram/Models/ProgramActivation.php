<?php

declare(strict_types=1);

namespace App\Domains\FlagshipProgram\Models;

use App\Domains\Organization\Models\Agency;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProgramActivation extends Model
{
    use HasUuids, SoftDeletes;

    protected $fillable = [
        'external_uuid',
        'external_id',
        'flagship_program_id',
        'agency_id',
        'code',
        'name',
        'description',
        'sort_order',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'external_id' => 'integer',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function flagshipProgram(): BelongsTo
    {
        return $this->belongsTo(FlagshipProgram::class);
    }

    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    public function agencies(): BelongsToMany
    {
        return $this->belongsToMany(Agency::class, 'agency_program_activation')
            ->withPivot('role')
            ->withTimestamps();
    }

    public function actionPlans(): HasMany
    {
        return $this->hasMany(ActionPlan::class, 'program_activation_id');
    }
}
