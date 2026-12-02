<?php

namespace App\Models;

use App\Enums\ApplicantStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Applicant record stored in the separate applicant database.
 */
#[Fillable([
    'company_id',
    'applicant_id',
    'email',
    'nama',
    'hp',
    'telp',
    'tempat_lahir',
    'tgl_lahir',
    'gender',
    'status_pernikahan',
    'golongan_darah',
    'agama',
    'etnis',
    'ptkp',
    'nama_contact_darurat',
    'contact_darurat_1',
    'hubungan_1',
    'nama_contact_darurat_2',
    'contact_darurat_2',
    'hubungan_2',
    'jenis_identitas',
    'no_identitas',
    'alamat_identitas',
    'alamat_tinggal_sekarang',
    'nama_bank',
    'nomor_rekening',
    'no_npwp',
    'pendidikan',
    'jurusan',
    'nama_kampus',
    'status',
    'recruitment_status',
])]
class ApplicantData extends Model
{
    protected $connection = 'applicant';

    protected $table = 'applicantdatas';

    protected function casts(): array
    {
        return [
            'tgl_lahir' => 'date',
            'email_verified_at' => 'datetime',
            'status' => 'integer',
            'recruitment_status' => ApplicantStatus::class,
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(ApplicantCompany::class, 'company_id');
    }

    public function files(): HasMany
    {
        return $this->hasMany(ApplicantFile::class, 'id_karyawan', 'applicant_id');
    }

    public function scopeForCompanyCode(Builder $query, string $code): Builder
    {
        return $query->whereIn(
            'company_id',
            ApplicantCompany::query()->select('id')->where('code', $code),
        );
    }
}
