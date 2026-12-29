<?php

declare(strict_types=1);

namespace App\Domains\Verification\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class Evidence extends Model implements HasMedia
{
    use HasUuids, InteractsWithMedia, LogsActivity;

    protected $table = 'evidences';

    protected $fillable = [
        'evidenceable_type',
        'evidenceable_id',
        'category',
        'title',
        'description',
        'external_url',
        'sha256_hash',
        'perceptual_hash',
        'latitude',
        'longitude',
        'captured_at',
        'verification_status',
        'uploaded_by',
        'reviewed_by',
        'reviewed_at',
        'review_note',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'captured_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('evidence_file')
            ->singleFile()
            ->useDisk(config('media-library.disk_name', 'public'));
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')
            ->width(400)
            ->height(300)
            ->nonQueued();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['verification_status', 'reviewed_by', 'review_note'])
            ->logOnlyDirty()
            ->useLogName('evidence');
    }

    public function evidenceable(): MorphTo
    {
        return $this->morphTo();
    }

    public function checks(): HasMany
    {
        return $this->hasMany(EvidenceCheck::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
