<?php

declare(strict_types=1);

namespace App\Domains\Ingest\Actions;

use App\Domains\AgencyPerformance\Models\Activity;
use App\Domains\AgencyPerformance\Models\AgencyIndicator;
use App\Domains\AgencyPerformance\Models\AgencyProgram;
use App\Domains\AgencyPerformance\Models\PublicService;
use App\Domains\AgencyPerformance\Models\SipdNomenclature;
use App\Domains\AgencyPerformance\Models\SubActivity;
use App\Domains\AgencyPerformance\Models\SubActivityPeriodSnapshot;
use App\Domains\Geospatial\Models\GeoFeature;
use App\Domains\Ingest\Models\CodeMapping;
use App\Domains\Ingest\Models\DataSource;
use App\Domains\Ingest\Models\StagingRecord;
use App\Domains\Ingest\Models\SyncRun;
use App\Domains\Organization\Models\Agency;
use App\Domains\Organization\Models\Official;
use App\Domains\Organization\Models\Position;
use App\Domains\PublicIssue\Models\PublicIssue;
use App\Domains\PublicIssue\Services\IssueClassifierService;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

final class ImportCsvAction
{
    public function __construct(
        private readonly IssueClassifierService $classifier,
    ) {}

    public function handle(DataSource $source, UploadedFile $file, User $actor): SyncRun
    {
        return DB::transaction(function () use ($source, $file, $actor): SyncRun {
            $run = SyncRun::query()->create([
                'data_source_id' => $source->id,
                'channel' => 'import',
                'status' => 'running',
                'triggered_by' => $actor->id,
                'started_at' => now(),
            ]);

            $handle = fopen($file->getRealPath(), 'rb');
            if ($handle === false) {
                $run->update(['status' => 'failed', 'error_summary' => 'File CSV tidak dapat dibaca.', 'finished_at' => now()]);

                return $run;
            }

            $headers = fgetcsv($handle);
            if (! is_array($headers)) {
                fclose($handle);
                $run->update(['status' => 'failed', 'error_summary' => 'Header CSV kosong.', 'finished_at' => now()]);

                return $run;
            }

            $headers = array_map(static fn ($h): string => trim((string) $h), $headers);
            $total = 0;
            $ok = 0;
            $quarantined = 0;

            while (($row = fgetcsv($handle)) !== false) {
                if (count($row) !== count($headers)) {
                    $total++;
                    $quarantined++;
                    StagingRecord::query()->create([
                        'sync_run_id' => $run->id,
                        'raw_payload' => ['row' => $row],
                        'status' => 'quarantined',
                        'validation_errors' => ['Jumlah kolom tidak sesuai header.'],
                    ]);
                    continue;
                }

                $payload = array_combine($headers, array_map(static fn ($v): string => trim((string) $v), $row));
                $total++;

                $staging = StagingRecord::query()->create([
                    'sync_run_id' => $run->id,
                    'external_ref' => $payload['external_ref'] ?? $payload['code'] ?? $payload['sub_activity_code'] ?? null,
                    'raw_payload' => $payload,
                    'status' => 'pending',
                ]);

                $errors = $this->processPayload($source->code, $payload);
                if ($errors === []) {
                    $staging->update(['status' => 'processed']);
                    $ok++;
                } else {
                    $staging->update(['status' => 'quarantined', 'validation_errors' => $errors]);
                    $quarantined++;
                }
            }

            fclose($handle);

            $run->update([
                'status' => 'completed',
                'records_total' => $total,
                'records_ok' => $ok,
                'records_quarantined' => $quarantined,
                'finished_at' => now(),
            ]);

            $source->update(['last_synced_at' => now()]);

            return $run->fresh(['dataSource']);
        });
    }

