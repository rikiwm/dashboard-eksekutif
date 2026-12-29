<?php

declare(strict_types=1);

namespace App\Domains\Geospatial\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class GeoFeature extends Model
{
    use HasUuids;

    protected $fillable = [
        'layer',
        'code',
        'name',
        'district',
        'subdistrict',
        'latitude',
        'longitude',
        'properties',
        'data_updated_at',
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
            'properties' => 'array',
            'data_updated_at' => 'datetime',
        ];
    }
}
