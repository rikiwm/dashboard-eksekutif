<?php

declare(strict_types=1);

namespace App\Domains\Verification\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EvidenceCheck extends Model
{
    use HasUuids;

    protected $fillable = [
        'evidence_id',
        'check_type',
        'passed',
        'severity',
        'detail',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'passed' => 'boolean',
            'detail' => 'array',
        ];
    }

    public function evidence(): BelongsTo
    {
        return $this->belongsTo(Evidence::class);
    }
}
