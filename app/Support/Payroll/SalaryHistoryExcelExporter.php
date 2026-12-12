<?php

namespace App\Support\Payroll;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

class SalaryHistoryExcelExporter
{
    private const SummaryHeaders = [
        'NIP',
        'Nama Karyawan',
        'Tipe Penggajian',
        'Tanggal Bergabung',
        'Gaji Bulanan',
        'Gaji per Jam',
        'Tarif Lembur per Jam',
        'Gaji Pertama Tercatat',
        'Tanggal Perubahan Terakhir',
        'Jumlah Perubahan',
        'Total Kenaikan Nominal',
        'Total Kenaikan Persentase',
        'Status',
    ];

    private const DetailHeaders = [
        'NIP',
        'Nama Karyawan',
        'Tipe Penggajian',
        'Tanggal Efektif',
        'Periode',
        'Gaji Lama',
        'Gaji Baru',
        'Selisih Gaji',
        'Persentase Gaji',
        'Lembur Lama per Jam',
        'Lembur Baru per Jam',
        'Selisih Lembur',
        'Sumber',
        'Alasan',
    ];

    private const SummaryWidths = [14, 32, 18, 18, 18, 18, 20, 22, 22, 16, 22, 22, 24];

    private const DetailWidths = [14, 32, 18, 18, 14, 18, 18, 18, 18, 22, 22, 20, 24, 42];

