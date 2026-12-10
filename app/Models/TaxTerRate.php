<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['ter_category', 'lower_bound', 'upper_bound', 'rate'])]
class TaxTerRate extends Model
{
    protected function casts(): array
    {
        return [
            'lower_bound' => 'integer',
            'upper_bound' => 'integer',
            'rate' => 'decimal:2',
        ];
    }
}
