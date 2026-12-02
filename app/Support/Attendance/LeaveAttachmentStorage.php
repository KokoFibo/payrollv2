<?php

namespace App\Support\Attendance;

use App\Models\LeaveRequest;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class LeaveAttachmentStorage
{
    /**
     * @return array{path: string, name: string}
     */
    public function store(UploadedFile $file, LeaveRequest $leaveRequest): array
    {
        $extension = mb_strtolower($file->extension() ?: 'bin');
        $path = $file->storeAs(
            "leave-attachments/{$leaveRequest->id}",
            Str::uuid().'.'.$extension,
            'payroll_s3',
        );

        if (! is_string($path) || $path === '') {
            throw new RuntimeException('Lampiran pengajuan gagal disimpan.');
        }

        return [
            'path' => $path,
            'name' => $file->getClientOriginalName(),
        ];
    }

    public function delete(?string $path): void
    {
        if ($path !== null && $path !== '') {
            $this->disk()->delete($path);
        }
    }

    public function url(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        try {
            return $this->disk()->temporaryUrl(
                $path,
                now()->addMinutes((int) config('payroll.files.url_ttl_minutes', 10)),
            );
        } catch (Throwable) {
            return null;
        }
    }

    private function disk(): Filesystem
    {
        return Storage::disk('payroll_s3');
    }
}