    /**
     * @param  array{summaries: list<array<string, mixed>>, details: list<array<string, mixed>>}  $data
     */
    public function export(array $data, ?string $filename = null): string
    {
        $directory = storage_path('app/private/exports');
        File::ensureDirectoryExists($directory);
        $filename = $this->safeFilename(
            $filename ?? 'riwayat-perubahan-gaji-'.now()->format('Ymd-His').'.xlsx',
        );
        $outputPath = $directory.DIRECTORY_SEPARATOR.$filename;
        $summaryPath = $outputPath.'.summary.xml';
        $detailPath = $outputPath.'.detail.xml';

        try {
            file_put_contents(
                $summaryPath,
                $this->summaryWorksheet($data['summaries'] ?? []),
            );
            file_put_contents(
                $detailPath,
                $this->detailWorksheet($data['details'] ?? []),
            );
            $this->writeArchive($outputPath, $summaryPath, $detailPath);
        } finally {
            foreach ([$summaryPath, $detailPath] as $path) {
                if (File::exists($path)) {
                    File::delete($path);
                }
            }
        }

        return $outputPath;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function summaryWorksheet(array $rows): string
    {
        $xml = $this->worksheetPrefix(self::SummaryWidths, true);
        $xml .= $this->titleRow(count(self::SummaryHeaders), 'Riwayat Perubahan Gaji Karyawan');
        $xml .= $this->subtitleRow(
            count(self::SummaryHeaders),
            'Seluruh karyawan aktif, termasuk yang belum memiliki perubahan',
        );
        $xml .= $this->headerRow(self::SummaryHeaders);
        $rowNumber = 5;

        foreach ($rows as $row) {
            $cells = '';
            $cells .= $this->textCell('A'.$rowNumber, $row['nip'] ?? null);
            $cells .= $this->textCell('B'.$rowNumber, $row['name'] ?? null);
            $cells .= $this->textCell('C'.$rowNumber, $row['payroll_method_label'] ?? null);
            $cells .= $this->dateCell('D'.$rowNumber, $row['joined_at'] ?? null);
            $cells .= $this->moneyCell('E'.$rowNumber, $row['monthly_salary'] ?? null);
            $cells .= $this->moneyCell('F'.$rowNumber, $row['hourly_salary'] ?? null);
            $cells .= $this->moneyCell('G'.$rowNumber, $row['overtime_rate'] ?? null);
            $cells .= $this->moneyCell('H'.$rowNumber, $row['first_recorded_base_salary'] ?? null);
            $cells .= $this->dateCell('I'.$rowNumber, $row['last_change_at'] ?? null);
            $cells .= $this->numberCell('J'.$rowNumber, $row['change_count'] ?? null);
            $cells .= $this->moneyCell('K'.$rowNumber, $row['total_increase'] ?? null);
            $cells .= $this->percentCell('L'.$rowNumber, $row['total_increase_percent'] ?? null);
            $cells .= $this->textCell('M'.$rowNumber, $row['change_status_label'] ?? null);
            $xml .= '<row r="'.$rowNumber.'" ht="16" customHeight="1">'.$cells.'</row>';
            $rowNumber++;
        }

        return $xml.$this->worksheetSuffix('A', 'M', max(4, $rowNumber - 1), count(self::SummaryHeaders));
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function detailWorksheet(array $rows): string
    {
        $xml = $this->worksheetPrefix(self::DetailWidths, false);
        $xml .= $this->titleRow(count(self::DetailHeaders), 'Detail Perubahan Gaji');
        $xml .= $this->subtitleRow(
            count(self::DetailHeaders),
            'Riwayat gaji seluruh karyawan aktif berdasarkan tanggal efektif',
        );
        $xml .= $this->headerRow(self::DetailHeaders);
        $rowNumber = 5;

        foreach ($rows as $row) {
            $cells = '';
            $cells .= $this->textCell('A'.$rowNumber, $row['nip'] ?? null);
            $cells .= $this->textCell('B'.$rowNumber, $row['employee_name'] ?? null);
            $cells .= $this->textCell('C'.$rowNumber, $row['payroll_method_label'] ?? null);
            $cells .= $this->dateCell('D'.$rowNumber, $row['effective_on'] ?? null);
            $cells .= $this->textCell('E'.$rowNumber, $row['period_month'] ?? null);
            $cells .= $this->moneyCell('F'.$rowNumber, $row['old_base_salary'] ?? null);
            $cells .= $this->moneyCell('G'.$rowNumber, $row['new_base_salary'] ?? null);
            $cells .= $this->moneyCell('H'.$rowNumber, $row['base_salary_delta'] ?? null);
            $cells .= $this->percentCell('I'.$rowNumber, $row['base_salary_delta_percent'] ?? null);
            $cells .= $this->moneyCell('J'.$rowNumber, $row['old_overtime_salary'] ?? null);
            $cells .= $this->moneyCell('K'.$rowNumber, $row['new_overtime_salary'] ?? null);
            $cells .= $this->moneyCell('L'.$rowNumber, $row['overtime_salary_delta'] ?? null);
            $cells .= $this->textCell('M'.$rowNumber, $row['source_label'] ?? null);
            $cells .= $this->textCell('N'.$rowNumber, $row['reason'] ?? null);
            $xml .= '<row r="'.$rowNumber.'" ht="16" customHeight="1">'.$cells.'</row>';
            $rowNumber++;
        }

        return $xml.$this->worksheetSuffix('A', 'N', max(4, $rowNumber - 1), count(self::DetailHeaders));
    }

    /**
     * @param  list<int>  $widths
     */
    private function worksheetPrefix(array $widths, bool $selected): string
    {
        $columns = '';

        foreach ($widths as $index => $width) {
            $columnNumber = $index + 1;
            $columns .= '<col min="'.$columnNumber.'" max="'.$columnNumber.'" width="'.$width.'" customWidth="1"/>';
        }

        $selectedAttribute = $selected ? ' tabSelected="1"' : '';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
            .'<sheetViews><sheetView'.$selectedAttribute.' showGridLines="0" workbookViewId="0">'
            .'<pane ySplit="4" topLeftCell="A5" activePane="bottomLeft" state="frozen"/>'
            .'</sheetView></sheetViews>'
            .'<sheetFormatPr defaultRowHeight="15"/>'
            .'<cols>'.$columns.'</cols>'
            .'<sheetData>';
    }

    private function worksheetSuffix(
        string $firstColumn,
        string $lastColumn,
        int $lastRow,
        int $columnCount,
    ): string {
        return '</sheetData>'
            .'<autoFilter ref="'.$firstColumn.'4:'.$lastColumn.$lastRow.'"/>'
            .'<mergeCells count="2"><mergeCell ref="'.$firstColumn.'1:'.$lastColumn.'1"/>'
            .'<mergeCell ref="'.$firstColumn.'2:'.$lastColumn.'2"/></mergeCells>'
            .'<pageMargins left="0.25" right="0.25" top="0.5" bottom="0.5" header="0.2" footer="0.2"/>'
            .'<pageSetup orientation="landscape" fitToWidth="'.max(1, $columnCount).'" fitToHeight="0"/>'
            .'</worksheet>';
    }

    private function titleRow(int $columnCount, string $title): string
    {
        return '<row r="1" ht="34" customHeight="1">'
            .$this->textCell('A1', $title, 1)
            .'</row>';
    }

    private function subtitleRow(int $columnCount, string $subtitle): string
    {
        return '<row r="2" ht="22" customHeight="1">'
            .$this->textCell('A2', $subtitle.' | Diekspor '.now()->translatedFormat('d F Y H:i'), 2)
            .'</row>';
    }

    /**
     * @param  list<string>  $headers
     */
    private function headerRow(array $headers): string
    {
        $cells = '';

        foreach ($headers as $index => $header) {
            $cells .= $this->textCell($this->columnName($index + 1).'4', $header, 3);
        }

        return '<row r="4" ht="30" customHeight="1">'.$cells.'</row>';
    }

    private function textCell(string $reference, mixed $value, int $style = 4): string
    {
        $value = trim((string) ($value ?? ''));

        if ($value === '') {
            return '<c r="'.$reference.'" s="'.$style.'"/>';
        }

        return '<c r="'.$reference.'" s="'.$style.'" t="inlineStr"><is><t xml:space="preserve">'
            .$this->escape($value)
            .'</t></is></c>';
    }

    private function numberCell(string $reference, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '<c r="'.$reference.'" s="5"/>';
        }

        return '<c r="'.$reference.'" s="5"><v>'.(int) $value.'</v></c>';
    }

    private function moneyCell(string $reference, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '<c r="'.$reference.'" s="6"/>';
        }

        return '<c r="'.$reference.'" s="6"><v>'.(int) $value.'</v></c>';
    }

