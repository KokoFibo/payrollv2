<?php

namespace App\Support\Payroll;

use App\Enums\ApplicantStatus;
use App\Enums\KaryawanStatus;
use App\Models\ApplicantData;
use App\Models\Etnis;
use App\Models\Karyawan;
use App\Models\User;
use App\Support\PayrollAuditService;
use App\Support\PayrollCompanyContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ApplicantAcceptanceService
{
    public function __construct(
        private readonly PayrollCompanyContext $companies,
        private readonly ApplicantFileStorage $files,
        private readonly EmployeeDocumentStorage $documents,
        private readonly PayrollAuditService $audit,
    ) {}

    public function accept(ApplicantData $applicant, User $actor): Karyawan
    {
        $companyCode = $this->companies->code();
        $applicant->loadMissing(['company', 'files']);

        if (
            $companyCode === null
            || $applicant->company?->code !== $companyCode
        ) {
            throw ValidationException::withMessages([
                'status' => 'Applicant bukan milik perusahaan payroll yang aktif.',
            ]);
        }

        $this->assertApplicantHasNoPriorExit($applicant);

        $acceptedOn = now()->toDateString();
        $existing = Karyawan::withoutGlobalScopes()
            ->where('source_applicant_id', $applicant->id)
            ->first();

        if ($existing instanceof Karyawan) {
            $existing->forceFill([
                'id_file_karyawan' => $existing->id_file_karyawan ?: $applicant->applicant_id,
                'tanggal_bergabung' => $existing->tanggal_bergabung ?: $acceptedOn,
            ])->save();
            $applicant->forceFill([
                'recruitment_status' => ApplicantStatus::Accepted,
            ])->save();

            return $existing;
        }

        if (trim((string) $applicant->nama) === '') {
            throw ValidationException::withMessages([
                'name' => 'Nama applicant wajib diisi sebelum status diterima.',
            ]);
        }

        if (trim((string) $applicant->nama_ibu_kandung) === '') {
            throw ValidationException::withMessages([
                'status' => 'Nama ibu kandung applicant wajib diisi sebelum status diterima.',
            ]);
        }

        $email = mb_strtolower(trim((string) $applicant->email));
        $emailExists = Karyawan::withoutGlobalScopes()
            ->whereRaw('LOWER(email) = ?', [$email])
            ->exists();

        if ($emailExists) {
            throw ValidationException::withMessages([
                'email' => 'Email applicant sudah digunakan oleh karyawan lain.',
            ]);
        }

        $copied = collect();
        $employee = null;

        try {
            DB::transaction(function () use (
                $applicant,
                $acceptedOn,
                $companyCode,
                $email,
                &$copied,
                &$employee,
            ): void {
                $employee = Karyawan::withoutGlobalScopes()->create([
                    'source_applicant_id' => $applicant->id,
                    'id_file_karyawan' => $applicant->applicant_id,
                    'nip' => karyawan_next_nip(),
                    'nama' => $applicant->nama,
                    'nama_ibu_kandung' => $applicant->nama_ibu_kandung,
                    'email' => $email,
                    'hp' => $applicant->hp,
                    'telepon' => $applicant->telp,
                    'tempat_lahir' => $applicant->tempat_lahir,
                    'tanggal_lahir' => $applicant->tgl_lahir,
                    'gender' => $applicant->gender,
                    'status_pernikahan' => $applicant->status_pernikahan,
                    'golongan_darah' => $applicant->golongan_darah,
                    'agama' => $applicant->agama,
                    'etnis_id' => $this->etnisId($applicant->etnis),
                    'jenis_identitas' => $this->identityType($applicant->jenis_identitas),
                    'no_identitas' => $applicant->no_identitas,
                    'alamat_identitas' => $applicant->alamat_identitas,
                    'alamat_tinggal_sekarang' => $applicant->alamat_tinggal_sekarang,
                    'status_karyawan' => KaryawanStatus::Pkwt,
                    'tanggal_bergabung' => $acceptedOn,
                    'company_id' => null,
                    'ptkp' => $applicant->ptkp,
                    'nama_contact_darurat' => $applicant->nama_contact_darurat,
                    'contact_darurat_1' => $applicant->contact_darurat_1,
                    'hubungan_1' => $applicant->hubungan_1,
                    'nama_contact_darurat_2' => $applicant->nama_contact_darurat_2,
                    'contact_darurat_2' => $applicant->contact_darurat_2,
                    'hubungan_2' => $applicant->hubungan_2,
                    'pendidikan' => $applicant->pendidikan,
                    'jurusan' => $applicant->jurusan,
                    'nama_kampus' => $applicant->nama_kampus,
                    'tanggal_update' => now()->toDateString(),
                ]);

                $copied = $this->files->copyApplicantFiles($applicant, $employee, $companyCode);
                $this->documents->forgetFor($employee);
            });

            $applicant->forceFill([
                'recruitment_status' => ApplicantStatus::Accepted,
            ])->save();

            $this->audit->record(
                eventType: 'applicant_accepted',
                subjectType: 'applicant',
                subjectId: $applicant->id,
                subjectLabel: "{$applicant->applicant_id} - {$applicant->nama}",
                metadata: ['employee_id' => $employee->id],
                employee: $employee,
                actor: $actor,
            );

            return $employee;
        } catch (\Throwable $exception) {
            $this->files->deletePayrollPaths($copied->pluck('path')->all());

            if ($employee instanceof Karyawan) {
                Karyawan::withoutGlobalScopes()->whereKey($employee->id)->delete();
            }

            throw $exception;
        }
    }

    private function assertApplicantHasNoPriorExit(ApplicantData $applicant): void
    {
        $identityNumber = trim((string) $applicant->no_identitas);

        if ($identityNumber === '') {
            throw ValidationException::withMessages([
                'status' => 'NIK applicant wajib diisi sebelum status diterima.',
            ]);
        }

        $identityHash = karyawan_blind_index($identityNumber);
        $matches = Karyawan::query()
            ->where('no_identitas_hash', $identityHash)
            ->where(function ($query): void {
                $query->whereIn('status_karyawan', [
                    KaryawanStatus::Resigned->value,
                    KaryawanStatus::Blacklist->value,
                ])
                    ->orWhereNotNull('tanggal_resigned')
                    ->orWhereNotNull('tanggal_blacklist');
            })
            ->get();

        /** @var Karyawan|null $match */
        $match = $matches
            ->sortBy(fn (Karyawan $employee): int => $employee->status_karyawan === KaryawanStatus::Blacklist ? 0 : 1)
            ->first();

        if (! $match instanceof Karyawan) {
            return;
        }

        $isBlacklist = $match->status_karyawan === KaryawanStatus::Blacklist
            || $match->tanggal_blacklist !== null;
        $statusLabel = $isBlacklist ? 'Blacklist' : 'Resigned';
        $exitDate = $isBlacklist ? $match->tanggal_blacklist : $match->tanggal_resigned;

        throw ValidationException::withMessages([
            'status' => sprintf(
                'Applicant tidak dapat diterima. NIK ini tercatat pada karyawan %s (NIP %s) dengan status %s%s.',
                $match->nama,
                $match->nip,
                $statusLabel,
                $exitDate ? ' tanggal '.$exitDate->format('d-m-Y') : '',
            ),
        ]);
    }

    private function etnisId(?string $name): ?int
    {
        $name = trim((string) $name);

        if ($name === '') {
            return null;
        }

        $existing = Etnis::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();

        return ($existing ?? Etnis::query()->create(['name' => $name]))->id;
    }

    private function identityType(?string $type): ?string
    {
        return match (mb_strtolower(trim((string) $type))) {
            'ktp' => 'KTP',
            'passport', 'paspor' => 'Paspor',
            'sim' => 'SIM',
            default => $type,
        };
    }
}
