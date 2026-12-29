<?php

declare(strict_types=1);

namespace App\Domains\RuleEngine\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FindingResponse extends Model
{
    use HasUuids;

    protected $fillable = [
        'finding_id',
        'user_id',
        'action_type',
        'message',
    ];

    public function finding(): BelongsTo
    {
        return $this->belongsTo(Finding::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