    private function percentCell(string $reference, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '<c r="'.$reference.'" s="8"/>';
        }

        return '<c r="'.$reference.'" s="8"><v>'.((float) $value / 100).'</v></c>';
    }

    private function dateCell(string $reference, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '<c r="'.$reference.'" s="7"/>';
        }

        try {
            $date = CarbonImmutable::parse((string) $value)->startOfDay();
        } catch (\Throwable) {
            return $this->textCell($reference, $value);
        }

        $serial = abs($date->diffInDays(CarbonImmutable::parse('1899-12-30')));

        return '<c r="'.$reference.'" s="7"><v>'.$serial.'</v></c>';
    }

    private function writeArchive(string $outputPath, string $summaryPath, string $detailPath): void
    {
        $archive = new ZipArchive;

        if ($archive->open($outputPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Unable to create salary history workbook.');
        }

        $archive->addFromString('[Content_Types].xml', $this->contentTypesXml());
        $archive->addFromString('_rels/.rels', $this->rootRelationshipsXml());
        $archive->addFromString('docProps/app.xml', $this->appPropertiesXml());
        $archive->addFromString('docProps/core.xml', $this->corePropertiesXml());
        $archive->addFromString('xl/workbook.xml', $this->workbookXml());
        $archive->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRelationshipsXml());
        $archive->addFromString('xl/styles.xml', $this->stylesXml());
        $archive->addFile($summaryPath, 'xl/worksheets/sheet1.xml');
        $archive->addFile($detailPath, 'xl/worksheets/sheet2.xml');
        $archive->close();
    }

    private function contentTypesXml(): string
    {
        return <<<'XML'
            <?xml version="1.0" encoding="UTF-8" standalone="yes"?>
            <Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
                <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
                <Default Extension="xml" ContentType="application/xml"/>
                <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
                <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
                <Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
                <Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
                <Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>
                <Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>
            </Types>
            XML;
    }

    private function rootRelationshipsXml(): string
    {
        return <<<'XML'
            <?xml version="1.0" encoding="UTF-8" standalone="yes"?>
            <Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
                <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
                <Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>
                <Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>
            </Relationships>
            XML;
    }

    private function workbookXml(): string
    {
        return <<<'XML'
            <?xml version="1.0" encoding="UTF-8" standalone="yes"?>
            <workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
                <sheets>
                    <sheet name="Ringkasan Karyawan" sheetId="1" r:id="rId1"/>
                    <sheet name="Detail Perubahan" sheetId="2" r:id="rId2"/>
                </sheets>
                <calcPr calcId="191029" calcMode="auto" fullCalcOnLoad="1"/>
            </workbook>
            XML;
    }

    private function workbookRelationshipsXml(): string
    {
        return <<<'XML'
            <?xml version="1.0" encoding="UTF-8" standalone="yes"?>
            <Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
                <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
                <Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/>
                <Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>
            </Relationships>
            XML;
    }

    private function stylesXml(): string
    {
        return <<<'XML'
            <?xml version="1.0" encoding="UTF-8" standalone="yes"?>
            <styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
                <numFmts count="3">
                    <numFmt numFmtId="164" formatCode="#,##0"/>
                    <numFmt numFmtId="165" formatCode="0.00%"/>
                    <numFmt numFmtId="166" formatCode="yyyy-mm-dd"/>
                </numFmts>
                <fonts count="4">
                    <font><sz val="10"/><color rgb="FF1F2937"/><name val="Calibri"/><family val="2"/></font>
                    <font><b/><sz val="18"/><color rgb="FFFFFFFF"/><name val="Calibri"/><family val="2"/></font>
                    <font><i/><sz val="10"/><color rgb="FF475569"/><name val="Calibri"/><family val="2"/></font>
                    <font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/><family val="2"/></font>
                </fonts>
                <fills count="4">
                    <fill><patternFill patternType="none"/></fill>
                    <fill><patternFill patternType="gray125"/></fill>
                    <fill><patternFill patternType="solid"><fgColor rgb="FF233B50"/><bgColor indexed="64"/></patternFill></fill>
                    <fill><patternFill patternType="solid"><fgColor rgb="FF336B87"/><bgColor indexed="64"/></patternFill></fill>
                </fills>
                <borders count="2">
                    <border><left/><right/><top/><bottom/><diagonal/></border>
                    <border><left style="thin"><color rgb="FFE2E8F0"/></left><right style="thin"><color rgb="FFE2E8F0"/></right><top style="thin"><color rgb="FFE2E8F0"/></top><bottom style="thin"><color rgb="FFE2E8F0"/></bottom><diagonal/></border>
                </borders>
                <cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
                <cellXfs count="9">
                    <xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>
                    <xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>
                    <xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>
                    <xf numFmtId="0" fontId="3" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>
                    <xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>
                    <xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>
                    <xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>
                    <xf numFmtId="166" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>
                    <xf numFmtId="165" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>
                </cellXfs>
                <cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>
            </styleSheet>
            XML;
    }

    private function appPropertiesXml(): string
    {
        return <<<'XML'
            <?xml version="1.0" encoding="UTF-8" standalone="yes"?>
            <Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties">
                <Application>Payroll V2</Application>
            </Properties>
            XML;
    }

    private function corePropertiesXml(): string
    {
        $timestamp = now()->toAtomString();

        return <<<XML
            <?xml version="1.0" encoding="UTF-8" standalone="yes"?>
            <cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
                <dc:creator>Payroll V2</dc:creator>
                <cp:lastModifiedBy>Payroll V2</cp:lastModifiedBy>
                <dcterms:created xsi:type="dcterms:W3CDTF">{$timestamp}</dcterms:created>
                <dcterms:modified xsi:type="dcterms:W3CDTF">{$timestamp}</dcterms:modified>
            </cp:coreProperties>
            XML;
    }

    private function columnName(int $number): string
    {
        $name = '';

        while ($number > 0) {
            $number--;
            $name = chr(65 + ($number % 26)).$name;
            $number = intdiv($number, 26);
        }

        return $name;
    }

    private function safeFilename(string $filename): string
    {
        $base = Str::of($filename)
            ->replaceMatches('/[^A-Za-z0-9._-]+/', '-')
            ->trim('-')
            ->toString();

        return str_ends_with(mb_strtolower($base), '.xlsx') ? $base : $base.'.xlsx';
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
