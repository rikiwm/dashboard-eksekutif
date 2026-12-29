<?php

declare(strict_types=1);

namespace App\Domains\Ingest\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StagingRecord extends Model
{
    use HasUuids;

    protected $fillable = [
        'sync_run_id',
        'external_ref',
        'raw_payload',
        'status',
        'validation_errors',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'raw_payload' => 'array',
            'validation_errors' => 'array',
        ];
    }

    public function syncRun(): BelongsTo
    {
        return $this->belongsTo(SyncRun::class);
    }
}
