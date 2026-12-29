<?php

declare(strict_types=1);

namespace App\Domains\Ingest\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class CodeMapping extends Model
{
    use HasUuids;

    protected $fillable = [
        'source_code',
        'entity_type',
        'external_code',
        'internal_id',
    ];
}
