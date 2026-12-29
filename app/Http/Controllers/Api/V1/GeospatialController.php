<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domains\FlagshipProgram\Models\ActionPlan;
use App\Domains\Geospatial\Models\GeoFeature;
use App\Domains\Geospatial\Services\KebencanaanService;
use App\Domains\PublicIssue\Models\PublicIssue;
use App\Domains\Verification\Actions\UploadEvidenceAction;
use App\Domains\Verification\Models\Evidence;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class GeospatialController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $layer = $request->query('layer');
        $district = $request->query('district');

        $query = GeoFeature::query()
            ->when($layer, fn ($q) => $q->where('layer', $layer))
            ->when($district, fn ($q) => $q->where('district', $district))
            ->orderBy('layer')
            ->orderBy('name');

        if (DB::getDriverName() === 'pgsql') {
            $query->select([
                'id',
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
                DB::raw('ST_AsGeoJSON(geometry) as geometry_geojson'),
            ]);
        }

        $features = $query->get()->map(function (GeoFeature $feature): array {
            $rawGeoJson = $feature->getAttribute('geometry_geojson');
            $decodedGeometry = is_string($rawGeoJson) ? json_decode($rawGeoJson, true) : null;

            return [
                'id' => $feature->id,
                'layer' => $feature->layer,
                'code' => $feature->code,
                'name' => $feature->name,
                'district' => $feature->district,
                'subdistrict' => $feature->subdistrict,
                'latitude' => $feature->latitude,
                'longitude' => $feature->longitude,
                'properties' => $feature->properties ?? [],
                'data_updated_at' => $feature->data_updated_at?->toIso8601String(),
                'input_channel' => $feature->input_channel,
                'geometry' => $decodedGeometry,
            ];
        });

        $progulPoints = ActionPlan::query()
            ->with(['flagshipProgram:id,code,name,budget_ceiling,lead_agency_id', 'flagshipProgram.leadAgency:id,short_name'])
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->get()
            ->map(fn (ActionPlan $p): array => [
                'id' => $p->id,
                'flagship_program_id' => $p->flagship_program_id,
                'program_code' => $p->flagshipProgram?->code,
                'program_name' => $p->flagshipProgram?->name,
                'agency' => $p->flagshipProgram?->leadAgency?->short_name,
                'budget_ceiling' => $p->flagshipProgram?->budget_ceiling ?? 0,
                'title' => $p->title,
                'location_name' => $p->location_name,
                'latitude' => $p->latitude,
                'longitude' => $p->longitude,
                'reported_progress_pct' => $p->reported_progress_pct,
                'verified_progress_pct' => $p->verified_progress_pct,
                'verification_gap_pct' => round($p->reported_progress_pct - $p->verified_progress_pct, 2),
                'verification_status' => $p->verification_status,
                'due_date' => $p->due_date?->toDateString(),
            ]);

        $issuePoints = PublicIssue::query()
            ->with(['agency:id,short_name', 'flagshipProgram:id,code,name'])
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->get()
            ->map(fn (PublicIssue $i): array => [
                'id' => $i->id,
                'source' => $i->source,
                'title' => $i->title,
                'description' => $i->description,
                'category' => $i->category,
                'sentiment' => $i->sentiment,
                'status' => $i->status,
                'district' => $i->district,
                'agency' => $i->agency?->short_name,
                'program_code' => $i->flagshipProgram?->code,
                'latitude' => $i->latitude,
                'longitude' => $i->longitude,
                'reported_at' => $i->reported_at?->toIso8601String(),
            ]);

        $evidencePoints = Evidence::query()
            ->with(['checks'])
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->get()
            ->map(fn (Evidence $e): array => [
                'id' => $e->id,
                'evidenceable_type' => $e->evidenceable_type,
                'evidenceable_id' => $e->evidenceable_id,
                'category' => $e->category,
                'title' => $e->title,
                'verification_status' => $e->verification_status,
                'latitude' => $e->latitude,
                'longitude' => $e->longitude,
                'captured_at' => $e->captured_at?->toIso8601String(),
                'geotag_check' => $e->checks->firstWhere('check_type', 'geotag'),
            ]);

        $issuesNearProgul = 0;
        $spatialAnomalies = [];
        foreach ($progulPoints as $pt) {
            $nearbyIssues = $issuePoints->filter(function (array $iss) use ($pt): bool {
                if ($iss['sentiment'] !== 'negative') {
                    return false;
                }

                return UploadEvidenceAction::haversineMeters(
                    (float) $pt['latitude'],
                    (float) $pt['longitude'],
                    (float) $iss['latitude'],
                    (float) $iss['longitude']
                ) <= 600.0;
            })->values();

            $issuesNearProgul += $nearbyIssues->count();

            if ($nearbyIssues->isNotEmpty() || in_array($pt['verification_status'], ['mismatch', 'needs_clarification'], true)) {
                $spatialAnomalies[] = [
                    'action_plan_id' => $pt['id'],
                    'flagship_program_id' => $pt['flagship_program_id'],
                    'program_code' => $pt['program_code'],
                    'title' => $pt['title'],
                    'agency' => $pt['agency'],
                    'latitude' => $pt['latitude'],
                    'longitude' => $pt['longitude'],
                    'reported_progress_pct' => $pt['reported_progress_pct'],
                    'verified_progress_pct' => $pt['verified_progress_pct'],
                    'verification_status' => $pt['verification_status'],
                    'nearby_negative_issues' => $nearbyIssues->count(),
                    'nearby_issue_titles' => $nearbyIssues->pluck('title')->all(),
                ];
            }
        }

        $padFeatures = $features->where('layer', 'potensi_pad');
        $totalPadPotential = (float) $padFeatures->sum(fn (array $f): float => (float) ($f['properties']['potential_idr'] ?? 0));
        $totalPadRealized = (float) $padFeatures->sum(fn (array $f): float => (float) ($f['properties']['realized_idr'] ?? 0));
        $padGapPct = $totalPadPotential > 0
            ? round((($totalPadPotential - $totalPadRealized) / $totalPadPotential) * 100.0, 1)
            : 0.0;

        $districts = $features->pluck('district')->filter()->unique()->sort()->values();
        $layerCounts = $features->groupBy('layer')->map->count();
        $lastUpdated = $features->pluck('data_updated_at')->filter()->max();

        $districtBoundaries = [];
        if (DB::getDriverName() === 'pgsql') {
            $districtBoundaries = DB::table('geo_features')
                ->select('district', DB::raw('ST_AsGeoJSON(ST_CollectionExtract(ST_UnaryUnion(ST_Collect(ST_MakeValid(geometry))), 3)) as geometry_geojson'))
                ->where('layer', 'batas_wilayah')
                ->whereNotNull('geometry')
                ->whereNotNull('district')
                ->groupBy('district')
                ->orderBy('district')
                ->get()
                ->map(static fn (object $row): array => [
                    'district' => (string) $row->district,
                    'geometry' => is_string($row->geometry_geojson) ? json_decode($row->geometry_geojson, true) : null,
                ])
                ->values()
                ->all();
        }

        return response()->json([
            'success' => true,
            'data' => [
                'summary' => [
                    'total_features' => $features->count(),
                    'total_pad_potential_idr' => $totalPadPotential,
                    'total_pad_realized_idr' => $totalPadRealized,
                    'pad_gap_pct' => $padGapPct,
                    'progul_total' => $progulPoints->count(),
                    'progul_verified' => $progulPoints->whereIn('verification_status', ['verified_field', 'verified_doc'])->count(),
                    'progul_attention' => $progulPoints->whereIn('verification_status', ['mismatch', 'needs_clarification'])->count(),
                    'issues_total' => $issuePoints->count(),
                    'issues_near_progul' => $issuesNearProgul,
                    'evidence_geotagged' => $evidencePoints->count(),
                    'districts' => $districts,
                    'layer_counts' => $layerCounts,
                    'last_updated_at' => $lastUpdated,
                ],
                'layers' => $features->values(),
                'district_boundaries' => $districtBoundaries,
                'progul_points' => $progulPoints->values(),
                'issue_points' => $issuePoints->values(),
                'evidence_points' => $evidencePoints->values(),
                'spatial_anomalies' => $spatialAnomalies,
            ],
        ]);
    }

    public function kebencanaan(Request $request, KebencanaanService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $service->getOverview($request->boolean('refresh', false)),
        ]);
    }

    public function importGeoJson(Request $request): JsonResponse
    {
        $data = $request->validate([
            'layer' => ['required', 'in:batas_wilayah,zona_nilai_tanah,aset_tanah,peta_sebaran_aset_tanah,objek_pajak,kantong_parkir,potensi_pad,potensi_bencana'],
            'file' => ['nullable', 'file', 'max:10240'],
            'geojson' => ['nullable', 'string'],
        ]);

        $raw = $request->hasFile('file')
            ? file_get_contents((string) $request->file('file')?->getRealPath())
            : ($data['geojson'] ?? null);

        if (! is_string($raw) || trim($raw) === '') {
            return response()->json([
                'success' => false,
                'error' => ['code' => 'EMPTY_GEOJSON', 'message' => 'File atau payload GeoJSON wajib diisi.', 'details' => []],
            ], 422);
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded) || ! isset($decoded['features']) || ! is_array($decoded['features'])) {
            return response()->json([
                'success' => false,
                'error' => ['code' => 'INVALID_GEOJSON', 'message' => 'Format GeoJSON harus berupa FeatureCollection dengan array features.', 'details' => []],
            ], 422);
        }

        $importedCount = 0;
        $layer = (string) $data['layer'];

        DB::transaction(function () use ($decoded, $layer, &$importedCount): void {
            foreach ($decoded['features'] as $idx => $feature) {
                if (! is_array($feature)) {
                    continue;
                }

                $props = is_array($feature['properties'] ?? null) ? $feature['properties'] : [];
                $geometry = is_array($feature['geometry'] ?? null) ? $feature['geometry'] : null;
                [$lat, $lng] = $this->extractGeoJsonCentroid($geometry, $props);

                $code = (string) ($props['code'] ?? $props['kode'] ?? $feature['id'] ?? ($layer . '-' . ($idx + 1)));
                $name = (string) ($props['name'] ?? $props['nama'] ?? ('Fitur ' . $code));

                $geo = GeoFeature::query()->updateOrCreate(
                    ['layer' => $layer, 'code' => $code],
                    [
                        'name' => $name,
                        'district' => isset($props['district']) ? (string) $props['district'] : (isset($props['kecamatan']) ? (string) $props['kecamatan'] : null),
                        'subdistrict' => isset($props['subdistrict']) ? (string) $props['subdistrict'] : (isset($props['kelurahan']) ? (string) $props['kelurahan'] : null),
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

                $importedCount++;
            }
        });

        activity('gis')
            ->causedBy($request->user())
            ->withProperties(['layer' => $layer, 'imported_count' => $importedCount])
            ->log('Import GeoJSON layer strategis');

        return response()->json([
            'success' => true,
            'data' => [
                'layer' => $layer,
                'imported_count' => $importedCount,
            ],
        ], 201);
    }

    /**
     * @param  array<string, mixed>|null  $geometry
     * @param  array<string, mixed>  $properties
     * @return array{0: float|null, 1: float|null}
     */
    private function extractGeoJsonCentroid(?array $geometry, array $properties): array
    {
        if (isset($properties['latitude'], $properties['longitude'])) {
            return [(float) $properties['latitude'], (float) $properties['longitude']];
        }

        if ($geometry === null || ! isset($geometry['type'], $geometry['coordinates'])) {
            return [null, null];
        }

        $type = (string) $geometry['type'];
        $coords = $geometry['coordinates'];

        if ($type === 'Point' && is_array($coords) && count($coords) >= 2) {
            return [(float) $coords[1], (float) $coords[0]];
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
        $flatten($coords);

        if ($points === []) {
            return [null, null];
        }

        $latSum = array_sum(array_column($points, 0));
        $lngSum = array_sum(array_column($points, 1));
        $count = count($points);

        return [round($latSum / $count, 6), round($lngSum / $count, 6)];
    }
}
