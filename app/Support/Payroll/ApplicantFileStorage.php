<?php

namespace App\Support\Payroll;

use App\Models\ApplicantData;
use App\Models\ApplicantFile;
use App\Models\EmployeeFile;
use App\Models\Karyawan;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class ApplicantFileStorage
{
    public function sourceUrl(ApplicantFile $file): ?string
    {
        try {
            if (config('filesystems.disks.applicant_s3.visibility', 'private') === 'private') {
                return $this->sourceDisk()->temporaryUrl($file->filename, now()->addMinutes(10));
            }

            return $this->sourceDisk()->url($file->filename);
        } catch (\Throwable $exception) {
            report($exception);

            return null;
        }
    }

    public function payrollUrl(EmployeeFile $file, Karyawan $employee): ?string
    {
        try {
            $path = $this->resolveEmployeeFilePath($file, $employee);

            if ($path === null) {
                return null;
            }

            if (config('payroll.files.visibility', 'private') === 'private') {
                return $this->payrollDisk()->temporaryUrl(
                    $path,
                    now()->addMinutes((int) config('payroll.files.url_ttl_minutes', 10)),
                );
            }

            return $this->payrollDisk()->url($path);
        } catch (\Throwable $exception) {
            report($exception);

            return null;
        }
    }

    /**
     * @return Collection<int, array{file: ApplicantFile, path: string}>
     */
    public function copyApplicantFiles(ApplicantData $applicant, Karyawan $employee, string $companyCode): Collection
    {
        $source = $this->sourceDisk();
        $destination = $this->payrollDisk();
        $copied = collect();

        foreach ($applicant->files()->orderBy('id')->get() as $applicantFile) {
            if (! $source->exists($applicantFile->filename)) {
                throw new RuntimeException("File applicant {$applicantFile->filename} tidak ditemukan.");
            }

            $extension = strtolower(pathinfo($applicantFile->filename, PATHINFO_EXTENSION)) ?: 'bin';
            $type = $applicantFile->type ?: 'lainnya';
            $path = $this->employeeFileDirectory($employee, $companyCode)
                ."/{$type}-".Str::lower(Str::random(20)).".{$extension}";
            $stream = $source->readStream($applicantFile->filename);

            if (! is_resource($stream)) {
                throw new RuntimeException("File applicant {$applicantFile->filename} tidak dapat dibaca.");
            }

            try {
                $written = $destination->writeStream($path, $stream, [
                    'visibility' => config('payroll.files.visibility', 'private'),
                ]);
            } finally {
                fclose($stream);
            }

            if (! $written) {
                throw new RuntimeException("File applicant {$applicantFile->filename} gagal disalin.");
            }

            $copied->push(['file' => $applicantFile, 'path' => $path]);
        }

        return $copied;
    }

    /**
     * @param  iterable<int, array{file: ApplicantFile, path: string}>  $copied
     * @return list<EmployeeFile>
     */
    public function recordsFor(iterable $copied, Karyawan $employee): array
    {
        $records = [];

        foreach ($copied as $item) {
            $file = $item['file'];
            $extension = strtolower(pathinfo($file->filename, PATHINFO_EXTENSION));
            $records[] = EmployeeFile::query()->create([
                'karyawan_id' => $employee->id,
                'type' => $file->type ?: 'lainnya',
                'original_name' => $file->originalName,
                'path' => $item['path'],
                'mime_type' => match ($extension) {
                    'pdf' => 'application/pdf',
                    'webp' => 'image/webp',
                    'jpg', 'jpeg' => 'image/jpeg',
                    'png' => 'image/png',
                    default => 'application/octet-stream',
                },
                'file_size' => $this->payrollDisk()->size($item['path']),
                'source' => 'applicant',
                'source_file_id' => $file->id,
            ]);
        }

        return $records;
    }

    public function storeEmployeeFile(
        UploadedFile $upload,
        string $type,
        Karyawan $employee,
        string $companyCode,
    ): EmployeeFile {
        $stored = $this->putEmployeeUpload($upload, $type, $employee, $companyCode);

        return EmployeeFile::query()->create([
            'karyawan_id' => $employee->id,
            ...$stored,
            'type' => $type,
            'source' => 'admin',
            'source_file_id' => null,
        ]);
    }

    public function replaceEmployeeFile(
        UploadedFile $upload,
        EmployeeFile $file,
        Karyawan $employee,
        string $companyCode,
    ): EmployeeFile {
        $oldPath = $this->resolveEmployeeFilePath($file, $employee) ?? $file->path;
        $stored = $this->putEmployeeUpload($upload, $file->type, $employee, $companyCode);

        try {
            DB::transaction(function () use ($file, $stored): void {
                $file->update([
                    ...$stored,
                    'source' => 'admin',
                    'source_file_id' => null,
                ]);
            });
        } catch (\Throwable $exception) {
            $this->deletePayrollPaths([$stored['path']]);

            throw $exception;
        }

        $this->deletePayrollPaths([$oldPath]);

        return $file->fresh();
    }

    public function deleteEmployeeFile(EmployeeFile $file): void
    {
        $disk = $this->payrollDisk();

        if ($file->path !== '' && $disk->exists($file->path) && ! $disk->delete($file->path)) {
            throw new RuntimeException('File payroll gagal dihapus dari bucket.');
        }

        $file->delete();
    }

    public function deleteApplicantFiles(ApplicantData $applicant, string $companyCode): void
    {
        $disk = $this->sourceDisk();
        $paths = $applicant->files()->pluck('filename')->all();
        $directory = "Applicants/{$companyCode}/{$applicant->applicant_id}";

        if (! $disk->deleteDirectory($directory)) {
            throw new RuntimeException('Folder gambar applicant gagal dihapus dari bucket.');
        }

        foreach (array_filter($paths) as $path) {
            if ($disk->exists($path) && ! $disk->delete($path)) {
                throw new RuntimeException("File applicant {$path} gagal dihapus dari bucket.");
            }
        }
    }

    /**
     * @param  list<string>  $paths
     */
    public function deletePayrollPaths(array $paths): void
    {
        if ($paths === []) {
            return;
        }

        $this->payrollDisk()->delete($paths);
    }

    private function sourceDisk(): Filesystem
    {
        return Storage::disk('applicant_s3');
    }

    /**
     * @return array{
     *     original_name: string,
     *     path: string,
     *     mime_type: string,
     *     file_size: int
     * }
     */
    private function putEmployeeUpload(
        UploadedFile $upload,
        string $type,
        Karyawan $employee,
        string $companyCode,
    ): array {
        $directory = $this->employeeFileDirectory($employee, $companyCode);
        $extension = strtolower($upload->extension() ?: 'bin');
        $filename = "{$type}-".Str::lower(Str::random(20)).".{$extension}";
        $path = $this->payrollDisk()->putFileAs(
            $directory,
            $upload,
            $filename,
            ['visibility' => config('payroll.files.visibility', 'private')],
        );

        if (! is_string($path) || $path === '') {
            throw new RuntimeException('File payroll gagal disimpan ke bucket.');
        }

        return [
            'original_name' => mb_substr(basename($upload->getClientOriginalName()), 0, 255),
            'path' => $path,
            'mime_type' => $upload->getMimeType() ?: 'application/octet-stream',
            'file_size' => $upload->getSize(),
        ];
    }

    private function employeeFileDirectory(Karyawan $employee, string $companyCode): string
    {
        $reference = $this->employeeReference($employee);

        return "employees/{$companyCode}/{$reference}";
    }

    private function resolveEmployeeFilePath(EmployeeFile $file, Karyawan $employee): ?string
    {
        $disk = $this->payrollDisk();

        if ($disk->exists($file->path)) {
            return $file->path;
        }

        $filename = basename(str_replace('\\', '/', $file->path));
        $reference = preg_replace(
            '/[^A-Za-z0-9_-]/',
            '_',
            trim((string) $employee->id_file_karyawan),
        );

        if ($reference === null || $reference === '') {
            return null;
        }

        $prefix = trim((string) config('payroll.files.legacy_prefix', 'Applicants'), '/');
        $companyCode = trim((string) config('payroll.company_code', 'factory'), '/');
        $candidates = array_values(array_unique(array_filter([
            $filename !== '' ? "{$prefix}/{$reference}/{$filename}" : null,
            $filename !== ''
                ? "{$prefix}/{$companyCode}/{$reference}/{$filename}"
                : null,
        ])));

        foreach ($candidates as $path) {
            if ($disk->exists($path)) {
                return $path;
            }
        }

        return null;
    }

    private function employeeReference(Karyawan $employee): string
    {
        $reference = preg_replace(
            '/[^A-Za-z0-9_-]/',
            '_',
            trim((string) $employee->id_file_karyawan),
        );

        if ($reference === null || $reference === '') {
            throw new RuntimeException('id_file_karyawan karyawan belum tersedia.');
        }

        return $reference;
    }

    private function payrollDisk(): Filesystem
    {
        return Storage::disk('payroll_s3');
    }
}
