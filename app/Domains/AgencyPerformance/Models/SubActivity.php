<?php

declare(strict_types=1);

namespace App\Domains\AgencyPerformance\Models;

use App\Domains\FlagshipProgram\Models\ActionPlan;
use App\Domains\Organization\Models\Agency;
use App\Domains\Verification\Models\FieldVisit;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class SubActivity extends Model
{
    use HasUuids;

    protected $fillable = [
        'sipd_nomenclature_id',
        'activity_id',
        'agency_id',
        'code',
        'name',
        'budget_ceiling',
        'budget_realized',
        'financial_pct',
        'physical_pct',
        'verified_physical_pct',
        'planned_pct',
        'verification_status',
        'input_channel',
        'external_ref',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'budget_ceiling' => 'float',
            'budget_realized' => 'float',
            'financial_pct' => 'float',
            'physical_pct' => 'float',
            'verified_physical_pct' => 'float',
            'planned_pct' => 'float',
        ];
    }

    public function nomenclature(): BelongsTo
    {
        return $this->belongsTo(SipdNomenclature::class, 'sipd_nomenclature_id');
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    public function linkedActionPlans(): HasMany
    {
        return $this->hasMany(ActionPlan::class, 'sub_activity_id');
    }

    public function taggedActionPlans(): BelongsToMany
    {
        return $this->belongsToMany(ActionPlan::class, 'action_plan_sub_activity')
            ->withPivot(['funding_source', 'allocated_budget', 'notes'])
            ->withTimestamps();
    }

    public function fieldVisits(): MorphMany
    {
        return $this->morphMany(FieldVisit::class, 'target');
    }
}
