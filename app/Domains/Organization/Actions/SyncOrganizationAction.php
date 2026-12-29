<?php

declare(strict_types=1);

namespace App\Domains\Organization\Actions;

use App\Domains\Organization\Models\Agency;
use App\Domains\Organization\Models\AgencyUnit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class SyncOrganizationAction
{
    /**
     * @return array{
     *   agencies_synced: int,
     *   units_synced: int,
     *   by_agency_type: array<string, int>,
     *   by_unit_type: array<string, int>
     * }
     */
    public function syncFromApi(?string $url = null, bool $saveSnapshot = false): array
    {
        $targetUrl = $url ?: (string) config('services.padang_org.url');
        $timeout = (int) config('services.padang_org.timeout', 15);

        $response = Http::timeout($timeout)
            ->retry(2, 200)
            ->acceptJson()
            ->get($targetUrl)
            ->throw();

        $json = $response->json();

        if (! is_array($json) || ($json['success'] ?? false) !== true || ! is_array($json['data'] ?? null)) {
            throw new RuntimeException("Invalid payload returned by organization API: {$targetUrl}");
        }

        if ($saveSnapshot) {
            $snapshotPath = database_path('seeders/data/organisasi_padang.json');
            File::ensureDirectoryExists(dirname($snapshotPath));
            File::put(
                $snapshotPath,
                (string) json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            );
        }

        return $this->syncFromPayload($json['data']);
    }

    /**
     * @param  array<int, array<string, mixed>>  $opdList
     * @return array{
     *   agencies_synced: int,
     *   units_synced: int,
     *   by_agency_type: array<string, int>,
     *   by_unit_type: array<string, int>
     * }
     */
    public function syncFromPayload(array $opdList): array
    {
        return DB::transaction(function () use ($opdList): array {
            $agenciesSynced = 0;
            $unitsSynced = 0;
            $byAgencyType = [];
            $byUnitType = [];
            $unitIdByExternalUuid = [];
            $pendingParentLinks = [];

            foreach ($opdList as $opd) {
                $externalUuid = $this->nullableTrimmedString($opd['uuid'] ?? null);
                $code = trim((string) ($opd['kode'] ?? ''));
                $name = trim((string) ($opd['nama'] ?? ''));
                if ($code === '' || $name === '') {
                    continue;
                }

                $shortName = $this->nullableTrimmedString($opd['singkatan'] ?? null) ?? $name;
                $type = trim((string) ($opd['jenis'] ?? 'dinas'));
                $satkerCode = isset($opd['kd_satker']) && $opd['kd_satker'] !== '' ? (string) $opd['kd_satker'] : null;

                $agency = Agency::withTrashed()
                    ->when(
                        $externalUuid !== null,
                        static fn ($q) => $q->where('external_uuid', $externalUuid)->orWhere('code', $code),
                        static fn ($q) => $q->where('code', $code),
                    )
                    ->first();

                if ($agency === null) {
                    $agency = new Agency;
                } elseif ($agency->trashed()) {
                    $agency->restore();
                }

                $agency->fill([
                    'external_uuid' => $externalUuid,
                    'code' => $code,
                    'satker_code' => $satkerCode,
                    'name' => $name,
                    'short_name' => $shortName,
                    'type' => $type,
                    'address' => $this->nullableTrimmedString($opd['alamat'] ?? null),
                    'is_blud' => (bool) ($opd['is_blud'] ?? false),
                    'is_active' => (bool) ($opd['is_active'] ?? true),
                ]);
                $agency->save();

                $agenciesSynced++;
                $byAgencyType[$type] = ($byAgencyType[$type] ?? 0) + 1;

                $units = is_array($opd['units'] ?? null) ? $opd['units'] : [];
                foreach ($units as $u) {
                    $unitExtUuid = $this->nullableTrimmedString($u['uuid'] ?? null);
                    $unitCode = trim((string) ($u['kode'] ?? ''));
                    $unitName = trim((string) ($u['nama'] ?? ''));
                    if ($unitCode === '' || $unitName === '') {
                        continue;
                    }

                    $unitType = trim((string) ($u['jenis'] ?? 'unit'));
                    $unitSatker = isset($u['kd_satker']) && $u['kd_satker'] !== '' ? (string) $u['kd_satker'] : null;

                    $unit = AgencyUnit::withTrashed()
                        ->when(
                            $unitExtUuid !== null,
                            static fn ($q) => $q->where('external_uuid', $unitExtUuid)->orWhere('code', $unitCode),
                            static fn ($q) => $q->where('code', $unitCode),
                        )
                        ->first();

                    if ($unit === null) {
                        $unit = new AgencyUnit;
                    } elseif ($unit->trashed()) {
                        $unit->restore();
                    }

                    $unit->fill([
                        'external_uuid' => $unitExtUuid,
                        'agency_id' => $agency->id,
                        'satker_code' => $unitSatker,
                        'code' => $unitCode,
                        'name' => $unitName,
                        'type' => $unitType,
                        'address' => $this->nullableTrimmedString($u['alamat'] ?? null),
                        'is_blud' => (bool) ($u['is_blud'] ?? false),
                        'effective_from' => $this->nullableTrimmedString($u['berlaku_mulai'] ?? null),
                        'effective_until' => $this->nullableTrimmedString($u['berlaku_sampai'] ?? null),
                    ]);
                    $unit->save();

                    if ($unitExtUuid !== null) {
                        $unitIdByExternalUuid[$unitExtUuid] = $unit->id;
                    }

                    $parentExtUuid = $this->nullableTrimmedString($u['parent_uuid'] ?? null);
                    if ($parentExtUuid !== null) {
                        $pendingParentLinks[] = [
                            'unit' => $unit,
                            'parent_external_uuid' => $parentExtUuid,
                        ];
                    }

                    $unitsSynced++;
                    $byUnitType[$unitType] = ($byUnitType[$unitType] ?? 0) + 1;
                }
            }

            foreach ($pendingParentLinks as $link) {
                $parentId = $unitIdByExternalUuid[$link['parent_external_uuid']] ?? null;
                if ($parentId !== null && $link['unit']->parent_id !== $parentId) {
                    $link['unit']->update(['parent_id' => $parentId]);
                }
            }

            return [
                'agencies_synced' => $agenciesSynced,
                'units_synced' => $unitsSynced,
                'by_agency_type' => $byAgencyType,
                'by_unit_type' => $byUnitType,
            ];
        });
    }

    private function nullableTrimmedString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
