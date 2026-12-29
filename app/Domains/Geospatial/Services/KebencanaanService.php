<?php

declare(strict_types=1);

namespace App\Domains\Geospatial\Services;

use App\Domains\Geospatial\Models\GeoFeature;
use App\Domains\PublicIssue\Models\PublicIssue;
use App\Domains\Verification\Actions\UploadEvidenceAction;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Throwable;

final class KebencanaanService
{
    private const float PADANG_LAT = -0.9471;

    private const float PADANG_LNG = 100.4172;

    /**
     * @return array<string, mixed>
     */
    public function getOverview(bool $forceRefresh = false): array
    {
        $cacheKey = 'ewk:gis:kebencanaan';
        if ($forceRefresh) {
            Cache::forget($cacheKey);
        }

        return Cache::remember($cacheKey, 900, fn (): array => [
            'weather' => $this->fetchWeather(),
            'earthquakes' => $this->fetchEarthquakes(),
            'incidents' => $this->fetchIncidents(),
            'geojson' => $this->buildGeoJsonSummary(),
            'meta' => [
                'cached_at' => now()->toIso8601String(),
                'from_cache' => ! $forceRefresh,
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function fetchWeather(): array
    {
        try {
            $response = Http::timeout(6)->get('https://api.open-meteo.com/v1/forecast', [
                'latitude' => self::PADANG_LAT,
                'longitude' => self::PADANG_LNG,
                'current' => 'temperature_2m,relative_humidity_2m,apparent_temperature,precipitation,weather_code,wind_speed_10m',
                'daily' => 'weather_code,temperature_2m_max,temperature_2m_min,precipitation_sum,precipitation_probability_max',
                'timezone' => 'Asia/Jakarta',
                'forecast_days' => 5,
            ]);

            if (! $response->successful()) {
                return ['current' => null, 'daily' => [], 'error' => 'Gagal mengambil data cuaca Open-Meteo.'];
            }

            $json = $response->json();
            $curr = is_array($json['current'] ?? null) ? $json['current'] : [];
            $daily = is_array($json['daily'] ?? null) ? $json['daily'] : [];
            [$currLabel, $currIcon] = $this->mapWmoCode((int) ($curr['weather_code'] ?? 0));

            $dailyRows = [];
            $dates = $daily['time'] ?? [];
            foreach ($dates as $idx => $date) {
                [$dLabel, $dIcon] = $this->mapWmoCode((int) ($daily['weather_code'][$idx] ?? 0));
                $dailyRows[] = [
                    'date' => (string) $date,
                    'temp_max' => round((float) ($daily['temperature_2m_max'][$idx] ?? 0), 1),
                    'temp_min' => round((float) ($daily['temperature_2m_min'][$idx] ?? 0), 1),
                    'rain_probability' => (int) ($daily['precipitation_probability_max'][$idx] ?? 0),
                    'precipitation_sum' => round((float) ($daily['precipitation_sum'][$idx] ?? 0), 1),
                    'weather_code' => (int) ($daily['weather_code'][$idx] ?? 0),
                    'weather_label' => $dLabel,
                    'weather_icon' => $dIcon,
                ];
            }

            return [
                'current' => [
                    'temperature' => round((float) ($curr['temperature_2m'] ?? 0), 1),
                    'apparent_temperature' => round((float) ($curr['apparent_temperature'] ?? 0), 1),
                    'humidity' => (int) ($curr['relative_humidity_2m'] ?? 0),
                    'precipitation' => round((float) ($curr['precipitation'] ?? 0), 2),
                    'wind_speed' => round((float) ($curr['wind_speed_10m'] ?? 0), 1),
                    'weather_code' => (int) ($curr['weather_code'] ?? 0),
                    'weather_label' => $currLabel,
                    'weather_icon' => $currIcon,
                    'observed_at' => (string) ($curr['time'] ?? now()->toIso8601String()),
                ],
                'daily' => $dailyRows,
                'error' => null,
            ];
        } catch (Throwable) {
            return ['current' => null, 'daily' => [], 'error' => 'Koneksi ke layanan cuaca Open-Meteo tidak tersedia.'];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function fetchEarthquakes(): array
    {
        $latestBmkg = null;
        $nearby = [];

        try {
            $bmkg = Http::timeout(6)->get('https://data.bmkg.go.id/DataMKG/TEWS/autogempa.json');
            if ($bmkg->successful()) {
                $g = $bmkg->json('Infogempa.gempa');
                if (is_array($g)) {
                    $latestBmkg = [
                        'tanggal' => (string) ($g['Tanggal'] ?? ''),
                        'jam' => (string) ($g['Jam'] ?? ''),
                        'magnitude' => (float) ($g['Magnitude'] ?? 0),
                        'kedalaman' => (string) ($g['Kedalaman'] ?? ''),
                        'wilayah' => (string) ($g['Wilayah'] ?? ''),
                        'potensi' => (string) ($g['Potensi'] ?? ''),
                        'dirasakan' => (string) ($g['Dirasakan'] ?? ''),
                        'coordinates' => (string) ($g['Coordinates'] ?? ''),
                    ];
                }
            }
        } catch (Throwable) {
        }

        try {
            $usgs = Http::timeout(6)->get('https://earthquake.usgs.gov/fdsnws/event/1/query', [
                'format' => 'geojson',
                'latitude' => self::PADANG_LAT,
                'longitude' => self::PADANG_LNG,
                'maxradiuskm' => 400,
                'minmagnitude' => 3.0,
                'limit' => 10,
                'orderby' => 'time',
            ]);

            if ($usgs->successful()) {
                $features = $usgs->json('features');
                if (is_array($features)) {
                    foreach ($features as $f) {
                        if (! is_array($f)) {
                            continue;
                        }
                        $props = is_array($f['properties'] ?? null) ? $f['properties'] : [];
                        $coords = is_array($f['geometry']['coordinates'] ?? null) ? $f['geometry']['coordinates'] : [];
                        $lon = (float) ($coords[0] ?? 0);
                        $lat = (float) ($coords[1] ?? 0);
                        $depth = round((float) ($coords[2] ?? 0), 1);
                        $distanceKm = round(UploadEvidenceAction::haversineMeters(self::PADANG_LAT, self::PADANG_LNG, $lat, $lon) / 1000.0, 1);

                        $nearby[] = [
                            'id' => (string) ($f['id'] ?? ''),
                            'magnitude' => round((float) ($props['mag'] ?? 0), 1),
                            'place' => (string) ($props['place'] ?? ''),
                            'time_iso' => isset($props['time']) ? gmdate('c', (int) floor(((float) $props['time']) / 1000)) : null,
                            'depth_km' => $depth,
                            'distance_km' => $distanceKm,
                            'lat' => $lat,
                            'lon' => $lon,
                            'url' => (string) ($props['url'] ?? ''),
                        ];
                    }
                }
            }
        } catch (Throwable) {
        }

        return [
            'latest_bmkg' => $latestBmkg,
            'nearby' => $nearby,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function fetchIncidents(): array
    {
        $issues = PublicIssue::query()
            ->whereIn('status', ['open', 'in_progress', 'reopened'])
            ->where(static function ($q): void {
                $q->where('category', 'ilike', '%bencana%')
                    ->orWhere('category', 'ilike', '%banjir%');
            })
            ->orderByDesc('reported_at')
            ->limit(25)
            ->get(['id', 'title', 'category', 'district', 'status', 'reported_at']);

        $hazardZonesCount = GeoFeature::query()->where('layer', 'potensi_bencana')->count();

        return [
            'items' => $issues->toArray(),
            'total' => $issues->count(),
            'hazard_zones_count' => $hazardZonesCount,
            'notice' => $issues->isEmpty()
                ? 'Menunggu integrasi API BPBD lokal'
                : 'Bersumber dari aduan darurat banjir/bencana terbuka',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildGeoJsonSummary(): array
    {
        $path = public_path('geojson/kota-padang.geojson');
        $byDistrict = [];
        $kelurahanCount = 0;

        if (File::exists($path)) {
            $decoded = json_decode(File::get($path), true);
            $features = is_array($decoded['features'] ?? null) ? $decoded['features'] : [];
            $kelurahanCount = count($features);

            foreach ($features as $f) {
                $props = is_array($f['properties'] ?? null) ? $f['properties'] : [];
                $name = (string) ($props['district'] ?? '');
                $code = (string) ($props['district_code'] ?? '');
                if ($name === '') {
                    continue;
                }
                if (! isset($byDistrict[$name])) {
                    $byDistrict[$name] = [
                        'code' => $code,
                        'name' => $name,
                        'kelurahan_count' => 0,
                    ];
                }
                $byDistrict[$name]['kelurahan_count']++;
            }
            ksort($byDistrict);
        }

        return [
            'geojson_url' => '/geojson/kota-padang.geojson',
            'kecamatan_count' => count($byDistrict),
            'kelurahan_count' => $kelurahanCount,
            'kecamatan' => array_values($byDistrict),
        ];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function mapWmoCode(int $code): array
    {
        return match (true) {
            $code === 0 => ['Cerah', 'sun'],
            in_array($code, [1, 2], true) => ['Cerah Berawan', 'cloud-sun'],
            $code === 3 => ['Berawan', 'cloud'],
            in_array($code, [45, 48], true) => ['Berkabut', 'cloud'],
            in_array($code, [51, 53, 55, 56, 57], true) => ['Gerimis', 'cloud-drizzle'],
            in_array($code, [61, 63, 80, 81], true) => ['Hujan', 'cloud-rain'],
            in_array($code, [65, 66, 67, 82], true) => ['Hujan Lebat', 'cloud-rain'],
            in_array($code, [95, 96, 99], true) => ['Badai Petir', 'cloud-lightning'],
            default => ['Berawan', 'cloud'],
        };
    }
}
