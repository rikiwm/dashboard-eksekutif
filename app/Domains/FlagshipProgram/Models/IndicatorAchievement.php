<?php

declare(strict_types=1);

namespace App\Domains\FlagshipProgram\Models;

use App\Domains\Verification\Models\Evidence;
use App\Domains\Verification\Models\FieldVisit;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class IndicatorAchievement extends Model
{
    use HasUuids, LogsActivity;

    protected $fillable = [
        'program_indicator_id',
        'indicator_target_id',
        'fiscal_year',
        'period',
        'reported_value',
        'verified_value',
        'reported_performance_pct',
        'verified_performance_pct',
        'survey_metadata',
        'approval_status',
        'input_channel',
        'submitted_by',
        'approved_by_opd',
        'approved_opd_at',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fiscal_year' => 'integer',
            'reported_value' => 'float',
            'verified_value' => 'float',
            'reported_performance_pct' => 'float',
            'verified_performance_pct' => 'float',
            'survey_metadata' => 'array',
            'approved_opd_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['reported_value', 'verified_value', 'approval_status', 'approved_by_opd'])
            ->logOnlyDirty()
            ->useLogName('indicator_achievement');
    }

    public function indicator(): BelongsTo
    {
        return $this->belongsTo(ProgramIndicator::class, 'program_indicator_id');
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(IndicatorTarget::class, 'indicator_target_id');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function opdApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_opd');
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
