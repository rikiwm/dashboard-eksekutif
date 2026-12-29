<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\FlagshipProgram\Models\FlagshipProgram;
use App\Domains\FlagshipProgram\Models\ProgramActivation;
use App\Domains\Organization\Models\Agency;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;

final class FlagshipProgramSeeder extends Seeder
{
    public function run(): void
    {
        $path = database_path('seeders/data/progul_padang.json');
        if (! File::exists($path)) {
            throw new RuntimeException("Progul snapshot file not found at {$path}");
        }

        $decoded = json_decode(File::get($path), true);
        if (! is_array($decoded) || ! is_array($decoded['progul'] ?? null) || ! is_array($decoded['activations'] ?? null)) {
            throw new RuntimeException("Invalid JSON structure in {$path}");
        }

        $agencyIdByCode = Agency::query()->pluck('id', 'code')->all();
        if ($agencyIdByCode === []) {
            throw new RuntimeException('Agencies must be seeded before FlagshipProgramSeeder runs.');
        }

        $fallbackAgencyId = reset($agencyIdByCode);

        DB::transaction(function () use ($decoded, $agencyIdByCode, $fallbackAgencyId): void {
            $progulByExternalId = [];

            foreach ($decoded['progul'] as $item) {
                $extUuid = trim((string) $item['uuid']);
                $extId = (int) $item['external_id'];
                $code = trim((string) $item['kode']);
                $leadAgencyId = $agencyIdByCode[$item['lead_agency_code'] ?? ''] ?? $fallbackAgencyId;

                $program = FlagshipProgram::withTrashed()
                    ->where('external_uuid', $extUuid)
                    ->orWhere('code', $code)
                    ->first();

                if ($program === null) {
                    $program = new FlagshipProgram;
                } elseif ($program->trashed()) {
                    $program->restore();
                }

                $program->fill([
                    'external_uuid' => $extUuid,
                    'external_id' => $extId,
                    'code' => $code,
                    'fiscal_year' => 2026,
                    'start_year' => (int) ($item['tahun_mulai'] ?? 2025),
                    'end_year' => (int) ($item['tahun_selesai'] ?? 2029),
                    'sort_order' => (int) ($item['urutan'] ?? 0),
                    'name' => trim((string) $item['nama']),
                    'description' => $item['deskripsi'] ?? null,
                    'lead_agency_id' => $leadAgencyId,
                    'status' => ($item['is_active'] ?? true) ? 'active' : 'draft',
                    'is_public_published' => true,
                ]);
                $program->save();
                $program->agencies()->syncWithoutDetaching([
                    $leadAgencyId => ['role' => 'lead'],
                ]);

                $progulByExternalId[$extId] = $program;
            }

            foreach ($decoded['activations'] as $actItem) {
                $extUuid = trim((string) $actItem['uuid']);
                $extId = (int) $actItem['external_id'];
                $code = trim((string) $actItem['kode']);
                $progulExtId = (int) $actItem['progul_id'];
                $parentProgram = $progulByExternalId[$progulExtId] ?? null;

                if ($parentProgram === null) {
                    continue;
                }

                $agencyId = $agencyIdByCode[$actItem['agency_code'] ?? ''] ?? $parentProgram->lead_agency_id;

                $activation = ProgramActivation::withTrashed()
                    ->where('external_uuid', $extUuid)
                    ->orWhere('code', $code)
                    ->first();

                if ($activation === null) {
                    $activation = new ProgramActivation;
                } elseif ($activation->trashed()) {
                    $activation->restore();
                }

                $activation->fill([
                    'external_uuid' => $extUuid,
                    'external_id' => $extId,
                    'flagship_program_id' => $parentProgram->id,
                    'agency_id' => $agencyId,
                    'code' => $code,
                    'name' => trim((string) $actItem['nama']),
                    'description' => $actItem['deskripsi'] ?? null,
                    'sort_order' => (int) ($actItem['urutan'] ?? 0),
                    'is_active' => (bool) ($actItem['is_active'] ?? true),
                ]);
                $activation->save();
                $activation->agencies()->syncWithoutDetaching([
                    $agencyId => ['role' => 'lead'],
                ]);
                $parentProgram->agencies()->syncWithoutDetaching([
                    $agencyId => ['role' => $agencyId === $parentProgram->lead_agency_id ? 'lead' : 'supporting'],
                ]);
            }
        });
    }
}
