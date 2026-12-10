<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'year',
    'entitlement_days',
    'carry_over_max_days',
    'notes',
    'created_by',
    'updated_by',
])]
class AnnualLeavePolicy extends Model
{
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'entitlement_days' => 'decimal:1',
            'carry_over_max_days' => 'decimal:1',
        ];
    }

    public function balances(): HasMany
    {
        return $this->hasMany(EmployeeLeaveBalance::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
