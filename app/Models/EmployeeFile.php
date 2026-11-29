<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'karyawan_id',
    'type',
    'original_name',
    'path',
    'mime_type',
    'file_size',
    'source',
    'source_file_id',
])]
class EmployeeFile extends Model
{
    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
            'source_file_id' => 'integer',
        ];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class);
    }
}
