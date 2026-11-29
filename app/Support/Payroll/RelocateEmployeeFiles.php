<?php

namespace App\Support\Payroll;

use App\Models\Karyawan;
use App\Support\PayrollCompanyContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class RelocateEmployeeFiles extends Command
{
    protected $signature = 'payroll:relocate-employee-files {--dry-run : Tampilkan perubahan tanpa menyalin file}';

    protected $description = 'Pindahkan file employee ke folder PAYROLL_COMPANY_CODE/id_file_karyawan';

    public function handle(PayrollCompanyContext $companies): int
    {
        $companyCode = $companies->code();

        if ($companyCode === null) {
            $this->error('PAYROLL_COMPANY_CODE belum dikonfigurasi.');

            return self::FAILURE;
        }

        $disk = Storage::disk('payroll_s3');
        $applicantDatabase = DB::connection('applicant');
        $dryRun = (bool) $this->option('dry-run');
        $moved = 0;

        foreach (Karyawan::withoutGlobalScopes()->whereNotNull('source_applicant_id')->lazyById() as $employee) {
            $applicantId = $applicantDatabase
                ->table('applicantdatas')
                ->where('id', $employee->source_applicant_id)
                ->value('applicant_id');

            if (! is_string($applicantId) || trim($applicantId) === '') {
                $this->warn("Applicant untuk employee {$employee->id} tidak ditemukan.");

                continue;
            }

            if (! $dryRun && $employee->id_file_karyawan !== $applicantId) {
                $employee->forceFill(['id_file_karyawan' => $applicantId])->save();
            }

            foreach ($employee->files()->orderBy('id')->get() as $file) {
                $sourcePath = $file->path;
                $target = "employees/{$companyCode}/{$applicantId}/".basename($sourcePath);

                if ($sourcePath === $target) {
                    continue;
                }

                $this->line("{$sourcePath} -> {$target}");

                if ($dryRun) {
                    continue;
                }

                if (! $disk->exists($target)) {
                    $stream = $disk->readStream($sourcePath);

                    if (! is_resource($stream)) {
                        throw new RuntimeException("File {$sourcePath} tidak dapat dibaca dari bucket payroll.");
                    }

                    try {
                        $written = $disk->writeStream($target, $stream, [
                            'visibility' => config('payroll.files.visibility', 'private'),
                        ]);
                    } finally {
                        fclose($stream);
                    }

                    if (! $written) {
                        throw new RuntimeException("File {$sourcePath} gagal disalin ke {$target}.");
                    }
                }

                DB::transaction(function () use ($file, $target): void {
                    $file->update(['path' => $target]);
                });

                if ($disk->exists($sourcePath)) {
                    $disk->delete($sourcePath);
                }

                $moved++;
            }
        }

        $this->info($dryRun
            ? 'Pemeriksaan selesai. Tidak ada file yang diubah.'
            : "Selesai. {$moved} file dipindahkan.");

        return self::SUCCESS;
    }
}
