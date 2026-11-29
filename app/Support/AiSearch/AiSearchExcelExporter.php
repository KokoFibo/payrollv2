<?php

namespace App\Support\AiSearch;

use Illuminate\Support\Facades\File;
use RuntimeException;
use ZipArchive;

class AiSearchExcelExporter
{
    /**
     * @param  list<array{key: string, label: string, type: string}>  $columns
     * @param  iterable<int, array<string, mixed>>  $rows
     */
    public function export(
        string $scope,
        array $columns,
        iterable $rows,
        string $filename,
    ): string {
        $directory = storage_path('app/private/exports');
        File::ensureDirectoryExists($directory);
        $outputPath = $directory.DIRECTORY_SEPARATOR.$filename;
        $sheetPath = $outputPath.'.sheet.xml';

        try {
            $this->writeWorksheet($scope, $columns, $rows, $sheetPath);
            $this->writeArchive($outputPath, $sheetPath);
        } finally {
            if (File::exists($sheetPath)) {
                File::delete($sheetPath);
            }
        }

        return $outputPath;
    }

    /**
     * @param  list<array{key: string, label: string, type: string}>  $columns
     * @param  iterable<int, array<string, mixed>>  $rows
     */
    private function writeWorksheet(
        string $scope,
        array $columns,
        iterable $rows,
        string $sheetPath,
    ): void {
        $handle = fopen($sheetPath, 'wb');

        if ($handle === false) {
            throw new RuntimeException('Unable to create AI search Excel worksheet.');
        }

        $lastColumn = $this->columnName(max(1, count($columns)));
        fwrite($handle, $this->worksheetPrefix(count($columns)));
        fwrite($handle, $this->inlineRow('1', [
            $scope === AiSearchSchema::Employee ? 'AI Search Employee' : 'AI Search Attendance',
        ], 1));
        fwrite($handle, $this->inlineRow('2', [
            'Diekspor '.now()->translatedFormat('d F Y H:i').' · Query tervalidasi',
        ], 2));
        fwrite($handle, $this->inlineRow('3', array_column($columns, 'label'), 3));
        $rowNumber = 4;

        foreach ($rows as $row) {
            $values = array_map(
                fn (array $column): mixed => $row[$column['key']] ?? null,
                $columns,
            );
            fwrite($handle, $this->dataRow($rowNumber, $columns, $values));
            $rowNumber++;
        }

        fwrite($handle, $this->worksheetSuffix($lastColumn, max(3, $rowNumber - 1), count($columns)));
        fclose($handle);
    }

    private function worksheetPrefix(int $columnCount): string
    {
        $columns = '';

        for ($index = 1; $index <= $columnCount; $index++) {
            $width = $index === 1 ? 18 : 24;
            $columns .= '<col min="'.$index.'" max="'.$index.'" width="'.$width.'" customWidth="1"/>';
        }

        return <<<XML
            <?xml version="1.0" encoding="UTF-8" standalone="yes"?>
            <worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
                <sheetViews><sheetView tabSelected="1" showGridLines="0" workbookViewId="0"><pane ySplit="3" topLeftCell="A4" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>
                <sheetFormatPr defaultRowHeight="15"/>
                <cols>{$columns}</cols>
                <sheetData>
            XML;
    }

    private function worksheetSuffix(string $lastColumn, int $lastRow, int $columnCount): string
    {
        return <<<XML
                </sheetData>
                <autoFilter ref="A3:{$lastColumn}{$lastRow}"/>
                <mergeCells count="2"><mergeCell ref="A1:{$lastColumn}1"/><mergeCell ref="A2:{$lastColumn}2"/></mergeCells>
                <pageMargins left="0.7" right="0.7" top="0.75" bottom="0.75" header="0.3" footer="0.3"/>
            </worksheet>
            XML;
    }

    /**
     * @param  list<string>  $values
     */
    private function inlineRow(string $rowNumber, array $values, int $style): string
    {
        $cells = '';

        foreach ($values as $index => $value) {
            $reference = $this->columnName($index + 1).$rowNumber;
            $cells .= $this->inlineStringCell($reference, (string) $value, $style);
        }

        return '<row r="'.$rowNumber.'" ht="'.$this->rowHeight($style).'" customHeight="1">'.$cells.'</row>';
    }

