<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use PhpOffice\PhpSpreadsheet\IOFactory;

class ImportMatricesFromExcel extends Command
{
    protected $signature = 'import:matrices {file : Путь к Excel файлу}';
    protected $description = 'Импорт матриц (ПО, ДПО, Курсы, ОТ) из Excel файла';

    private array $tableMap = [
        'ПО' => 'matrix_po',
        'ДПО' => 'matrix_dpo',
        'Курсы' => 'matrix_courses',
        'ОТ' => 'matrix_ot',
    ];

    public function handle(): int
    {
        $filePath = $this->argument('file');

        if (!file_exists($filePath)) {
            $this->error("Файл не найден: {$filePath}");
            return self::FAILURE;
        }

        $this->info("Загрузка файла: {$filePath}");

        try {
            $spreadsheet = IOFactory::load($filePath);
        } catch (\Exception $e) {
            $this->error("Ошибка чтения файла: " . $e->getMessage());
            return self::FAILURE;
        }

        $totalImported = 0;
        $totalErrors = [];

        foreach ($this->tableMap as $sheetName => $tableName) {
            if (!$spreadsheet->sheetNameExists($sheetName)) {
                $this->warn("Лист '{$sheetName}' не найден, пропускаем.");
                continue;
            }

            $this->info("Обработка листа: {$sheetName} → {$tableName}");
            
            $sheet = $spreadsheet->getSheetByName($sheetName);
            $rows = $sheet->toArray();

            // Очищаем таблицу перед импортом
            \DB::table($tableName)->truncate();

            $imported = 0;
            $errors = [];

            // Пропускаем первые 3 строки (объединённый заголовок, служебная строка, строка с названиями колонок)
            for ($i = 3; $i < count($rows); $i++) {
                $row = array_map('trim', $rows[$i]);

                // Пропускаем пустые строки (нет ни одного значения)
                if (empty(array_filter($row))) {
                    continue;
                }

                $data = $this->mapRowToFields($row, $sheetName);
                
                // Если нет ни одного значимого поля — пропускаем
                if (empty(array_filter($data, fn($v) => $v !== null && $v !== ''))) {
                    continue;
                }

                try {
                    \DB::table($tableName)->insert($data);
                    $imported++;
                } catch (\Exception $e) {
                    $errors[] = "Строка " . ($i + 1) . ": " . $e->getMessage();
                }
            }

            $this->line("  ✓ Импортировано: {$imported}");
            $totalImported += $imported;

            if (count($errors) > 0) {
                $this->error("  Ошибки (" . count($errors) . "):");
                foreach (array_slice($errors, 0, 10) as $error) {
                    $this->error("    - {$error}");
                }
                $totalErrors = array_merge($totalErrors, $errors);
            }
        }

        $this->newLine();
        $this->info("=== Результат импорта ===");
        $this->info("Всего импортировано записей: {$totalImported}");

        if (count($totalErrors) > 0) {
            $this->newLine();
            $this->error("Всего ошибок: " . count($totalErrors));
            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function mapRowToFields(array $row, string $sheetName): array
    {
        // Для листа ОТ — сдвигаем колонки: row[43] = КОД УЦЮНГ, row[44] = КОДЮЛ, row[45] = аудитория
        if ($sheetName === 'ОТ') {
            return [
                'row_number' => $this->parseInt($row[0] ?? null),
                'sro_education_type' => $this->parseString($row[1] ?? null),
                'registry_number' => $this->parseString($row[2] ?? null),
                'code' => $this->parseString($row[3] ?? null),
                'additional_code' => $this->parseString($row[4] ?? null),
                'date_start' => $this->parseString($row[5] ?? null),
                'date_end' => $this->parseString($row[6] ?? null),
                'training_type' => $this->parseString($row[7] ?? null),
                'program_name' => $this->parseString($row[8] ?? null),
                'rank' => $this->parseString($row[9] ?? null),
                'full_name' => $this->parseString($row[10] ?? null),
                'education_form' => $this->parseString($row[11] ?? null),
                'study_form' => $this->parseString($row[12] ?? null),
                'hours' => $this->parseFloat($row[13] ?? null),
                'fulltime_theory_hours' => $this->parseFloat($row[14] ?? null),
                'distance_theory_hours' => $this->parseFloat($row[15] ?? null),
                'industrial_practice_hours' => $this->parseFloat($row[16] ?? null),
                'fulltime_practice_hours' => $this->parseFloat($row[17] ?? null),
                'distance_practice_hours' => $this->parseFloat($row[18] ?? null),
                'cost_total' => $this->parseDecimal($row[19] ?? null),
                'cost_fulltime_theory' => $this->parseDecimal($row[20] ?? null),
                'cost_distance_theory' => $this->parseDecimal($row[21] ?? null),
                'cost_industrial_practice' => $this->parseDecimal($row[22] ?? null),
                'cost_fulltime_practice' => $this->parseDecimal($row[23] ?? null),
                'cost_distance_practice' => $this->parseDecimal($row[24] ?? null),
                'listener_category' => $this->parseString($row[25] ?? null),
                'group_size' => $this->parseString($row[26] ?? null),
                'control_form' => $this->parseString($row[27] ?? null),
                'commission_type' => $this->parseString($row[28] ?? null),
                'document_type' => $this->parseString($row[29] ?? null),
                'periodicity' => $this->parseString($row[30] ?? null),
                'notes' => $this->parseString($row[31] ?? null),
                'uchi_pro' => $this->parseString($row[32] ?? null),
                'info_system' => $this->parseString($row[33] ?? null),
                'teacher_requirements' => $this->parseString($row[34] ?? null),
                'equipment' => $this->parseString($row[35] ?? null),
                'equipment_location' => $this->parseString($row[36] ?? null),
                'teacher_fio' => $this->parseString($row[37] ?? null),
                'only_yung' => $this->parseString($row[38] ?? null),
                'og' => $this->parseString($row[39] ?? null),
                'third_party' => $this->parseString($row[40] ?? null),
                'site_publication' => $this->parseString($row[41] ?? null),
                'inf_mo' => $this->parseString($row[42] ?? null),
                'code_ucjung' => $this->parseString($row[43] ?? null),
                'code_ul' => $this->parseString($row[44] ?? null),
                'audience' => $this->parseString($row[45] ?? null),
            ];
        }

        // Для остальных листов (ПО, ДПО, Курсы)
        return [
            'row_number' => $this->parseInt($row[0] ?? null),
            'sro_education_type' => $this->parseString($row[1] ?? null),
            'registry_number' => $this->parseString($row[2] ?? null),
            'code' => $this->parseString($row[3] ?? null),
            'additional_code' => $this->parseString($row[4] ?? null),
            'date_start' => $this->parseString($row[5] ?? null),
            'date_end' => $this->parseString($row[6] ?? null),
            'training_type' => $this->parseString($row[7] ?? null),
            'program_name' => $this->parseString($row[8] ?? null),
            'rank' => $this->parseString($row[9] ?? null),
            'full_name' => $this->parseString($row[10] ?? null),
            'education_form' => $this->parseString($row[11] ?? null),
            'study_form' => $this->parseString($row[12] ?? null),
            'hours' => $this->parseFloat($row[13] ?? null),
            'fulltime_theory_hours' => $this->parseFloat($row[14] ?? null),
            'distance_theory_hours' => $this->parseFloat($row[15] ?? null),
            'industrial_practice_hours' => $this->parseFloat($row[16] ?? null),
            'fulltime_practice_hours' => $this->parseFloat($row[17] ?? null),
            'distance_practice_hours' => $this->parseFloat($row[18] ?? null),
            'cost_total' => $this->parseDecimal($row[19] ?? null),
            'cost_fulltime_theory' => $this->parseDecimal($row[20] ?? null),
            'cost_distance_theory' => $this->parseDecimal($row[21] ?? null),
            'cost_industrial_practice' => $this->parseDecimal($row[22] ?? null),
            'cost_fulltime_practice' => $this->parseDecimal($row[23] ?? null),
            'cost_distance_practice' => $this->parseDecimal($row[24] ?? null),
            'listener_category' => $this->parseString($row[25] ?? null),
            'group_size' => $this->parseString($row[26] ?? null),
            'control_form' => $this->parseString($row[27] ?? null),
            'commission_type' => $this->parseString($row[28] ?? null),
            'document_type' => $this->parseString($row[29] ?? null),
            'periodicity' => $this->parseString($row[30] ?? null),
            'notes' => $this->parseString($row[31] ?? null),
            'uchi_pro' => $this->parseString($row[32] ?? null),
            'info_system' => $this->parseString($row[33] ?? null),
            'teacher_requirements' => $this->parseString($row[34] ?? null),
            'equipment' => $this->parseString($row[35] ?? null),
            'equipment_location' => $this->parseString($row[36] ?? null),
            'teacher_fio' => $this->parseString($row[37] ?? null),
            'only_yung' => $this->parseString($row[38] ?? null),
            'og' => $this->parseString($row[39] ?? null),
            'third_party' => $this->parseString($row[40] ?? null),
            'site_publication' => $this->parseString($row[41] ?? null),
            'inf_mo' => $this->parseString($row[42] ?? null),
            'audience' => $this->parseString($row[43] ?? null),
        ];
    }

    private function parseInt(mixed $value): ?int
    {
        if ($value === null || $value === '') return null;
        $value = str_replace([' ', ' '], '', (string)$value);
        return is_numeric($value) ? (int)$value : null;
    }

    private function parseFloat(mixed $value): ?float
    {
        if ($value === null || $value === '') return null;
        $value = str_replace([' ', ' ', ','], ['', '', '.'], (string)$value);
        return is_numeric($value) ? (float)$value : null;
    }

    private function parseDecimal(mixed $value): ?float
    {
        if ($value === null || $value === '') return null;
        $value = str_replace([' ', ' ', ','], ['', '', '.'], (string)$value);
        return is_numeric($value) ? (float)$value : null;
    }

    private function parseString(mixed $value): ?string
    {
        if ($value === null || $value === '') return null;
        return (string)$value;
    }
}