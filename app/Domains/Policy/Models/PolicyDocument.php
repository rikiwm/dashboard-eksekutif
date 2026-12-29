<?php

declare(strict_types=1);

namespace App\Domains\Policy\Models;

use App\Domains\FlagshipProgram\Models\FlagshipProgram;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class PolicyDocument extends Model implements HasMedia
{
    use HasUuids, InteractsWithMedia, LogsActivity, SoftDeletes;

    protected $fillable = [
        'document_type',
        'number',
        'title',
        'issued_date',
        'effective_until',
        'status',
        'summary',
        'input_channel',
        'external_ref',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'issued_date' => 'date',
            'effective_until' => 'date',
        ];
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('policy_file')->singleFile();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['document_type', 'number', 'title', 'status', 'effective_until'])
            ->logOnlyDirty()
            ->useLogName('policy');
    }

    public function flagshipPrograms(): BelongsToMany
    {
        return $this->belongsToMany(FlagshipProgram::class, 'flagship_program_policy');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
