<?php

declare(strict_types=1);

namespace App\Domains\FlagshipProgram\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class IndicatorTarget extends Model
{
    use HasUuids, LogsActivity;

    protected $fillable = [
        'program_indicator_id',
        'fiscal_year',
        'version',
        'period',
        'target_value',
        'is_locked',
        'approved_by',
        'approved_at',
        'revision_reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fiscal_year' => 'integer',
            'version' => 'integer',
            'target_value' => 'float',
            'is_locked' => 'boolean',
            'approved_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['version', 'target_value', 'is_locked', 'approved_by', 'revision_reason'])
            ->logOnlyDirty()
            ->useLogName('indicator_target');
    }

    public function indicator(): BelongsTo
    {
        return $this->belongsTo(ProgramIndicator::class, 'program_indicator_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
