<?php

namespace App\Support\Payroll;

use App\Models\EmployeeFile;
use App\Models\Karyawan;
use App\Support\PayrollCompanyContext;
use Aws\S3\S3Client;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\AwsS3V3\AwsS3V3Adapter;
use RuntimeException;

class LegacyPayrollBucketCopyService
{
    public const SourceBucket = 'yifang-payroll';

    private const SourceIndexCacheKey = 'legacy_payroll_bucket_source_index';

    private ?S3Client $s3Client = null;

    public function __construct(
        private readonly PayrollCompanyContext $companies,
    ) {}

    public function eligibleEmployeeCount(): int
    {
        return Karyawan::withoutGlobalScopes()
            ->whereNotNull('id_file_karyawan')
            ->where('id_file_karyawan', '!=', '')
            ->count();
    }

    /**
     * @return array{
     *     source_bucket: string,
     *     total_employees: int,
     *     processed_employees: int,
     *     next_offset: int,
     *     has_more: bool,
     *     files_copied: int,
     *     files_skipped: int,
     *     employees_without_source: int,
     *     errors: list<array{nip: int, message: string}>
     * }
     */
    public function copyBatch(int $offset, int $limit, bool $refreshIndex = false): array
    {
        $companyCode = $this->companies->code();

        if ($companyCode === null) {
            throw new RuntimeException('PAYROLL_COMPANY_CODE belum dikonfigurasi.');
        }

        $source = $this->sourceDisk();
        $target = $this->targetDisk();
        $sourceIndex = $this->sourceIndex($source, $refreshIndex);
        $targetIndex = $this->targetIndex($target, $companyCode, $refreshIndex);
        $total = $this->eligibleEmployeeCount();
        $employees = Karyawan::withoutGlobalScopes()
            ->whereNotNull('id_file_karyawan')
            ->where('id_file_karyawan', '!=', '')
            ->orderBy('id')
            ->skip($offset)
            ->take($limit)
            ->get();
        $result = [
            'source_bucket' => self::SourceBucket,
            'total_employees' => $total,
            'processed_employees' => 0,
            'next_offset' => $offset,
            'has_more' => false,
            'files_copied' => 0,
            'files_skipped' => 0,
            'employees_without_source' => 0,
            'errors' => [],
        ];

        foreach ($employees as $employee) {
            try {
                $reference = $this->safePathSegment($employee->id_file_karyawan);
                $sourceFiles = $sourceIndex[$reference] ?? [];

                if ($sourceFiles === []) {
                    $result['employees_without_source']++;
                }

                foreach ($sourceFiles as $sourceFile) {
                    $sourcePath = $sourceFile['path'];
                    $filename = $sourceFile['filename'];

                    if ($filename === '') {
                        continue;
                    }

                    $targetPath = "employees/{$companyCode}/{$reference}/{$filename}";

                    if (isset($targetIndex[$targetPath])) {
                        $result['files_skipped']++;
                    } elseif ($this->copyObject($source, $target, $sourcePath, $targetPath)) {
                        $result['files_copied']++;
                        $targetIndex[$targetPath] = true;
                    }

                    $this->recordEmployeeFile($employee, $targetPath, $filename, $target);
                }
            } catch (\Throwable $exception) {
                report($exception);
                $result['errors'][] = [
                    'nip' => $employee->nip,
                    'message' => $exception->getMessage(),
                ];
            }

            $result['processed_employees']++;
        }

        $result['next_offset'] = $offset + $result['processed_employees'];
        $result['has_more'] = $result['processed_employees'] > 0
            && $result['next_offset'] < $total;
        Cache::put(
            $this->targetIndexCacheKey($companyCode),
            $targetIndex,
            now()->addHours(6),
        );

        return $result;
    }

