<?php

declare(strict_types=1);

namespace App\Domains\Ingest\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SyncRun extends Model
{
    use HasUuids;

    protected $fillable = [
        'data_source_id',
        'channel',
        'status',
        'records_total',
        'records_ok',
        'records_quarantined',
        'triggered_by',
        'error_summary',
        'started_at',
        'finished_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'records_total' => 'integer',
            'records_ok' => 'integer',
            'records_quarantined' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function dataSource(): BelongsTo
    {
        return $this->belongsTo(DataSource::class);
    }

    public function triggeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }

    public function stagingRecords(): HasMany
    {
        return $this->hasMany(StagingRecord::class);
    }
}
