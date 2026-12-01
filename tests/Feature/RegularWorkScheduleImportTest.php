<?php

use App\Models\RegularWorkSchedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;

test('developer imports one regular schedule with two break shifts', function () {
    $developer = User::factory()->create(['role' => 8]);
    $file = UploadedFile::fake()->createWithContent(
        'jadwal-reguler.xlsx',
        regularScheduleWorkbook([
            [
                'Reguler Import',
                excelRegularSerial('2027-01-01'),
                '',
                'Produksi / Umum',
                'Minggu - Kamis',
                'Shift pagi',
                '08:00',
                '16:00',
                0,
                8,
                4,
                '16:30',
                '18:00',
                '11:00',
                '12:00',
                '',
                'Istirahat pertama',
            ],
            [
                'Reguler Import',
                '2027-01-01',
                '',
                'Produksi / Umum',
                'Minggu - Kamis',
                'Shift pagi',
                '08:00',
                '16:00',
                0,
                8,
                4,
                '16:30',
                '18:00',
                '11:30',
                '12:30',
                '',
                'Istirahat kedua',
            ],
        ]),
    );

    $this->actingAs($developer)
        ->post(route('admin.developer-settings.regular-work-schedules.import'), [
            'schedule_file' => $file,
        ])
        ->assertRedirect(route('admin.developer-settings.index', [
            'section' => 'regular-work-schedules',
        ]));

    $schedule = RegularWorkSchedule::query()
        ->where('name', 'Reguler Import')
        ->firstOrFail();

    expect($schedule)
        ->check_in->toBe('08:00:00')
        ->check_out->toBe('16:00:00')
        ->overtime_starts_at->toBe('16:30:00')
        ->overtime_ends_at->toBe('18:00:00');
    expect($schedule->breaks)->toHaveCount(2)
        ->and($schedule->breaks->pluck('break_out')->all())
        ->toBe(['11:00:00', '11:30:00']);
});

/**
 * @param  list<array<int, string|int|float>>  $rows
 */
function regularScheduleWorkbook(array $rows): string
{
    $headers = [
        'Nama Periode',
        'Tanggal Mulai',
        'Tanggal Selesai',
        'Profile',
        'Tipe Hari',
        'Shift',
        'Jam Masuk',
        'Jam Keluar',
        'Akhir Shift',
        'Jam Kerja',
        'Jumlah Punch',
        'Jam Lembur Mulai',
        'Jam Lembur Selesai',
        'Keluar Istirahat',
        'Masuk Istirahat',
        'Company',
        'Catatan',
    ];
    $sheetRows = [
        regularScheduleWorkbookRow(1, ['JADWAL REGULER']),
        regularScheduleWorkbookRow(5, $headers),
    ];

    foreach ($rows as $index => $row) {
        $sheetRows[] = regularScheduleWorkbookRow($index + 6, $row);
    }

    $worksheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        .'<sheetData>'.implode('', $sheetRows).'</sheetData></worksheet>';
    $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
        .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        .'<sheets><sheet name="Jadwal Reguler" sheetId="1" r:id="rId1"/></sheets></workbook>';
    $relationships = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" '
        .'Target="worksheets/sheet1.xml"/></Relationships>';
    $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        .'<Default Extension="xml" ContentType="application/xml"/>'
        .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
        .'</Types>';
    $rootRelationships = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" '
        .'Target="xl/workbook.xml"/></Relationships>';
    $path = tempnam(sys_get_temp_dir(), 'regular-schedule-');
    $archive = new ZipArchive;
    $archive->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $archive->addFromString('[Content_Types].xml', $contentTypes);
    $archive->addFromString('_rels/.rels', $rootRelationships);
    $archive->addFromString('xl/workbook.xml', $workbook);
    $archive->addFromString('xl/_rels/workbook.xml.rels', $relationships);
    $archive->addFromString('xl/worksheets/sheet1.xml', $worksheet);
    $archive->close();
    $content = file_get_contents($path);
    unlink($path);

    return $content;
}

/**
 * @param  array<int, string|int|float>  $values
 */
function regularScheduleWorkbookRow(int $rowNumber, array $values): string
{
    $cells = '';

    foreach ($values as $index => $value) {
        $reference = regularScheduleColumn($index + 1).$rowNumber;
        $escaped = htmlspecialchars((string) $value, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $cells .= is_int($value) || is_float($value)
            ? '<c r="'.$reference.'"><v>'.$value.'</v></c>'
            : '<c r="'.$reference.'" t="inlineStr"><is><t>'.$escaped.'</t></is></c>';
    }

    return '<row r="'.$rowNumber.'">'.$cells.'</row>';
}

function regularScheduleColumn(int $number): string
{
    $column = '';

    while ($number > 0) {
        $number--;
        $column = chr(65 + ($number % 26)).$column;
        $number = intdiv($number, 26);
    }

    return $column;
}

function excelRegularSerial(string $date): float
{
    return (float) CarbonImmutable::parse('1899-12-30')->diffInDays(
        CarbonImmutable::parse($date),
    );
}