    /**
     * Copy only the selected employee NIPs without scanning either bucket.
     *
     * @param  list<int>  $nips
     * @return array{
     *     source_bucket: string,
     *     total_employees: int,
     *     processed_employees: int,
     *     next_offset: int,
     *     has_more: bool,
     *     files_copied: int,
     *     files_skipped: int,
     *     employees_without_source: int,
     *     not_found_nips: list<int>,
     *     errors: list<array{nip: int, message: string}>
     * }
     */
    public function copySelected(array $nips): array
    {
        $companyCode = $this->companies->code();

        if ($companyCode === null) {
            throw new RuntimeException('PAYROLL_COMPANY_CODE belum dikonfigurasi.');
        }

        $nips = array_values(array_unique(array_map('intval', $nips)));
        $source = $this->sourceDisk();
        $target = $this->targetDisk();
        $employees = Karyawan::withoutGlobalScopes()
            ->whereIn('nip', $nips)
            ->whereNotNull('id_file_karyawan')
            ->where('id_file_karyawan', '!=', '')
            ->orderBy('nip')
            ->get();
        $foundNips = $employees
            ->pluck('nip')
            ->map(fn (mixed $nip): int => (int) $nip)
            ->all();
        $result = [
            'source_bucket' => self::SourceBucket,
            'total_employees' => $employees->count(),
            'processed_employees' => 0,
            'next_offset' => $employees->count(),
            'has_more' => false,
            'files_copied' => 0,
            'files_skipped' => 0,
            'employees_without_source' => 0,
            'not_found_nips' => array_values(array_diff($nips, $foundNips)),
            'errors' => [],
        ];
        $targetPaths = [];

        foreach ($employees as $employee) {
            try {
                $reference = $this->safePathSegment($employee->id_file_karyawan);
                $sourceFiles = $this->sourceFilesForReference($source, $reference);

                if ($sourceFiles === []) {
                    $result['employees_without_source']++;
                }

                foreach ($sourceFiles as $sourceFile) {
                    $targetPath = "employees/{$companyCode}/{$reference}/{$sourceFile['filename']}";

                    if (isset($targetPaths[$targetPath]) || $target->exists($targetPath)) {
                        $result['files_skipped']++;
                    } elseif ($this->copyObject(
                        $source,
                        $target,
                        $sourceFile['path'],
                        $targetPath,
                    )) {
                        $result['files_copied']++;
                    }

                    $targetPaths[$targetPath] = true;
                    $this->recordEmployeeFile(
                        $employee,
                        $targetPath,
                        $sourceFile['filename'],
                        $target,
                    );
                }
            } catch (\Throwable $exception) {
                report($exception);
                $result['errors'][] = [
                    'nip' => $employee->nip,
                    'message' => $exception->getMessage(),
                ];
            }

            $result['processed_employees']++;
        }

        return $result;
    }

    /**
     * @return array<string, list<array{path: string, filename: string}>>
     */
    private function sourceIndex(Filesystem $source, bool $refresh): array
    {
        if ($refresh) {
            Cache::forget(self::SourceIndexCacheKey);
        }

        return Cache::remember(
            self::SourceIndexCacheKey,
            now()->addHours(6),
            function () use ($source): array {
                $index = [];

                foreach ($source->allFiles('Applicants') as $path) {
                    $segments = array_values(array_filter(
                        explode('/', $path),
                        fn (string $segment): bool => $segment !== '',
                    ));

                    if (count($segments) < 3 || strcasecmp($segments[0], 'Applicants') !== 0) {
                        continue;
                    }

                    $reference = $this->safePathSegment($segments[1]);
                    $filename = $this->safeFilename(basename($path));

                    if ($filename === '') {
                        continue;
                    }

                    $index[$reference][] = [
                        'path' => $path,
                        'filename' => $filename,
                    ];
                }

                return $index;
            },
        );
    }

    /**
     * @return list<array{path: string, filename: string}>
     */
    private function sourceFilesForReference(Filesystem $source, string $reference): array
    {
        $files = [];

        foreach ($source->allFiles("Applicants/{$reference}") as $path) {
            $filename = $this->safeFilename(basename($path));

            if ($filename === '') {
                continue;
            }

            $files[] = ['path' => $path, 'filename' => $filename];
        }

        return $files;
    }

    /**
     * @return array<string, true>
     */
    private function targetIndex(
        Filesystem $target,
        string $companyCode,
        bool $refresh,
    ): array {
        $cacheKey = $this->targetIndexCacheKey($companyCode);

        if ($refresh) {
            Cache::forget($cacheKey);
        }

        return Cache::remember(
            $cacheKey,
            now()->addHours(6),
            function () use ($target, $companyCode): array {
                $index = [];

                foreach ($target->allFiles("employees/{$companyCode}") as $path) {
                    $index[$path] = true;
                }

                return $index;
            },
        );
    }

