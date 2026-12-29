<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Organization\Actions\SyncOrganizationAction;
use Illuminate\Console\Command;

final class SyncOrganizationCommand extends Command
{
    protected $signature = 'org:sync
        {--url= : Override URL API organisasi}
        {--save-snapshot : Simpan hasil fetch ke database/seeders/data/organisasi_padang.json}';

    protected $description = 'Sinkronisasi data master OPD & Unit Kerja Kota Padang dari API publik';

    public function handle(SyncOrganizationAction $syncAction): int
    {
        $url = $this->option('url');
        $saveSnapshot = (bool) $this->option('save-snapshot');

        $this->info('Menghubungi API organisasi Kota Padang...');

        $summary = $syncAction->syncFromApi(
            is_string($url) && $url !== '' ? $url : null,
            $saveSnapshot,
        );

        $this->info(sprintf(
            'Sinkronisasi selesai: %d OPD dan %d Unit Kerja diproses.',
            $summary['agencies_synced'],
            $summary['units_synced'],
        ));

        if ($saveSnapshot) {
            $this->line('Snapshot JSON diperbarui di database/seeders/data/organisasi_padang.json');
        }

        return self::SUCCESS;
    }
}
