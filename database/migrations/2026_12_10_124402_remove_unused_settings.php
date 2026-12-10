<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $mutationLock = DB::table('settings')
            ->where('key', 'payroll.global_mutation_lock')
            ->value('value');

        if ($mutationLock !== null) {
            DB::table('settings')->updateOrInsert(
                ['key' => 'global_mutation_lock'],
                [
                    'group' => 'payroll',
                    'value' => $mutationLock,
                    'type' => 'boolean',
                    'label' => 'Kunci Semua Perubahan',
                    'updated_at' => now(),
                    'created_at' => now(),
                ],
            );
        }

        DB::table('settings')->whereIn('key', [
            'locale',
            'timezone',
            'cutoff_start_day',
            'cutoff_end_day',
            'pay_date',
            'work_start_time',
            'payroll.global_mutation_lock',
        ])->delete();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $now = now();
        $defaults = [
            ['locale', 'general', 'id', 'string', 'Bahasa'],
            ['timezone', 'general', 'Asia/Jakarta', 'string', 'Zona Waktu'],
            ['cutoff_start_day', 'payroll', '25', 'integer', 'Tanggal Awal Cutoff'],
            ['cutoff_end_day', 'payroll', '24', 'integer', 'Tanggal Akhir Cutoff'],
            ['pay_date', 'payroll', '25', 'integer', 'Tanggal Pembayaran'],
            ['work_start_time', 'attendance', '08:00', 'string', 'Jam Masuk'],
        ];

        foreach ($defaults as [$key, $group, $value, $type, $label]) {
            DB::table('settings')->updateOrInsert(
                ['key' => $key],
                [
                    'group' => $group,
                    'value' => $value,
                    'type' => $type,
                    'label' => $label,
                    'updated_at' => $now,
                    'created_at' => $now,
                ],
            );
        }
    }
};
