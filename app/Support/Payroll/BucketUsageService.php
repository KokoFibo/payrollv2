<?php

namespace App\Support\Payroll;

use Aws\S3\S3Client;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

class BucketUsageService
{
    /**
     * @return array{
     *     buckets: list<array{
     *         key: string,
     *         label: string,
     *         bucket: string|null,
     *         objects: int,
     *         bytes: int,
     *         formatted: string,
     *         error: string|null
     *     }>,
     *     total_bytes: int,
     *     total_formatted: string
     * }
     */
    public function all(bool $refresh = false): array
    {
        $definitions = [
            'applicant_s3' => 'Applicant',
            'payroll_s3' => 'Payroll',
            'legacy_payroll_s3' => 'Yifang Payroll (source)',
        ];
        $buckets = [];
        $totalBytes = 0;

        foreach ($definitions as $disk => $label) {
            $configuration = config("filesystems.disks.{$disk}", []);
            $bucket = isset($configuration['bucket']) && is_string($configuration['bucket'])
                ? $configuration['bucket']
                : null;
            $cacheKey = "developer_bucket_usage:{$disk}:{$bucket}";

            if ($refresh) {
                Cache::forget($cacheKey);
            }

            $usage = Cache::remember(
                $cacheKey,
                now()->addMinutes(5),
                fn (): array => $this->diskUsage($disk, $bucket),
            );
            $totalBytes += $usage['bytes'];
            $buckets[] = [
                'key' => $disk,
                'label' => $label,
                'bucket' => $bucket,
                ...$usage,
            ];
        }

        return [
            'buckets' => $buckets,
            'total_bytes' => $totalBytes,
            'total_formatted' => $this->formatBytes($totalBytes),
        ];
    }

    /**
     * @return array{objects: int, bytes: int, formatted: string, error: string|null}
     */
    private function diskUsage(string $disk, ?string $bucket): array
    {
        if ($bucket === null || trim($bucket) === '') {
            return [
                'objects' => 0,
                'bytes' => 0,
                'formatted' => '0 B',
                'error' => "Bucket untuk disk {$disk} belum dikonfigurasi.",
            ];
        }

        try {
            $objects = 0;
            $bytes = 0;

            foreach ($this->client($disk)->getPaginator('ListObjectsV2', [
                'Bucket' => $bucket,
                'FetchOwner' => false,
            ]) as $page) {
                foreach ($page['Contents'] ?? [] as $object) {
                    $objects++;
                    $bytes += (int) ($object['Size'] ?? 0);
                }
            }

            return [
                'objects' => $objects,
                'bytes' => $bytes,
                'formatted' => $this->formatBytes($bytes),
                'error' => null,
            ];
        } catch (\Throwable $exception) {
            report($exception);

            return [
                'objects' => 0,
                'bytes' => 0,
                'formatted' => '0 B',
                'error' => $exception->getMessage(),
            ];
        }
    }

    private function client(string $disk): S3Client
    {
        $configuration = config("filesystems.disks.{$disk}");

        if (! is_array($configuration)) {
            throw new RuntimeException("Konfigurasi disk {$disk} tidak ditemukan.");
        }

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

        return new S3Client($parameters);
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes <= 0) {
            return '0 B';
        }

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $power = min((int) floor(log($bytes, 1024)), count($units) - 1);
        $value = $bytes / (1024 ** $power);

        return number_format($value, $power === 0 ? 0 : 2, '.', ',').' '.$units[$power];
    }
}
