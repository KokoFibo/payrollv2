<?php

namespace App\Support\Payroll;

use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;
use ZipArchive;

class XlsxWorksheetReader
{
    /**
     * @return array<int, array<int, mixed>>
     */
    public function rows(string $path): array
    {
        $archive = new ZipArchive;

        if ($archive->open($path) !== true) {
            throw new RuntimeException('File bukan workbook XLSX yang valid.');
        }

        try {
            $worksheetXml = $this->firstWorksheetXml($archive);
            $sharedStrings = $this->sharedStrings(
                $archive->getFromName('xl/sharedStrings.xml') ?: null,
            );
        } finally {
            $archive->close();
        }

        $document = $this->xmlDocument($worksheetXml);
        $xpath = new DOMXPath($document);
        $rows = [];

        foreach ($xpath->query('/*[local-name()="worksheet"]/*[local-name()="sheetData"]/*[local-name()="row"]') as $rowNode) {
            if (! $rowNode instanceof DOMElement) {
                continue;
            }

            $rowNumber = (int) $rowNode->getAttribute('r');

            if ($rowNumber <= 0) {
                continue;
            }

            foreach ($xpath->query('*[local-name()="c"]', $rowNode) as $cellNode) {
                if (! $cellNode instanceof DOMElement) {
                    continue;
                }

                $reference = $cellNode->getAttribute('r');
                preg_match('/^([A-Z]+)/', $reference, $matches);

                if (! isset($matches[1])) {
                    continue;
                }

                $column = $this->columnNumber($matches[1]) - 1;
                $type = $cellNode->getAttribute('t');
                $value = $this->cellValue($xpath, $cellNode, $type, $sharedStrings);
                $rows[$rowNumber][$column] = $value;
            }

            if (isset($rows[$rowNumber])) {
                ksort($rows[$rowNumber]);
            }
        }

        ksort($rows);

        return $rows;
    }

    private function firstWorksheetXml(ZipArchive $archive): string
    {
        for ($index = 0; $index < $archive->numFiles; $index++) {
            $name = $archive->getNameIndex($index);

            if (
                $name !== false
                && preg_match('#^xl/worksheets/sheet\d+\.xml$#', $name) === 1
            ) {
                $contents = $archive->getFromIndex($index);

                if ($contents !== false) {
                    return $contents;
                }
            }
        }

        throw new RuntimeException('Worksheet XLSX tidak ditemukan.');
    }

    /**
     * @return list<string>
     */
    private function sharedStrings(?string $xml): array
    {
        if ($xml === null || trim($xml) === '') {
            return [];
        }

        $document = $this->xmlDocument($xml);
        $xpath = new DOMXPath($document);
        $strings = [];

        foreach ($xpath->query('/*[local-name()="sst"]/*[local-name()="si"]') as $item) {
            $strings[] = $item->textContent;
        }

        return $strings;
    }

    /**
     * @param  list<string>  $sharedStrings
     */
    private function cellValue(
        DOMXPath $xpath,
        DOMElement $cell,
        string $type,
        array $sharedStrings,
    ): mixed {
        if ($type === 'inlineStr') {
            $textNodes = $xpath->query('.//*[local-name()="t"]', $cell);
            $value = '';

            foreach ($textNodes as $textNode) {
                $value .= $textNode->textContent;
            }

            return $value;
        }

        $valueNode = $xpath->query('*[local-name()="v"]', $cell)->item(0);

        if ($valueNode === null) {
            return null;
        }

        $raw = $valueNode->textContent;

        if ($type === 's') {
            return $sharedStrings[(int) $raw] ?? null;
        }

        if ($type === 'str') {
            return $raw;
        }

        if (is_numeric($raw)) {
            return str_contains($raw, '.')
                ? (float) $raw
                : (int) $raw;
        }

        return $raw;
    }

    private function xmlDocument(string $xml): DOMDocument
    {
        $document = new DOMDocument;

        if (! $document->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            throw new RuntimeException('Komponen XML workbook tidak valid.');
        }

        return $document;
    }

    private function columnNumber(string $column): int
    {
        $number = 0;

        foreach (str_split($column) as $letter) {
            $number = ($number * 26) + (ord($letter) - 64);
        }

        return $number;
    }
}
