<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'karyawan_id',
    'starts_on',
    'ends_on',
    'is_active',
    'reason',
    'notes',
    'created_by',
    'updated_by',
])]
class PayrollAttendanceExemption extends Model
{
    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeActiveOn(Builder $query, string $date): Builder
    {
        return $query->active()
            ->whereDate('starts_on', '<=', $date)
            ->where(function (Builder $query) use ($date): void {
                $query->whereNull('ends_on')
                    ->orWhereDate('ends_on', '>=', $date);
            });
    }

    public function scopeCoveringPeriod(
        Builder $query,
        string $startsOn,
        string $endsOn,
    ): Builder {
        return $query->active()
            ->whereDate('starts_on', '<=', $startsOn)
            ->where(function (Builder $query) use ($endsOn): void {
                $query->whereNull('ends_on')
                    ->orWhereDate('ends_on', '>=', $endsOn);
            });
    }

    public function scopeOverlapping(
        Builder $query,
        string $startsOn,
        ?string $endsOn,
    ): Builder {
        return $query->active()
            ->whereDate('starts_on', '<=', $endsOn ?? '9999-12-31')
            ->where(function (Builder $query) use ($startsOn): void {
                $query->whereNull('ends_on')
                    ->orWhereDate('ends_on', '>=', $startsOn);
            });
    }
}
