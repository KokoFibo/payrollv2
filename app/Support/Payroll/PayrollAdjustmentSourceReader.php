<?php

namespace App\Support\Payroll;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PayrollAdjustmentSourceReader
{
    public function sourceDatabase(): string
    {
        $database = trim((string) config('database.source_database'));

        if ($database === '') {
            throw new RuntimeException('DB_SOURCE_DATABASE belum dikonfigurasi.');
        }

        return $database;
    }

    /**
     * @return Collection<int, object{
     *     source_id: int,
     *     source_employee_id: string,
     *     source_nip: int|null,
     *     tanggal: string,
     *     uang_makan: int|null,
     *     bonus_lain: int|null,
     *     baju_esd: int|null,
     *     gelas: int|null,
     *     sandal: int|null,
     *     seragam: int|null,
     *     sport_bra: int|null,
     *     hijab_instan: int|null,
     *     id_card_hilang: int|null,
     *     masker_hijau: int|null,
     *     potongan_lain: int|null,
     *     thr: int|null
     * }>
     */
    public function all(): Collection
    {
        $database = $this->sourceDatabase();

        return DB::table($database.'.bonuspotongans as bonus')
            ->leftJoin($database.'.karyawans as employee', 'employee.id', '=', 'bonus.karyawan_id')
            ->orderBy('bonus.id')
            ->get([
                'bonus.id as source_id',
                'bonus.karyawan_id as source_employee_id',
                'employee.id_karyawan as source_nip',
                'bonus.tanggal',
                'bonus.uang_makan',
                'bonus.bonus_lain',
                'bonus.baju_esd',
                'bonus.gelas',
                'bonus.sandal',
                'bonus.seragam',
                'bonus.sport_bra',
                'bonus.hijab_instan',
                'bonus.id_card_hilang',
                'bonus.masker_hijau',
                'bonus.potongan_lain',
                'bonus.thr',
            ]);
    }
}
