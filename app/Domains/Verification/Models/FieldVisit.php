<?php

declare(strict_types=1);

namespace App\Domains\Verification\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class FieldVisit extends Model
{
    use HasUuids, LogsActivity;

    protected $fillable = [
        'verification_cycle_id',
        'visit_mode',
        'target_type',
        'target_id',
        'verifier_user_id',
        'requested_by',
        'selection_reason',
        'risk_score',
        'scheduled_date',
        'visited_at',
        'checkin_latitude',
        'checkin_longitude',
        'geofence_valid',
        'checklist_result',
        'result',
        'verified_value',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'risk_score' => 'float',
            'scheduled_date' => 'date',
            'visited_at' => 'datetime',
            'checkin_latitude' => 'float',
            'checkin_longitude' => 'float',
            'geofence_valid' => 'boolean',
            'checklist_result' => 'array',
            'verified_value' => 'float',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['result', 'verified_value', 'geofence_valid', 'visited_at'])
            ->logOnlyDirty()
            ->useLogName('field_visit');
    }

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(VerificationCycle::class, 'verification_cycle_id');
    }

    public function target(): MorphTo
    {
        return $this->morphTo();
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verifier_user_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function evidences(): MorphMany
    {
        return $this->morphMany(Evidence::class, 'evidenceable');
    }
}
