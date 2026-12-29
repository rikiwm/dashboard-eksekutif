<?php

declare(strict_types=1);

namespace App\Domains\Organization\Models;

use App\Domains\AgencyPerformance\Models\AgencyProgram;
use App\Domains\AgencyPerformance\Models\PublicService;
use App\Domains\AgencyPerformance\Models\SubActivity;
use App\Domains\FlagshipProgram\Models\FlagshipProgram;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Agency extends Model
{
    use HasUuids, SoftDeletes;

    protected $fillable = [
        'external_uuid',
        'code',
        'satker_code',
        'name',
        'short_name',
        'type',
        'address',
        'is_blud',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_blud' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function units(): HasMany
    {
        return $this->hasMany(AgencyUnit::class);
    }

    public function positions(): HasMany
    {
        return $this->hasMany(Position::class);
    }

    public function officials(): HasMany
    {
        return $this->hasMany(Official::class);
    }

    public function flagshipPrograms(): HasMany
    {
        return $this->hasMany(FlagshipProgram::class, 'lead_agency_id');
    }

    public function agencyPrograms(): HasMany
    {
        return $this->hasMany(AgencyProgram::class);
    }

    public function subActivities(): HasMany
    {
        return $this->hasMany(SubActivity::class);
    }

    public function publicServices(): HasMany
    {
        return $this->hasMany(PublicService::class);
    }
}