    /**
     * @param  list<array{key: string, label: string, type: string}>  $columns
     * @param  list<mixed>  $values
     */
    private function dataRow(int $rowNumber, array $columns, array $values): string
    {
        $cells = '';

        foreach ($values as $index => $value) {
            $reference = $this->columnName($index + 1).$rowNumber;

            if ($value === null) {
                $cells .= '<c r="'.$reference.'" s="4"/>';
            } elseif (in_array($columns[$index]['type'], ['integer', 'decimal', 'currency'], true)
                && is_numeric($value)) {
                $cells .= '<c r="'.$reference.'" s="5"><v>'.$value.'</v></c>';
            } else {
                $cells .= $this->inlineStringCell($reference, $this->safeString($value), 4);
            }
        }

        return '<row r="'.$rowNumber.'">'.$cells.'</row>';
    }

    private function rowHeight(int $style): int
    {
        return match ($style) {
            1 => 34,
            2, 3 => 26,
            default => 15,
        };
    }

    private function inlineStringCell(string $reference, string $value, int $style): string
    {
        return '<c r="'.$reference.'" s="'.$style.'" t="inlineStr"><is><t xml:space="preserve">'
            .htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8')
            .'</t></is></c>';
    }

    private function safeString(mixed $value): string
    {
        $string = trim((string) $value);

        return preg_match('/^[=+\-@]/', $string) === 1 ? "'".$string : $string;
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

    private function writeArchive(string $outputPath, string $sheetPath): void
    {
        $archive = new ZipArchive;

        if ($archive->open($outputPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Unable to create AI search Excel archive.');
        }

        $archive->addFromString('[Content_Types].xml', $this->contentTypesXml());
        $archive->addFromString('_rels/.rels', $this->rootRelationshipsXml());
        $archive->addFromString('docProps/app.xml', $this->appPropertiesXml());
        $archive->addFromString('docProps/core.xml', $this->corePropertiesXml());
        $archive->addFromString('xl/workbook.xml', $this->workbookXml());
        $archive->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRelationshipsXml());
        $archive->addFromString('xl/styles.xml', $this->stylesXml());
        $archive->addFile($sheetPath, 'xl/worksheets/sheet1.xml');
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
                <sheets><sheet name="AI Search" sheetId="1" r:id="rId1"/></sheets>
            </workbook>
            XML;
    }

    private function workbookRelationshipsXml(): string
    {
        return <<<'XML'
            <?xml version="1.0" encoding="UTF-8" standalone="yes"?>
            <Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
                <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
                <Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>
            </Relationships>
            XML;
    }

    private function stylesXml(): string
    {
        return <<<'XML'
            <?xml version="1.0" encoding="UTF-8" standalone="yes"?>
            <styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
                <numFmts count="1"><numFmt numFmtId="164" formatCode="#,##0"/></numFmts>
                <fonts count="4">
                    <font><sz val="10"/><name val="Calibri"/></font>
                    <font><b/><sz val="18"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>
                    <font><i/><sz val="10"/><color rgb="FF64748B"/><name val="Calibri"/></font>
                    <font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>
                </fonts>
                <fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF334155"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FF64748B"/></patternFill></fill></fills>
                <borders count="2"><border/><border><left style="thin"><color rgb="FFE2E8F0"/></left><right style="thin"><color rgb="FFE2E8F0"/></right><top style="thin"><color rgb="FFE2E8F0"/></top><bottom style="thin"><color rgb="FFE2E8F0"/></bottom></border></borders>
                <cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
                <cellXfs count="6">
                    <xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>
                    <xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"><alignment horizontal="center" vertical="center"/></xf>
                    <xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"><alignment horizontal="center" vertical="center"/></xf>
                    <xf numFmtId="0" fontId="3" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>
                    <xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"><alignment vertical="center"/></xf>
                    <xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1"><alignment horizontal="right" vertical="center"/></xf>
                </cellXfs>
                <cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>
            </styleSheet>
            XML;
    }

    private function appPropertiesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties"><Application>Payroll V2</Application></Properties>';
    }

    private function corePropertiesXml(): string
    {
        $timestamp = now()->toAtomString();

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" '
            .'xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" '
            .'xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            .'<dc:creator>Payroll V2</dc:creator><cp:lastModifiedBy>Payroll V2</cp:lastModifiedBy>'
            .'<dcterms:created xsi:type="dcterms:W3CDTF">'.$timestamp.'</dcterms:created>'
            .'<dcterms:modified xsi:type="dcterms:W3CDTF">'.$timestamp.'</dcterms:modified>'
            .'</cp:coreProperties>';
    }
}
