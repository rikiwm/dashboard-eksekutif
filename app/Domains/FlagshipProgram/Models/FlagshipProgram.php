<?php

declare(strict_types=1);

namespace App\Domains\FlagshipProgram\Models;

use App\Domains\Organization\Models\Agency;
use App\Domains\Organization\Models\Position;
use App\Domains\Policy\Models\PolicyDocument;
use App\Domains\PublicIssue\Models\PublicIssue;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class FlagshipProgram extends Model
{
    use HasUuids, LogsActivity, SoftDeletes;

    protected $fillable = [
        'external_uuid',
        'external_id',
        'code',
        'fiscal_year',
        'start_year',
        'end_year',
        'sort_order',
        'name',
        'description',
        'lead_agency_id',
        'pic_position_id',
        'status',
        'budget_ceiling',
        'reported_progress_pct',
        'verified_progress_pct',
        'confidence_score',
        'verification_status',
        'activated_at',
        'activated_by',
        'activation_note',
        'is_public_published',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'external_id' => 'integer',
            'fiscal_year' => 'integer',
            'start_year' => 'integer',
            'end_year' => 'integer',
            'sort_order' => 'integer',
            'budget_ceiling' => 'float',
            'reported_progress_pct' => 'float',
            'verified_progress_pct' => 'float',
            'confidence_score' => 'float',
            'activated_at' => 'datetime',
            'is_public_published' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly([
                'status',
                'reported_progress_pct',
                'verified_progress_pct',
                'confidence_score',
                'verification_status',
                'activated_by',
                'is_public_published',
            ])
            ->logOnlyDirty()
            ->useLogName('progul');
    }

    public function leadAgency(): BelongsTo
    {
        return $this->belongsTo(Agency::class, 'lead_agency_id');
    }

    public function agencies(): BelongsToMany
    {
        return $this->belongsToMany(Agency::class, 'agency_flagship_program')
            ->withPivot('role')
            ->withTimestamps();
    }

    public function picPosition(): BelongsTo
    {
        return $this->belongsTo(Position::class, 'pic_position_id');
    }

    public function activator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'activated_by');
    }

    public function policies(): BelongsToMany
    {
        return $this->belongsToMany(PolicyDocument::class, 'flagship_program_policy');
    }

    public function actionPlans(): HasMany
    {
        return $this->hasMany(ActionPlan::class);
    }

    public function activations(): HasMany
    {
        return $this->hasMany(ProgramActivation::class)->orderBy('sort_order');
    }

    public function indicators(): HasMany
    {
        return $this->hasMany(ProgramIndicator::class);
    }

    public function publicIssues(): HasMany
    {
        return $this->hasMany(PublicIssue::class);
    }
}
