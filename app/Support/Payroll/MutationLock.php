<?php

namespace App\Support\Payroll;

use App\Models\Setting;

class MutationLock
{
    public function locked(): bool
    {
        return (bool) (int) (
            Setting::query()->where('key', 'payroll.global_mutation_lock')->value('value')
            ?? 0
        );
    }

    public function update(bool $locked): void
    {
        Setting::query()->updateOrCreate(
            ['key' => 'payroll.global_mutation_lock'],
            [
                'group' => 'payroll',
                'value' => $locked ? '1' : '0',
                'type' => 'boolean',
                'label' => 'Kunci Semua Perubahan',
            ],
        );
    }

}
