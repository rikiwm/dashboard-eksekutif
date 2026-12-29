<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;

final class SipdNomenclatureSeeder extends Seeder
{
    private const array LEVEL_ORDER = [
        'urusan',
        'bidang',
        'program',
        'kegiatan',
        'sub_kegiatan',
    ];

    public function run(): void
    {
        $path = database_path('seeders/data/nomenklatur_sipd.json');
        if (! File::exists($path)) {
            $path = base_path('nomenklatur_sipd.json');
        }
        if (! File::exists($path)) {
            throw new RuntimeException('File nomenklatur_sipd.json tidak ditemukan.');
        }

        $rows = json_decode(File::get($path), true);
        if (! is_array($rows)) {
            throw new RuntimeException("Format JSON tidak valid pada {$path}");
        }

        $extIdToUuid = [];
        foreach ($rows as $row) {
            if (isset($row['id'], $row['uuid'])) {
                $extIdToUuid[(int) $row['id']] = (string) $row['uuid'];
            }
        }

        $now = now()->toDateTimeString();
        $grouped = array_fill_keys(self::LEVEL_ORDER, []);

        foreach ($rows as $row) {
            $level = trim((string) ($row['level'] ?? ''));
            if (! array_key_exists($level, $grouped)) {
                continue;
            }

            $code = trim((string) ($row['kode'] ?? ''));
            $name = trim((string) ($row['nama'] ?? ''));
            if ($code === '' || $name === '') {
                continue;
            }

            $parts = explode('.', $code);
            $urusanCode = $parts[0] ?? null;
            $bidangCode = count($parts) >= 2 ? "{$parts[0]}.{$parts[1]}" : null;

            $isReguler = true;
            if ($level === 'kegiatan' || $level === 'sub_kegiatan') {
                $isReguler = ($parts[3] ?? null) === '2';
            } else {
                $lower = mb_strtolower($name);
                if (
                    str_contains($lower, 'otonomi khusus')
                    || str_contains($lower, 'keistimewaan yogyakarta')
                    || str_contains($lower, 'orang asli papua')
                ) {
                    $isReguler = false;
                }
            }

            $parentExtId = $row['parent_id'] ?? null;
            $parentUuid = $parentExtId !== null ? ($extIdToUuid[(int) $parentExtId] ?? null) : null;

            $grouped[$level][] = [
                'id' => (string) $row['uuid'],
                'external_id' => isset($row['id']) ? (int) $row['id'] : null,
                'parent_id' => $parentUuid,
                'fiscal_year' => (int) ($row['tahun'] ?? 2027),
                'level' => $level,
                'code' => $code,
                'urusan_code' => $urusanCode,
                'bidang_code' => $bidangCode,
                'name' => $name,
                'performance_desc' => isset($row['kinerja']) && $row['kinerja'] !== '' ? trim((string) $row['kinerja']) : null,
                'indicator_name' => isset($row['indikator']) && $row['indikator'] !== '' ? trim((string) $row['indikator']) : null,
                'unit' => isset($row['satuan']) && $row['satuan'] !== '' ? trim((string) $row['satuan']) : null,
                'is_reguler_kabkota' => $isReguler,
                'is_active' => (bool) ($row['is_active'] ?? true),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $updateColumns = [
            'external_id',
            'parent_id',
            'fiscal_year',
            'level',
            'code',
            'urusan_code',
            'bidang_code',
            'name',
            'performance_desc',
            'indicator_name',
            'unit',
            'is_reguler_kabkota',
            'is_active',
            'updated_at',
        ];

        DB::transaction(function () use ($grouped, $updateColumns): void {
            foreach (self::LEVEL_ORDER as $level) {
                foreach (array_chunk($grouped[$level], 1000) as $chunk) {
                    DB::table('sipd_nomenclatures')->upsert($chunk, ['id'], $updateColumns);
                }
            }
        });
    }
}
