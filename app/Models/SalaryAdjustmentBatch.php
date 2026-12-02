<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'original_filename',
    'file_checksum',
    'period_month',
    'total_rows',
    'changed_rows',
    'bonus_adjustments',
    'created_by',
    'applied_at',
])]
class SalaryAdjustmentBatch extends Model
{
    protected function casts(): array
    {
        return [
            'total_rows' => 'integer',
            'changed_rows' => 'integer',
            'bonus_adjustments' => 'integer',
            'applied_at' => 'datetime',
        ];
    }

    public function histories(): HasMany
    {
        return $this->hasMany(SalaryAdjustmentHistory::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
