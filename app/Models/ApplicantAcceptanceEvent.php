<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApplicantAcceptanceEvent extends Model
{
    protected $fillable = [
        'operation_id',
        'applicant_id',
        'applicant_label',
        'previous_status',
        'employee_id',
        'employee_nip',
        'presensi_user_id',
        'employee_created',
        'presensi_account_created',
        'copied_file_paths',
        'integration_status',
        'integration_response',
        'integration_error',
        'accepted_by',
        'accepted_at',
        'undo_deadline_at',
        'undone_at',
        'undone_by',
    ];

    protected function casts(): array
    {
        return [
            'employee_created' => 'boolean',
            'presensi_account_created' => 'boolean',
            'copied_file_paths' => 'array',
            'integration_response' => 'array',
            'accepted_at' => 'datetime',
            'undo_deadline_at' => 'datetime',
            'undone_at' => 'datetime',
        ];
    }

    public function acceptedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accepted_by');
    }

    public function undoneBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'undone_by');
    }
}
