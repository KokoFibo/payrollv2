<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Payroll\LegacySalaryHistoryImportService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('salary-history:import-legacy {--actor= : Email Developer yang menjalankan import} {--apply : Tulis hasil import ke riwayat gaji}')]
#[Description('Import riwayat gaji dari tabel payrolls sistem lama')]
class ImportLegacySalaryHistory extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(LegacySalaryHistoryImportService $service): int
    {
        $actor = User::query()
            ->when(
                filled($this->option('actor')),
                fn ($query) => $query->where('email', $this->option('actor')),
                fn ($query) => $query->where('role', User::ROLE_DEVELOPER),
            )
            ->orderBy('id')
            ->first();

        if (! $actor instanceof User || (int) $actor->role !== User::ROLE_DEVELOPER) {
            $this->error('Developer actor tidak ditemukan. Gunakan --actor=email.');

            return self::FAILURE;
        }

        $result = $this->option('apply')
            ? $service->import($actor)
            : $service->preview();

        $this->table(
            ['Metrik', 'Nilai'],
            [
                ['Source database', $result['source_database']],
                ['Source tables', implode(', ', $result['source_tables'])],
                ['Source rows', $result['source_rows']],
                ['Matched employees', $result['matched_employees']],
                ['Matched rows', $result['matched_rows']],
                ['Unmatched rows', $result['unmatched_rows']],
                ['History rows', $result['history_rows']],
                ['Created', $result['created'] ?? 0],
                ['Updated', $result['updated'] ?? 0],
                ['Unchanged', $result['unchanged'] ?? 0],
            ],
        );

        if ($result['unmatched_nips'] !== []) {
            $this->warn('NIP tanpa karyawan target: '.implode(', ', $result['unmatched_nips']));
        }

        $this->info($this->option('apply')
            ? 'Import riwayat gaji selesai.'
            : 'Simulasi selesai. Jalankan dengan --apply untuk menyimpan.');

        return self::SUCCESS;
    }
}
