<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Organization\Actions\SyncOrganizationAction;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

final class OrganizationSeeder extends Seeder
{
    public function run(SyncOrganizationAction $syncAction): void
    {
        $syncLive = filter_var(env('SYNC_ORG_LIVE', false), FILTER_VALIDATE_BOOL)
            && ! app()->environment('testing');

        if ($syncLive) {
            try {
                $syncAction->syncFromApi();

                return;
            } catch (Throwable $e) {
                Log::warning('Live organization sync failed, falling back to local snapshot.', [
                    'message' => $e->getMessage(),
                ]);
            }
        }

        $snapshotPath = database_path('seeders/data/organisasi_padang.json');
        if (! File::exists($snapshotPath)) {
            throw new RuntimeException("Organization snapshot file not found at {$snapshotPath}");
        }

        $decoded = json_decode(File::get($snapshotPath), true);
        if (! is_array($decoded) || ! is_array($decoded['data'] ?? null)) {
            throw new RuntimeException("Invalid JSON structure in {$snapshotPath}");
        }

        $syncAction->syncFromPayload($decoded['data']);
    }
}
