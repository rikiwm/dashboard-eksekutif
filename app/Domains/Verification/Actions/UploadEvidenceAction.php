<?php

declare(strict_types=1);

namespace App\Domains\Verification\Actions;

use App\Domains\FlagshipProgram\Models\ActionPlan;
use App\Domains\RuleEngine\Models\RuleDefinition;
use App\Domains\Verification\Models\Evidence;
use App\Domains\Verification\Models\EvidenceCheck;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

final class UploadEvidenceAction
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function handle(
        string $evidenceableType,
        string $evidenceableId,
        array $attributes,
        ?UploadedFile $file,
        User $uploader,
    ): Evidence {
        return DB::transaction(function () use (
            $evidenceableType,
            $evidenceableId,
            $attributes,
            $file,
            $uploader
        ): Evidence {
            $sha256 = $file !== null ? hash_file('sha256', $file->getRealPath()) : null;
            $perceptualHash = $file !== null ? $this->computePerceptualHash($file) : null;
            $exif = $file !== null ? $this->extractExif($file) : ['lat' => null, 'lng' => null, 'captured_at' => null];

            $lat = isset($attributes['latitude']) ? (float) $attributes['latitude'] : $exif['lat'];
            $lng = isset($attributes['longitude']) ? (float) $attributes['longitude'] : $exif['lng'];
            $capturedAt = isset($attributes['captured_at'])
                ? Carbon::parse((string) $attributes['captured_at'])
                : $exif['captured_at'];

            $evidence = Evidence::query()->create([
                'evidenceable_type' => $evidenceableType,
                'evidenceable_id' => $evidenceableId,
                'category' => (string) $attributes['category'],
                'title' => (string) $attributes['title'],
                'description' => $attributes['description'] ?? null,
                'external_url' => $attributes['external_url'] ?? null,
                'sha256_hash' => $sha256,
                'perceptual_hash' => $perceptualHash,
                'latitude' => $lat,
                'longitude' => $lng,
                'captured_at' => $capturedAt,
                'verification_status' => 'pending',
                'uploaded_by' => $uploader->id,
            ]);

            if ($file !== null) {
                $evidence->addMedia($file)
                    ->withCustomProperties([
                        'sha256_hash' => $sha256,
                        'perceptual_hash' => $perceptualHash,
                        'latitude' => $lat,
                        'longitude' => $lng,
                        'captured_at' => $capturedAt?->toIso8601String(),
                    ])
                    ->toMediaCollection('evidence_file');
            }

            $this->runAutomatedChecks($evidence);

            return $evidence->fresh(['checks', 'media']);
        });
    }

    private function runAutomatedChecks(Evidence $evidence): void
    {
        $hasCriticalFailure = false;
        $hasWarning = false;

        // 1. Duplicate hash check (R-EVD-03)
        if ($evidence->sha256_hash !== null) {
            $duplicate = Evidence::query()
                ->where('id', '!=', $evidence->id)
                ->where(function ($q) use ($evidence): void {
                    $q->where('sha256_hash', $evidence->sha256_hash);
                    if ($evidence->perceptual_hash !== null) {
                        $q->orWhere('perceptual_hash', $evidence->perceptual_hash);
                    }
                })
                ->first();

            $passed = $duplicate === null;
            if (! $passed) {
                $hasCriticalFailure = true;
            }

            EvidenceCheck::query()->create([
                'evidence_id' => $evidence->id,
                'check_type' => 'duplicate',
                'passed' => $passed,
                'severity' => $passed ? 'info' : 'critical',
                'detail' => $passed
                    ? ['message' => 'Tidak ditemukan file duplikat lintas eviden.']
                    : ['message' => 'File identik/serupa terdeteksi pada eviden lain.', 'duplicate_evidence_id' => $duplicate->id],
            ]);
        }

        // 2. ActionPlan-specific Geotag (R-EVD-01) & Timestamp (R-EVD-02) checks
        if ($evidence->evidenceable_type === 'action_plan') {
            $plan = ActionPlan::query()->find($evidence->evidenceable_id);
            if ($plan !== null) {
                $radiusLimit = (float) (RuleDefinition::query()->where('code', 'R-EVD-01')->value('thresholds->max_radius_meters') ?? 300);

                if ($plan->is_physical && $plan->latitude !== null && $plan->longitude !== null) {
                    if ($evidence->latitude !== null && $evidence->longitude !== null) {
                        $distance = self::haversineMeters(
                            $plan->latitude,
                            $plan->longitude,
                            $evidence->latitude,
                            $evidence->longitude
                        );
                        $geoPassed = $distance <= $radiusLimit;
                        if (! $geoPassed) {
                            $hasWarning = true;
                        }
                        EvidenceCheck::query()->create([
                            'evidence_id' => $evidence->id,
                            'check_type' => 'geotag',
                            'passed' => $geoPassed,
                            'severity' => $geoPassed ? 'info' : 'warning',
                            'detail' => [
                                'distance_meters' => round($distance, 1),
                                'max_radius_meters' => $radiusLimit,
                                'message' => $geoPassed
                                    ? 'Koordinat foto berada dalam radius toleransi.'
                                    : "Koordinat foto berjarak {$distance} m (melebihi batas {$radiusLimit} m).",
                            ],
                        ]);
                    } else {
                        $hasWarning = true;
                        EvidenceCheck::query()->create([
                            'evidence_id' => $evidence->id,
                            'check_type' => 'geotag',
                            'passed' => false,
                            'severity' => 'warning',
                            'detail' => ['message' => 'Eviden kegiatan fisik tidak memiliki koordinat GPS/EXIF.'],
                        ]);
                    }
                }

                if ($evidence->captured_at !== null && $plan->start_date !== null) {
                    $timePassed = $evidence->captured_at->gte($plan->start_date->startOfDay());
                    if (! $timePassed) {
                        $hasWarning = true;
                    }
                    EvidenceCheck::query()->create([
                        'evidence_id' => $evidence->id,
                        'check_type' => 'timestamp',
                        'passed' => $timePassed,
                        'severity' => $timePassed ? 'info' : 'warning',
                        'detail' => [
                            'captured_at' => $evidence->captured_at->toIso8601String(),
                            'plan_start_date' => $plan->start_date->toDateString(),
                            'message' => $timePassed
                                ? 'Waktu pengambilan foto sesuai periode kegiatan.'
                                : 'Foto diambil sebelum tanggal mulai rencana aksi.',
                        ],
                    ]);
                }
            }
        }

        if ($hasCriticalFailure) {
            $evidence->update(['verification_status' => 'rejected']);
        } elseif ($hasWarning) {
            $evidence->update(['verification_status' => 'needs_clarification']);
        }
    }

    public static function haversineMeters(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371000.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;

        return $earthRadius * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    private function computePerceptualHash(UploadedFile $file): ?string
    {
        if (! str_starts_with((string) $file->getMimeType(), 'image/') || ! function_exists('imagecreatefromstring')) {
            return null;
        }

        $raw = @file_get_contents($file->getRealPath());
        if ($raw === false) {
            return null;
        }

        $img = @imagecreatefromstring($raw);
        if ($img === false) {
            return null;
        }

        $resized = imagecreatetruecolor(8, 8);
        imagecopyresampled($resized, $img, 0, 0, 0, 0, 8, 8, imagesx($img), imagesy($img));

        $pixels = [];
        $sum = 0;
        for ($y = 0; $y < 8; $y++) {
            for ($x = 0; $x < 8; $x++) {
                $rgb = imagecolorat($resized, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;
                $gray = (int) round(0.299 * $r + 0.587 * $g + 0.114 * $b);
                $pixels[] = $gray;
                $sum += $gray;
            }
        }

        imagedestroy($img);
        imagedestroy($resized);

        $avg = $sum / 64;
        $bits = '';
        foreach ($pixels as $gray) {
            $bits .= $gray >= $avg ? '1' : '0';
        }

        $hex = '';
        for ($i = 0; $i < 64; $i += 4) {
            $hex .= dechex((int) bindec(substr($bits, $i, 4)));
        }

        return $hex;
    }

    /**
     * @return array{lat: float|null, lng: float|null, captured_at: Carbon|null}
     */
    private function extractExif(UploadedFile $file): array
    {
        $result = ['lat' => null, 'lng' => null, 'captured_at' => null];
        if (! function_exists('exif_read_data') || ! in_array($file->getMimeType(), ['image/jpeg', 'image/tiff'], true)) {
            return $result;
        }

        $exif = @exif_read_data($file->getRealPath());
        if (! is_array($exif)) {
            return $result;
        }

        if (! empty($exif['DateTimeOriginal'])) {
            try {
                $result['captured_at'] = Carbon::createFromFormat('Y:m:d H:i:s', (string) $exif['DateTimeOriginal']);
            } catch (\Throwable) {
            }
        }

        if (isset($exif['GPSLatitude'], $exif['GPSLatitudeRef'], $exif['GPSLongitude'], $exif['GPSLongitudeRef'])) {
            $result['lat'] = $this->gpsToDecimal($exif['GPSLatitude'], (string) $exif['GPSLatitudeRef']);
            $result['lng'] = $this->gpsToDecimal($exif['GPSLongitude'], (string) $exif['GPSLongitudeRef']);
        }

        return $result;
    }

    /**
     * @param  array<int, string>  $coord
     */
    private function gpsToDecimal(array $coord, string $hemisphere): float
    {
        $parts = array_map(function (string $val): float {
            $frac = explode('/', $val);

            return count($frac) === 2 && (float) $frac[1] !== 0.0
                ? (float) $frac[0] / (float) $frac[1]
                : (float) $val;
        }, $coord);

        $decimal = ($parts[0] ?? 0.0) + (($parts[1] ?? 0.0) / 60.0) + (($parts[2] ?? 0.0) / 3600.0);

        return in_array($hemisphere, ['S', 'W'], true) ? -$decimal : $decimal;
    }
}