    /**
     * @param  array<string, string>  $payload
     * @return array<int, string>
     */
    private function processPayload(string $sourceCode, array $payload): array
    {
        if ($sourceCode === 'sp4n_lapor' || $sourceCode === 'medsos_opd') {
            if (empty($payload['title']) || empty($payload['external_ref'])) {
                return ['Field title dan external_ref wajib diisi.'];
            }

            $agency = $this->resolveAgency($sourceCode, $payload['agency_code'] ?? null);
            $auto = $this->classifier->classify(
                $payload['title'],
                $payload['description'] ?? $payload['title'],
                $payload['category'] ?? null,
                $payload['sentiment'] ?? null,
            );

            PublicIssue::query()->updateOrCreate(
                [
                    'source' => $payload['source'] ?? ($sourceCode === 'sp4n_lapor' ? 'sp4n_lapor' : 'opd_channel'),
                    'external_ref' => $payload['external_ref'],
                ],
                [
                    'title' => $payload['title'],
                    'description' => $payload['description'] ?? $payload['title'],
                    'category' => $auto['category'],
                    'sentiment' => $auto['sentiment'],
                    'agency_id' => $agency?->id ?? $auto['agency_id'],
                    'flagship_program_id' => $auto['flagship_program_id'],
                    'district' => $payload['district'] ?? null,
                    'status' => $payload['status'] ?? 'open',
                    'reported_at' => ! empty($payload['reported_at']) ? $payload['reported_at'] : now(),
                    'sla_due_at' => now()->addDays(5),
                    'input_channel' => 'import',
                ]
            );

            return [];
        }

        if ($sourceCode === 'sipd') {
            if (empty($payload['sub_activity_code'])) {
                return ['Field sub_activity_code wajib diisi.'];
            }

            $subCode = $payload['sub_activity_code'];
            $sub = SubActivity::query()->where('code', $subCode)->first();

            if ($sub === null) {
                $agency = $this->resolveAgency($sourceCode, $payload['agency_code'] ?? null);
                $nomenclature = SipdNomenclature::query()
                    ->with('parent.parent')
                    ->where('code', $subCode)
                    ->where('level', 'sub_kegiatan')
                    ->first();

                if ($agency === null || $nomenclature === null) {
                    return ["Sub kegiatan '{$subCode}' tidak ditemukan dan agency_code/nomenklatur belum lengkap."];
                }

                $kegNom = $nomenclature->parent;
                $progNom = $kegNom?->parent;
                $progCode = $progNom?->code ?? substr($subCode, 0, 7);
                $kegCode = $kegNom?->code ?? substr($subCode, 0, 12);

                $program = AgencyProgram::query()->firstOrCreate(
                    ['agency_id' => $agency->id, 'fiscal_year' => (int) ($payload['fiscal_year'] ?? 2026), 'code' => $progCode],
                    [
                        'sipd_nomenclature_id' => $progNom?->id,
                        'name' => $progNom?->name ?? "Program {$progCode}",
                        'budget_ceiling' => (float) ($payload['budget_ceiling'] ?? 0),
                        'input_channel' => 'import',
                    ]
                );

                $activity = Activity::query()->firstOrCreate(
                    ['agency_program_id' => $program->id, 'code' => $kegCode],
                    [
                        'sipd_nomenclature_id' => $kegNom?->id,
                        'name' => $kegNom?->name ?? "Kegiatan {$kegCode}",
                        'budget_ceiling' => (float) ($payload['budget_ceiling'] ?? 0),
                    ]
                );

                $ceiling = (float) ($payload['budget_ceiling'] ?? 0);
                $realized = (float) ($payload['budget_realized'] ?? 0);
                $finPct = $ceiling > 0.0 ? round(($realized / $ceiling) * 100.0, 2) : 0.0;

                $sub = SubActivity::query()->create([
                    'sipd_nomenclature_id' => $nomenclature->id,
                    'activity_id' => $activity->id,
                    'agency_id' => $agency->id,
                    'code' => $subCode,
                    'name' => $payload['name'] ?? $nomenclature->name,
                    'budget_ceiling' => $ceiling,
                    'budget_realized' => $realized,
                    'financial_pct' => $finPct,
                    'physical_pct' => (float) ($payload['physical_pct'] ?? 0),
                    'planned_pct' => (float) ($payload['planned_pct'] ?? 0),
                    'verification_status' => 'reported',
                    'input_channel' => 'import',
                ]);
            } else {
                $realized = (float) ($payload['budget_realized'] ?? $sub->budget_realized);
                $finPct = $sub->budget_ceiling > 0 ? round(($realized / $sub->budget_ceiling) * 100, 2) : 0.0;

                $sub->update([
                    'budget_realized' => $realized,
                    'financial_pct' => $finPct,
                    'physical_pct' => (float) ($payload['physical_pct'] ?? $sub->physical_pct),
                    'planned_pct' => (float) ($payload['planned_pct'] ?? $sub->planned_pct),
                    'input_channel' => 'import',
                ]);
            }

            if (! empty($payload['period'])) {
                SubActivityPeriodSnapshot::query()->updateOrCreate(
                    [
                        'sub_activity_id' => $sub->id,
                        'fiscal_year' => (int) ($payload['fiscal_year'] ?? 2026),
                        'period' => strtoupper($payload['period']),
                    ],
                    [
                        'planned_pct' => $sub->planned_pct,
                        'financial_pct' => $sub->financial_pct,
                        'physical_pct' => $sub->physical_pct,
                        'verified_physical_pct' => $sub->verified_physical_pct,
                    ]
                );
            }

            return [];
        }

        if ($sourceCode === 'ekinerja') {
            if (empty($payload['code']) || empty($payload['name'])) {
                return ['Field code dan name wajib diisi untuk e-Kinerja.'];
            }

            $agency = $this->resolveAgency($sourceCode, $payload['agency_code'] ?? null);
            if ($agency === null) {
                return ['OPD (agency_code) tidak ditemukan untuk indikator e-Kinerja.'];
            }

            $sub = ! empty($payload['sub_activity_code'])
                ? SubActivity::query()->where('code', $payload['sub_activity_code'])->first()
                : null;
            $target = (float) ($payload['target_value'] ?? 100);
            $realized = (float) ($payload['realized_value'] ?? 0);
            $pct = $target > 0.0 ? round(min(120.0, ($realized / $target) * 100.0), 2) : 0.0;

            AgencyIndicator::query()->updateOrCreate(
                [
                    'agency_id' => $agency->id,
                    'fiscal_year' => (int) ($payload['fiscal_year'] ?? 2026),
                    'code' => $payload['code'],
                ],
                [
                    'sub_activity_id' => $sub?->id,
                    'name' => $payload['name'],
                    'unit' => $payload['unit'] ?? '%',
                    'target_value' => $target,
                    'realized_value' => $realized,
                    'achievement_pct' => $pct,
                    'input_channel' => 'import',
                    'external_ref' => $payload['external_ref'] ?? null,
                ]
            );

            return [];
        }

        if ($sourceCode === 'layanan' || $sourceCode === 'public_service') {
            if (empty($payload['code']) || empty($payload['name'])) {
                return ['Field code dan name wajib diisi untuk Layanan Publik.'];
            }
            $agency = $this->resolveAgency($sourceCode, $payload['agency_code'] ?? null);
            if ($agency === null) {
                return ['OPD (agency_code) tidak ditemukan.'];
            }

            PublicService::query()->updateOrCreate(
                ['agency_id' => $agency->id, 'code' => $payload['code']],
                [
                    'name' => $payload['name'],
                    'sla_minutes' => (int) ($payload['sla_minutes'] ?? 60),
                    'avg_completion_minutes' => (int) ($payload['avg_completion_minutes'] ?? 45),
                    'monthly_volume' => (int) ($payload['monthly_volume'] ?? 0),
                    'complaint_count' => (int) ($payload['complaint_count'] ?? 0),
                    'satisfaction_score' => isset($payload['satisfaction_score']) && $payload['satisfaction_score'] !== ''
                        ? (float) $payload['satisfaction_score']
                        : null,
                    'input_channel' => 'import',
                ]
            );

            return [];
        }

        if (in_array($sourceCode, ['bapenda_pad', 'dishub_parkir', 'bpkad_aset', 'bpbd_bencana'], true)) {
            if (empty($payload['code']) || empty($payload['name'])) {
                return ['Field code dan name wajib diisi untuk layer GIS.'];
            }
            $layerMap = [
                'bapenda_pad' => 'potensi_pad',
                'dishub_parkir' => 'kantong_parkir',
                'bpkad_aset' => 'aset_tanah',
                'bpbd_bencana' => 'potensi_bencana',
            ];
            $layer = $payload['layer'] ?? $layerMap[$sourceCode];
            $lat = isset($payload['latitude']) && $payload['latitude'] !== '' ? (float) $payload['latitude'] : null;
            $lng = isset($payload['longitude']) && $payload['longitude'] !== '' ? (float) $payload['longitude'] : null;

            $feature = GeoFeature::query()->updateOrCreate(
                ['layer' => $layer, 'code' => $payload['code']],
                [
                    'name' => $payload['name'],
                    'district' => $payload['district'] ?? null,
                    'latitude' => $lat,
                    'longitude' => $lng,
                    'properties' => $payload['properties'] ?? [],
                    'data_updated_at' => now(),
                    'input_channel' => 'import',
                ]
            );

            if ($lat !== null && $lng !== null && DB::getDriverName() === 'pgsql') {
                DB::statement('UPDATE geo_features SET geometry = ST_SetSRID(ST_MakePoint(?, ?), 4326) WHERE id = ?', [$lng, $lat, $feature->id]);
            }

            return [];
        }

        if ($sourceCode === 'simpeg') {
            if (empty($payload['position_code']) || empty($payload['position_title'])) {
                return ['Field position_code dan position_title wajib diisi untuk SIMPEG.'];
            }
            $agency = $this->resolveAgency($sourceCode, $payload['agency_code'] ?? null);
            if ($agency === null) {
                return ['OPD (agency_code) tidak ditemukan.'];
            }

            $position = Position::query()->updateOrCreate(
                ['agency_id' => $agency->id, 'code' => $payload['position_code']],
                [
                    'title' => $payload['position_title'],
                    'echelon' => $payload['echelon'] ?? null,
                    'is_vacant' => empty($payload['official_name']),
                    'is_acting_plt' => filter_var($payload['is_acting_plt'] ?? false, FILTER_VALIDATE_BOOL),
                ]
            );

            if (! empty($payload['official_name']) && ! empty($payload['nip'])) {
                Official::query()->updateOrCreate(
                    ['nip' => $payload['nip']],
                    [
                        'agency_id' => $agency->id,
                        'position_id' => $position->id,
                        'name' => $payload['official_name'],
                        'email' => $payload['email'] ?? null,
                        'is_active' => true,
                    ]
                );
            }

            return [];
        }

        return [];
    }

    private function resolveAgency(string $sourceCode, ?string $agencyCode): ?Agency
    {
        if (empty($agencyCode)) {
            return null;
        }

        $mappedId = CodeMapping::query()
            ->where('source_code', $sourceCode)
            ->where('entity_type', 'agency')
            ->where('external_code', $agencyCode)
            ->value('internal_id');

        if ($mappedId !== null) {
            return Agency::query()->find($mappedId);
        }

        return Agency::query()->where('code', $agencyCode)->orWhere('short_name', $agencyCode)->first();
    }
}
