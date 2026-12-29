<?php

declare(strict_types=1);

namespace App\Domains\AgencyPerformance\Models;

use App\Domains\Organization\Models\Agency;
use App\Domains\PublicIssue\Models\PublicIssue;
use App\Domains\Verification\Models\FieldVisit;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class PublicService extends Model
{
    use HasUuids;

    protected $fillable = [
        'agency_id',
        'code',
        'name',
        'sla_minutes',
        'avg_completion_minutes',
        'monthly_volume',
        'complaint_count',
        'satisfaction_score',
        'verified_sla_minutes',
        'verification_status',
        'input_channel',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sla_minutes' => 'integer',
            'avg_completion_minutes' => 'integer',
            'monthly_volume' => 'integer',
            'complaint_count' => 'integer',
            'satisfaction_score' => 'float',
            'verified_sla_minutes' => 'integer',
        ];
    }

    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    public function publicIssues(): HasMany
    {
        return $this->hasMany(PublicIssue::class);
    }

    public function fieldVisits(): MorphMany
    {
        return $this->morphMany(FieldVisit::class, 'target');
    }
}
