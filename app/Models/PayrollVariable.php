<?php

namespace App\Models;

use Database\Factories\PayrollVariableFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['type', 'name'])]
class PayrollVariable extends Model
{
    /** @use HasFactory<PayrollVariableFactory> */
    use HasFactory;

    public const TYPES = PayrollAdjustment::TYPES;

    public function adjustments(): HasMany
    {
        return $this->hasMany(PayrollAdjustment::class);
    }
}
