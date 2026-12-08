<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use XMLReader;
use ZipArchive;

class EisotPlanImportService
{
    private const CHUNK_SIZE = 1000;

    public function getSheetsList(string $filePath): array
    {
        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new \RuntimeException('Не удалось открыть файл Excel.');
        }
        $sheets = $this->getWorkbookSheets($zip);
        $zip->close();
        return $sheets;
    }

    public function importSingleSheet(string $filePath, int $sheetIndex, bool $truncateBefore = false): array
    {
        @ini_set('memory_limit', '1024M');
        @set_time_limit(300);

        if ($truncateBefore) {
            DB::table('eisot_employee_norms')->truncate();
        }

        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new \RuntimeException('Не удалось открыть файл Excel.');
        }

        $sheets = $this->getWorkbookSheets($zip);
        if (!isset($sheets[$sheetIndex])) {
            $zip->close();
            return ['sheet' => '—', 'inserted' => 0, 'eisot' => 0];
        }

        $sheetInfo = $sheets[$sheetIndex];
        $sheetName = $sheetInfo['name'];
        $xmlContent = $zip->getFromName($sheetInfo['path']);
        if ($xmlContent === false) {
            $zip->close();
            return ['sheet' => $sheetName, 'inserted' => 0, 'eisot' => 0];
        }

        $sharedStrings = $this->loadSharedStrings($zip);
        $zip->close();

        $reader = new XMLReader();
        $reader->XML($xmlContent, 'UTF-8', LIBXML_COMPACT | LIBXML_PARSEHUGE);

        $colMap = null;
        $batch = [];
        $sheetInserted = 0;
        $sheetEisot = 0;
        $rowIndex = 0;
        $now = now()->toDateTimeString();

        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'row') {
                $rowIndex++;
                $row = $this->parseRowNode($reader, $sharedStrings);

                if ($colMap === null) {
                    if ($rowIndex <= 10) {
                        $candidate = $this->mapHeaders($row);
                        if ($candidate['tab_number'] !== null || $candidate['fio'] !== null) {
                            $colMap = $candidate;
                        }
                        continue;
                    }
                    break;
                }

                $tabNumber = $this->cleanString($row[$colMap['tab_number']] ?? null);
                $fio = $this->cleanString($row[$colMap['fio']] ?? null);

                if (!$tabNumber && !$fio) {
                    continue;
                }

                $requiresEisot = $this->detectEisotFlag($row, $colMap['eisot_cols']);
                if ($requiresEisot) {
                    $sheetEisot++;
                }

                $competence = $this->cleanString($row[$colMap['competence_name']] ?? null) ?: $sheetName;

                $batch[] = [
                    'workplace_id'      => $this->cleanString($row[$colMap['workplace_id']] ?? null),
                    'tab_number'        => $tabNumber,
                    'fio'               => $fio,
                    'workplace_name'    => $this->cleanString($row[$colMap['workplace_name']] ?? null),
                    'position'          => $this->cleanString($row[$colMap['position']] ?? null),
                    'work_location'     => $this->cleanString($row[$colMap['work_location']] ?? null),
                    'competence_name'   => mb_substr($competence, 0, 500, 'UTF-8'),
                    'last_passed_date'  => $this->parseDate($row[$colMap['last_passed_date']] ?? null),
                    'protocol_number'   => $this->cleanString($row[$colMap['protocol_number']] ?? null),
                    'competence_status' => $this->cleanString($row[$colMap['competence_status']] ?? null),
                    'valid_until'       => $this->parseDate($row[$colMap['valid_until']] ?? null),
                    'validity_period'   => $this->cleanString($row[$colMap['validity_period']] ?? null),
                    'training_type'     => $this->cleanString($row[$colMap['training_type']] ?? null),
                    'absence_from'      => $this->parseDate($row[$colMap['absence_from']] ?? null),
                    'absence_to'        => $this->parseDate($row[$colMap['absence_to']] ?? null),
                    'absence_type'      => $this->cleanString($row[$colMap['absence_type']] ?? null),
                    'assigned_from'     => $this->parseDate($row[$colMap['assigned_from']] ?? null),
                    'org_unit'          => mb_substr((string) ($this->cleanString($row[$colMap['org_unit']] ?? null) ?? ''), 0, 500, 'UTF-8') ?: null,
                    'department_code'   => $this->cleanString($row[$colMap['department_code']] ?? null),
                    'staff_category'    => $this->cleanString($row[$colMap['staff_category']] ?? null),
                    'note'              => $this->cleanString($row[$colMap['note']] ?? null),
                    'requires_eisot'    => $requiresEisot,
                    'source_sheet'      => $sheetName,
                    'created_at'        => $now,
                    'updated_at'        => $now,
                ];

                if (count($batch) >= self::CHUNK_SIZE) {
                    DB::table('eisot_employee_norms')->insert($batch);
                    $sheetInserted += count($batch);
                    $batch = [];
                }
            }
        }

        if (!empty($batch)) {
            DB::table('eisot_employee_norms')->insert($batch);
            $sheetInserted += count($batch);
        }

        $reader->close();

        return [
            'sheet'    => $sheetName,
            'inserted' => $sheetInserted,
            'eisot'    => $sheetEisot,
        ];
    }


    private function loadSharedStrings(ZipArchive $zip): array
    {
        $strings = [];
        $xml = $zip->getFromName('xl/sharedStrings.xml');
        if ($xml === false) {
            return $strings;
        }

        $reader = new XMLReader();
        $reader->XML($xml, 'UTF-8', LIBXML_COMPACT | LIBXML_PARSEHUGE);

        $current = '';
        $inSi = false;

        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'si') {
                $inSi = true;
                $current = '';
            } elseif ($inSi && $reader->nodeType === XMLReader::ELEMENT && $reader->localName === 't') {
                $current .= $reader->readString();
            } elseif ($reader->nodeType === XMLReader::END_ELEMENT && $reader->localName === 'si') {
                $strings[] = $current;
                $inSi = false;
            }
        }

        $reader->close();
        return $strings;
    }

        private function getWorkbookSheets(ZipArchive $zip): array
    {
        $relsMap = [];
        $relsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if ($relsXml !== false) {
            $domRels = new \DOMDocument();
            @$domRels->loadXML($relsXml);
            foreach ($domRels->getElementsByTagName('*') as $node) {
                if ($node->localName === 'Relationship') {
                    $id = $node->getAttribute('Id');
                    $target = ltrim($node->getAttribute('Target'), '/');
                    if ($id !== '' && $target !== '') {
                        $relsMap[$id] = str_starts_with($target, 'xl/') ? $target : 'xl/' . $target;
                    }
                }
            }
        }

        $sheets = [];
        $wbXml = $zip->getFromName('xl/workbook.xml');
        if ($wbXml !== false) {
            $domWb = new \DOMDocument();
            @$domWb->loadXML($wbXml);
            foreach ($domWb->getElementsByTagName('*') as $node) {
                if ($node->localName === 'sheet') {
                    $name = $node->getAttribute('name');
                    $rId = $node->getAttributeNS('http://openxmlformats.org', 'id')
                        ?: $node->getAttributeNS('http://oclc.org', 'id')
                        ?: $node->getAttribute('r:id')
                        ?: $node->getAttribute('id');

                    if ($rId !== '' && isset($relsMap[$rId])) {
                        $sheets[] = [
                            'name' => $name ?: ('Лист ' . (count($sheets) + 1)),
                            'path' => $relsMap[$rId],
                        ];
                    }
                }
            }
        }

        // Fallback: если в workbook.xml нестандартные связи, берём все xl/worksheets/sheet*.xml напрямую из архива
        if (empty($sheets)) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entryName = $zip->getNameIndex($i);
                if (preg_match('#^xl/worksheets/sheet\d+\.xml$#i', $entryName)) {
                    $sheets[] = [
                        'name' => pathinfo($entryName, PATHINFO_FILENAME),
                        'path' => $entryName,
                    ];
                }
            }
        }

        return $sheets;
    }


    private function parseRowNode(XMLReader $rowReader, array &$sharedStrings): array
    {
        $row = [];
        if ($rowReader->isEmptyElement) {
            return $row;
        }

        $depth = $rowReader->depth;
        $colIdx = 0;
        $cellType = '';

        while ($rowReader->read()) {
            if ($rowReader->nodeType === XMLReader::END_ELEMENT && $rowReader->localName === 'row' && $rowReader->depth === $depth) {
                break;
            }

            if ($rowReader->nodeType === XMLReader::ELEMENT && $rowReader->localName === 'c') {
                $ref = $rowReader->getAttribute('r') ?? '';
                $cellType = $rowReader->getAttribute('t') ?? '';
                if ($ref !== '') {
                    $letters = preg_replace('/\d+/', '', $ref);
                    $colIdx = $this->columnLettersToIndex($letters);
                }
            } elseif ($rowReader->nodeType === XMLReader::ELEMENT && $rowReader->localName === 'v') {
                $val = $rowReader->readString();
                $row[$colIdx] = ($cellType === 's') ? ($sharedStrings[(int) $val] ?? '') : $val;
            } elseif ($rowReader->nodeType === XMLReader::ELEMENT && $rowReader->localName === 'is') {
                $row[$colIdx] = $rowReader->readString();
            }
        }

        return $row;
    }


    private function columnLettersToIndex(string $letters): int
    {
        $index = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $index = $index * 26 + (ord($letters[$i]) - 64);
        }
        return $index - 1;
    }

    private function mapHeaders(array $headerRow): array
    {
        $map = [
            'workplace_id' => null, 'tab_number' => null, 'fio' => null, 'workplace_name' => null,
            'position' => null, 'work_location' => null, 'competence_name' => null,
            'last_passed_date' => null, 'protocol_number' => null, 'competence_status' => null,
            'valid_until' => null, 'validity_period' => null, 'training_type' => null,
            'absence_from' => null, 'absence_to' => null, 'absence_type' => null, 'assigned_from' => null,
            'org_unit' => null, 'department_code' => null, 'staff_category' => null, 'note' => null,
            'eisot_cols' => [],
        ];

        foreach ($headerRow as $idx => $rawHeader) {
            $h = preg_replace('/\s+/u', ' ', mb_strtolower(trim((string) $rawHeader), 'UTF-8'));
            if ($h === '') continue;

            if (str_contains($h, 'ид. рабочего места') || str_contains($h, 'ид рабочего места')) $map['workplace_id'] = $idx;
            elseif ($h === 'таб.№' || $h === 'таб. №' || str_contains($h, 'табельный')) $map['tab_number'] = $idx;
            elseif ($h === 'фио') $map['fio'] = $idx;
            elseif ($h === 'рабочее место') $map['workplace_name'] = $idx;
            elseif (str_contains($h, 'штатная должность') || $h === 'должность') $map['position'] = $idx;
            elseif ($h === 'место работы') $map['work_location'] = $idx;
            elseif (str_contains($h, 'компетенция')) $map['competence_name'] = $idx;
            elseif (str_contains($h, 'дата прохождения')) $map['last_passed_date'] = $idx;
            elseif (str_contains($h, 'протокола')) $map['protocol_number'] = $idx;
            elseif ($h === 'статус') $map['competence_status'] = $idx;
            elseif (str_contains($h, 'срок действия')) $map['valid_until'] = $idx;
            elseif (str_contains($h, 'период действия')) $map['validity_period'] = $idx;
            elseif (str_contains($h, 'тип обучения')) $map['training_type'] = $idx;
            elseif ($h === 'отсутствие с') $map['absence_from'] = $idx;
            elseif ($h === 'отсутствие по') $map['absence_to'] = $idx;
            elseif (str_contains($h, 'вид отсутствия')) $map['absence_type'] = $idx;
            elseif (str_contains($h, 'присвоен с')) $map['assigned_from'] = $idx;
            elseif (str_contains($h, 'вышестоящая')) $map['org_unit'] = $idx;
            elseif ($h === 'управление') $map['department_code'] = $idx;
            elseif (str_contains($h, 'категория')) $map['staff_category'] = $idx;
            elseif (str_contains($h, 'примечание')) $map['note'] = $idx;

            if ($h === 'еисот') $map['eisot_cols'][] = $idx;
        }

        return $map;
    }

    private function detectEisotFlag(array $row, array $eisotCols): bool
    {
        foreach ($eisotCols as $colIdx) {
            $val = mb_strtolower(trim((string) ($row[$colIdx] ?? '')), 'UTF-8');
            if ($val !== '' && str_contains($val, 'еисот')) return true;
        }
        return false;
    }

    private function cleanString(mixed $value): ?string
    {
        if ($value === null) return null;
        $str = trim((string) $value);
        return $str === '' ? null : $str;
    }

    private function parseDate(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $str = trim((string) $value);
        if ($str === '') {
            return null;
        }

        if (is_numeric($value)) {
            $days = (int) $value;
            if ($days <= 0) {
                return null;
            }
            if ($days > 2958465) { // > 9999-12-31
                return '9999-12-31';
            }
            // Быстрый перевод серийного номера даты Excel в Y-m-d без создания объектов
            $unix = ($days - 25569) * 86400;
            return gmdate('Y-m-d', $unix);
        }

        if ($str === '31.12.9999') {
            return '9999-12-31';
        }

        if (preg_match('/^(\d{2})\.(\d{2})\.(\d{4})$/', $str, $m)) {
            return "{$m[3]}-{$m[2]}-{$m[1]}";
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $str)) {
            return substr($str, 0, 10);
        }

        return null;
    }

}
