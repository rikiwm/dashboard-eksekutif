<?php

declare(strict_types=1);

namespace App\Domains\FlagshipProgram\Models;

use App\Domains\AgencyPerformance\Models\SubActivity;
use App\Domains\Organization\Models\Agency;
use App\Domains\Organization\Models\Position;
use App\Domains\Verification\Models\Evidence;
use App\Domains\Verification\Models\FieldVisit;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class ActionPlan extends Model
{
    use HasUuids, LogsActivity, SoftDeletes;

    protected $fillable = [
        'flagship_program_id',
        'program_activation_id',
        'agency_id',
        'pic_position_id',
        'sub_activity_id',
        'title',
        'description',
        'is_physical',
        'location_name',
        'latitude',
        'longitude',
        'weight_pct',
        'start_date',
        'due_date',
        'reported_progress_pct',
        'verified_progress_pct',
        'status',
        'verification_status',
        'last_reported_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_physical' => 'boolean',
            'latitude' => 'float',
            'longitude' => 'float',
            'weight_pct' => 'float',
            'start_date' => 'date',
            'due_date' => 'date',
            'reported_progress_pct' => 'float',
            'verified_progress_pct' => 'float',
            'last_reported_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['reported_progress_pct', 'verified_progress_pct', 'status', 'verification_status', 'weight_pct'])
            ->logOnlyDirty()
            ->useLogName('action_plan');
    }

    public function flagshipProgram(): BelongsTo
    {
        return $this->belongsTo(FlagshipProgram::class);
    }

    public function activation(): BelongsTo
    {
        return $this->belongsTo(ProgramActivation::class, 'program_activation_id');
    }

    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    public function picPosition(): BelongsTo
    {
        return $this->belongsTo(Position::class, 'pic_position_id');
    }

    public function subActivity(): BelongsTo
    {
        return $this->belongsTo(SubActivity::class);
    }

    public function subActivities(): BelongsToMany
    {
        return $this->belongsToMany(SubActivity::class, 'action_plan_sub_activity')
            ->withPivot(['funding_source', 'allocated_budget', 'notes'])
            ->withTimestamps();
    }

    public function evidences(): MorphMany
    {
        return $this->morphMany(Evidence::class, 'evidenceable');
    }

    public function fieldVisits(): MorphMany
    {
        return $this->morphMany(FieldVisit::class, 'target');
    }
}
