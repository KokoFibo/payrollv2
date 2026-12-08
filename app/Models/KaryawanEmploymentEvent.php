<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KaryawanEmploymentEvent extends Model
{
    protected $fillable = [
        'karyawan_id',
        'operation_id',
        'event_type',
        'from_status',
        'to_status',
        'previous_join_date',
        'previous_resigned_at',
        'previous_blacklisted_at',
        'effective_at',
        'snapshot',
        'reason',
        'changed_by',
        'changed_at',
        'undo_deadline_at',
        'undone_at',
        'undone_by',
        'integration_status',
        'integration_response',
        'integration_error',
    ];

    protected function casts(): array
    {
        return [
            'previous_join_date' => 'date',
            'previous_resigned_at' => 'date',
            'previous_blacklisted_at' => 'date',
            'effective_at' => 'date',
            'snapshot' => 'array',
            'changed_at' => 'datetime',
            'undo_deadline_at' => 'datetime',
            'undone_at' => 'datetime',
            'integration_response' => 'array',
        ];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class);
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }

    public function undoneBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'undone_by');
    }
}
