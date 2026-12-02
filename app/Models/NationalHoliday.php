<?php

namespace App\Models;

use Database\Factories\NationalHolidayFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'country_code',
    'name',
    'starts_on',
    'ends_on',
    'year',
    'total_days',
    'is_active',
    'source',
    'source_url',
    'created_by',
    'updated_by',
])]
class NationalHoliday extends Model
{
    /** @use HasFactory<NationalHolidayFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'year' => 'integer',
            'total_days' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