    private function targetIndexCacheKey(string $companyCode): string
    {
        return "legacy_payroll_bucket_target_index:{$companyCode}";
    }

    private function copyObject(
        Filesystem $source,
        Filesystem $target,
        string $sourcePath,
        string $targetPath,
    ): bool {
        if (
            $source->getAdapter() instanceof AwsS3V3Adapter
            && $target->getAdapter() instanceof AwsS3V3Adapter
        ) {
            $this->s3Client()->copyObject([
                'Bucket' => (string) config('filesystems.disks.payroll_s3.bucket'),
                'Key' => $targetPath,
                'CopySource' => S3Client::encodeKey(self::SourceBucket.'/'.$sourcePath),
            ]);

            return true;
        }

        $stream = $source->readStream($sourcePath);

        if (! is_resource($stream)) {
            throw new RuntimeException("File {$sourcePath} tidak dapat dibaca.");
        }

        try {
            $written = $target->writeStream($targetPath, $stream, [
                'visibility' => config('payroll.files.visibility', 'private'),
            ]);
        } finally {
            fclose($stream);
        }

        if (! $written) {
            throw new RuntimeException("File {$sourcePath} gagal disalin.");
        }

        return true;
    }

    private function s3Client(): S3Client
    {
        if ($this->s3Client instanceof S3Client) {
            return $this->s3Client;
        }

        $configuration = config('filesystems.disks.payroll_s3');
        $parameters = [
            'version' => 'latest',
            'region' => $configuration['region'] ?? 'ap-southeast-1',
        ];
        $key = $configuration['key'] ?? null;
        $secret = $configuration['secret'] ?? null;

        if (is_string($key) && $key !== '' && is_string($secret) && $secret !== '') {
            $parameters['credentials'] = [
                'key' => $key,
                'secret' => $secret,
            ];
        }

        if (! empty($configuration['endpoint'])) {
            $parameters['endpoint'] = $configuration['endpoint'];
            $parameters['use_path_style_endpoint'] = (bool) ($configuration['use_path_style_endpoint'] ?? false);
        }

        return $this->s3Client = new S3Client($parameters);
    }

    private function recordEmployeeFile(
        Karyawan $employee,
        string $path,
        string $filename,
        Filesystem $target,
    ): void {
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $size = $target->exists($path) ? $target->size($path) : null;

        EmployeeFile::query()->updateOrCreate(
            [
                'karyawan_id' => $employee->id,
                'path' => $path,
            ],
            [
                'type' => $this->documentType($filename),
                'original_name' => $filename,
                'mime_type' => match ($extension) {
                    'pdf' => 'application/pdf',
                    'webp' => 'image/webp',
                    'jpg', 'jpeg' => 'image/jpeg',
                    'png' => 'image/png',
                    default => 'application/octet-stream',
                },
                'file_size' => $size,
                'source' => 'legacy',
                'source_file_id' => null,
            ],
        );
    }

    private function documentType(string $filename): string
    {
        $normalized = strtolower(pathinfo($filename, PATHINFO_FILENAME));

        foreach (array_keys(config('payroll.employee_documents', [])) as $type) {
            if (preg_match('/^'.preg_quote($type, '/').'(?:[-_.]|$)/i', $normalized) === 1) {
                return $type;
            }
        }

        return 'lainnya';
    }

    private function safeFilename(string $filename): string
    {
        return preg_replace('/[^A-Za-z0-9._-]/', '_', trim($filename)) ?? '';
    }

    private function safePathSegment(string $value): string
    {
        $segment = preg_replace('/[^A-Za-z0-9_-]/', '_', trim($value));

        if ($segment === null || $segment === '') {
            throw new RuntimeException('id_file_karyawan tidak valid.');
        }

        return $segment;
    }

    private function sourceDisk(): Filesystem
    {
        return Storage::disk('legacy_payroll_s3');
    }

    private function targetDisk(): Filesystem
    {
        return Storage::disk('payroll_s3');
    }
}
