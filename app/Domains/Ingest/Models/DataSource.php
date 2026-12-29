<?php

declare(strict_types=1);

namespace App\Domains\Ingest\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DataSource extends Model
{
    use HasUuids;

    protected $fillable = [
        'code',
        'name',
        'module',
        'active_channel',
        'freshness_sla_hours',
        'last_synced_at',
        'is_active',
        'config',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'freshness_sla_hours' => 'integer',
            'last_synced_at' => 'datetime',
            'is_active' => 'boolean',
            'config' => 'array',
        ];
    }

    public function syncRuns(): HasMany
    {
        return $this->hasMany(SyncRun::class);
    }
}
