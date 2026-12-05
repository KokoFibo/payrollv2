<?php

namespace Database\Seeders;

use App\Models\NationalHoliday;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

class NationalHolidaySeeder extends Seeder
{
    private const FIRST_SEED_DATE = '2026-10-01';

    public function run(): void
    {
        $firstSeedDate = CarbonImmutable::parse(self::FIRST_SEED_DATE);

        foreach ($this->holidays() as $holiday) {
            $startsOn = CarbonImmutable::parse($holiday['starts_on']);

            if ($startsOn->lt($firstSeedDate)) {
                continue;
            }

            $endsOn = CarbonImmutable::parse($holiday['ends_on'] ?? $holiday['starts_on']);

            NationalHoliday::query()->updateOrCreate(
                [
                    'country_code' => 'ID',
                    'starts_on' => $startsOn->toDateString(),
                    'ends_on' => $endsOn->toDateString(),
                ],
                [
                    'name' => $holiday['name'],
                    'year' => $startsOn->year,
                    'total_days' => $startsOn->diffInDays($endsOn) + 1,
                    'is_active' => true,
                    'source' => $holiday['source'],
                    'source_url' => $holiday['source_url'],
                ],
            );
        }
    }

    /**
     * @return list<array{name: string, starts_on: string, ends_on?: string, source: string, source_url: string}>
     */
    private function holidays(): array
    {
        $source2026 = 'Kemenko PMK - Hari Libur Nasional 2026';
        $url2026 = 'https://kemenkopmk.go.id/node/5862';
        $source2027 = 'Kemenag - Hari Libur Nasional 2027';
        $url2027 = 'https://kemenag.go.id/nasional/terbit-skb-3-menteri-berikut-daftar-libur-nasional-dan-cuti-bersama-2027-xjNBM';
        $withSource = fn (array $holiday, string $source, string $url): array => [
            ...$holiday,
            'source' => $source,
            'source_url' => $url,
        ];

        return [
            $withSource(['name' => 'Tahun Baru 2026 Masehi', 'starts_on' => '2026-01-01'], $source2026, $url2026),
            $withSource(['name' => 'Isra Mikraj Nabi Muhammad SAW 1447 H', 'starts_on' => '2026-01-16'], $source2026, $url2026),
            $withSource(['name' => 'Tahun Baru Imlek 2577 Kongzili', 'starts_on' => '2026-02-17'], $source2026, $url2026),
            $withSource(['name' => 'Hari Suci Nyepi Tahun Baru Saka 1948', 'starts_on' => '2026-03-19'], $source2026, $url2026),
            $withSource(['name' => 'Hari Raya Idul Fitri 1447 H', 'starts_on' => '2026-03-21', 'ends_on' => '2026-03-22'], $source2026, $url2026),
            $withSource(['name' => 'Wafat Yesus Kristus', 'starts_on' => '2026-04-03'], $source2026, $url2026),
            $withSource(['name' => 'Hari Kebangkitan Yesus Kristus', 'starts_on' => '2026-04-05'], $source2026, $url2026),
            $withSource(['name' => 'Hari Buruh Internasional', 'starts_on' => '2026-05-01'], $source2026, $url2026),
            $withSource(['name' => 'Kenaikan Yesus Kristus', 'starts_on' => '2026-05-14'], $source2026, $url2026),
            $withSource(['name' => 'Hari Raya Idul Adha 1447 H', 'starts_on' => '2026-05-27'], $source2026, $url2026),
            $withSource(['name' => 'Hari Raya Waisak 2570 BE', 'starts_on' => '2026-05-31'], $source2026, $url2026),
            $withSource(['name' => 'Hari Lahir Pancasila', 'starts_on' => '2026-06-01'], $source2026, $url2026),
            $withSource(['name' => '1 Muharam 1448 H', 'starts_on' => '2026-06-16'], $source2026, $url2026),
            $withSource(['name' => 'Hari Proklamasi Kemerdekaan', 'starts_on' => '2026-08-17'], $source2026, $url2026),
            $withSource(['name' => 'Maulid Nabi Muhammad SAW', 'starts_on' => '2026-08-25'], $source2026, $url2026),
            $withSource(['name' => 'Kelahiran Yesus Kristus', 'starts_on' => '2026-12-25'], $source2026, $url2026),
            $withSource(['name' => 'Tahun Baru 2027 Masehi', 'starts_on' => '2027-01-01'], $source2027, $url2027),
            $withSource(['name' => 'Isra Mikraj Nabi Muhammad SAW 1448 H', 'starts_on' => '2027-01-05'], $source2027, $url2027),
            $withSource(['name' => 'Tahun Baru Imlek 2578 Kongzili', 'starts_on' => '2027-02-06'], $source2027, $url2027),
            $withSource(['name' => 'Hari Suci Nyepi Tahun Baru Saka 1949', 'starts_on' => '2027-03-08'], $source2027, $url2027),
            $withSource(['name' => 'Hari Raya Idul Fitri 1448 H', 'starts_on' => '2027-03-10', 'ends_on' => '2027-03-11'], $source2027, $url2027),
            $withSource(['name' => 'Wafat Yesus Kristus', 'starts_on' => '2027-03-26'], $source2027, $url2027),
            $withSource(['name' => 'Hari Kebangkitan Yesus Kristus', 'starts_on' => '2027-03-28'], $source2027, $url2027),
            $withSource(['name' => 'Hari Buruh Internasional', 'starts_on' => '2027-05-01'], $source2027, $url2027),
            $withSource(['name' => 'Kenaikan Yesus Kristus', 'starts_on' => '2027-05-06'], $source2027, $url2027),
            $withSource(['name' => 'Hari Raya Idul Adha 1448 H', 'starts_on' => '2027-05-17'], $source2027, $url2027),
            $withSource(['name' => 'Hari Raya Waisak 2571 BE', 'starts_on' => '2027-05-20'], $source2027, $url2027),
            $withSource(['name' => 'Hari Lahir Pancasila', 'starts_on' => '2027-06-01'], $source2027, $url2027),
            $withSource(['name' => '1 Muharam 1449 H', 'starts_on' => '2027-06-06'], $source2027, $url2027),
            $withSource(['name' => 'Maulid Nabi Muhammad SAW', 'starts_on' => '2027-08-15'], $source2027, $url2027),
            $withSource(['name' => 'Hari Proklamasi Kemerdekaan', 'starts_on' => '2027-08-17'], $source2027, $url2027),
            $withSource(['name' => 'Kelahiran Yesus Kristus', 'starts_on' => '2027-12-25'], $source2027, $url2027),
            $withSource(['name' => 'Isra Mikraj Nabi Muhammad SAW 1449 H', 'starts_on' => '2027-12-26'], $source2027, $url2027),
        ];
    }
}
