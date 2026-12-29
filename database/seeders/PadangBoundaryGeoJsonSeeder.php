<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Geospatial\Models\GeoFeature;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;

final class PadangBoundaryGeoJsonSeeder extends Seeder
{
    public function run(): void
    {
        $path = public_path('geojson/kota-padang.geojson');
        if (! File::exists($path)) {
            throw new RuntimeException("GeoJSON file not found at {$path}");
        }

        $decoded = json_decode(File::get($path), true);
        if (! is_array($decoded) || ! is_array($decoded['features'] ?? null)) {
            throw new RuntimeException("Invalid GeoJSON structure in {$path}");
        }

        DB::transaction(function () use ($decoded): void {
            GeoFeature::query()
                ->where('layer', 'batas_wilayah')
                ->where(function ($q): void {
                    $q->whereNull('code')->orWhere('code', 'not like', 'id1371%');
                })
                ->delete();

            foreach ($decoded['features'] as $feature) {
                if (! is_array($feature)) {
                    continue;
                }

                $props = is_array($feature['properties'] ?? null) ? $feature['properties'] : [];
                $geometry = is_array($feature['geometry'] ?? null) ? $feature['geometry'] : null;

                $villageCode = (string) ($props['village_code'] ?? '');
                $village = (string) ($props['village'] ?? $villageCode);
                $district = (string) ($props['district'] ?? '');
                if ($villageCode === '') {
                    continue;
                }

                [$lat, $lng] = $this->computeCentroid($geometry);

                $geo = GeoFeature::query()->updateOrCreate(
                    ['layer' => 'batas_wilayah', 'code' => $villageCode],
                    [
                        'name' => $village,
                        'district' => $district,
                        'subdistrict' => $village,
                        'latitude' => $lat,
                        'longitude' => $lng,
                        'properties' => $props,
                        'data_updated_at' => now(),
                        'input_channel' => 'import',
                    ]
                );

                if (DB::getDriverName() === 'pgsql' && $geometry !== null && isset($geometry['type'], $geometry['coordinates'])) {
                    $geomJson = json_encode($geometry, JSON_THROW_ON_ERROR);
                    DB::statement(
                        'UPDATE geo_features SET geometry = ST_SetSRID(ST_GeomFromGeoJSON(?), 4326) WHERE id = ?',
                        [$geomJson, $geo->id]
                    );
                }
            }
        });
    }

    /**
     * @param  array<string, mixed>|null  $geometry
     * @return array{0: float|null, 1: float|null}
     */
    private function computeCentroid(?array $geometry): array
    {
        if ($geometry === null || ! isset($geometry['coordinates'])) {
            return [null, null];
        }

        $points = [];
        $flatten = function (mixed $node) use (&$flatten, &$points): void {
            if (! is_array($node)) {
                return;
            }
            if (isset($node[0], $node[1]) && is_numeric($node[0]) && is_numeric($node[1])) {
                $points[] = [(float) $node[1], (float) $node[0]];
                return;
            }
            foreach ($node as $child) {
                $flatten($child);
            }
        };
        $flatten($geometry['coordinates']);

        if ($points === []) {
            return [null, null];
        }

        $count = count($points);

        return [
            round(array_sum(array_column($points, 0)) / $count, 6),
            round(array_sum(array_column($points, 1)) / $count, 6),
        ];
    }
}
