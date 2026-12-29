<?php

declare(strict_types=1);

namespace App\Domains\RuleEngine\Models;

use App\Domains\Organization\Models\Agency;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Finding extends Model
{
    use HasUuids, LogsActivity;

    protected $fillable = [
        'rule_definition_id',
        'subject_type',
        'subject_id',
        'agency_id',
        'severity',
        'status',
        'title',
        'recommendation',
        'context',
        'impact_score',
        'due_at',
        'resolved_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'context' => 'array',
            'impact_score' => 'float',
            'due_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['status', 'severity', 'resolved_at'])
            ->logOnlyDirty()
            ->useLogName('finding');
    }

    public function ruleDefinition(): BelongsTo
    {
        return $this->belongsTo(RuleDefinition::class);
    }

    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function responses(): HasMany
    {
        return $this->hasMany(FindingResponse::class);
    }
}
