<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Applicant document metadata stored in the separate applicant database.
 */
#[Fillable(['id_karyawan', 'type', 'originalName', 'filename'])]
class ApplicantFile extends Model
{
    protected $connection = 'applicant';

    protected $table = 'applicantfiles';

    public function applicant(): BelongsTo
    {
        return $this->belongsTo(ApplicantData::class, 'id_karyawan', 'applicant_id');
    }
}
