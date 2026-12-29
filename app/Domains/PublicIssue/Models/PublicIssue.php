<?php

declare(strict_types=1);

namespace App\Domains\PublicIssue\Models;

use App\Domains\AgencyPerformance\Models\PublicService;
use App\Domains\FlagshipProgram\Models\FlagshipProgram;
use App\Domains\Organization\Models\Agency;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PublicIssue extends Model
{
    use HasUuids;

    protected $fillable = [
        'source',
        'external_ref',
        'title',
        'description',
        'category',
        'sentiment',
        'agency_id',
        'flagship_program_id',
        'public_service_id',
        'district',
        'latitude',
        'longitude',
        'status',
        'reported_at',
        'resolved_at',
        'sla_due_at',
        'input_channel',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'reported_at' => 'datetime',
            'resolved_at' => 'datetime',
            'sla_due_at' => 'datetime',
        ];
    }

    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    public function flagshipProgram(): BelongsTo
    {
        return $this->belongsTo(FlagshipProgram::class);
    }

    public function publicService(): BelongsTo
    {
        return $this->belongsTo(PublicService::class);
    }
}
