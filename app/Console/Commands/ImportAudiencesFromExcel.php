<?php
// app/Console/Commands/ImportAudiencesFromExcel.php

namespace App\Console\Commands;

use App\Models\RequestsAudience;
use Illuminate\Console\Command;
use PhpOffice\PhpSpreadsheet\IOFactory;

class ImportAudiencesFromExcel extends Command
{
    protected $signature = 'import:audiences {file : Путь к Excel файлу}';
    protected $description = 'Импорт аудиторий из Excel файла';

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
            $sheet = $spreadsheet->getActiveSheet();
            $rows = $sheet->toArray();
        } catch (\Exception $e) {
            $this->error("Ошибка чтения файла: " . $e->getMessage());
            return self::FAILURE;
        }

        $count = 0;
        $updated = 0;
        $created = 0;
        $errors = [];
        $totalRows = count($rows);

        // Пропускаем заголовок (первая строка)
        for ($i = 1; $i < $totalRows; $i++) {
            $row = array_map('trim', $rows[$i]);
            
            $audienceNumber = $row[0] ?? '';
            $seats = $row[1] ?? '';
            $note = $row[2] ?? '';
            $computers = $row[3] ?? '';
            $pcCol5 = $row[4] ?? '';
            $po = $row[5] ?? '';
            $accessIs = $row[6] ?? '';

            if (empty($audienceNumber) && empty($seats) && empty($po)) {
                continue; // Пропускаем пустые строки
            }

            // Разбираем номер аудитории (может быть "4102" или "304 Пыть-Ях" или "Пыть-Ях")
            // Ищем по первому слову, если это число
            $numberPart = preg_match('/^\d+/', $audienceNumber, $matches) ? $matches[0] : $audienceNumber;
            $location = '';
            if ($numberPart !== $audienceNumber) {
                $location = trim(str_replace($numberPart, '', $audienceNumber));
            }

            // Ищем аудиторию
            $audience = RequestsAudience::where('number', $numberPart)->first();

            $data = [
                'seats' => $seats ?: ($audience->seats ?? null),
                'note' => $note ?: null,
                'computers' => $computers ?: null,
                'po1' => $po ?: null,
                'pc_po1' => $pcCol5 ?: null,
                'access_to_is' => ($accessIs && $accessIs !== '-') ? $accessIs : null,
            ];

            if ($audience) {
                // Обновляем существующую
                $audience->update($data);
                $updated++;
                $this->line("  ✓ Обновлена: {$audience->number}");
            } else {
                // Создаём новую
                $data['number'] = $numberPart;
                if ($location) {
                    $data['location'] = $location;
                }
                try {
                    RequestsAudience::create($data);
                    $created++;
                    $this->line("  + Создана: {$numberPart}");
                } catch (\Exception $e) {
                    $errors[] = "Аудитория {$numberPart}: {$e->getMessage()}";
                }
            }

            $count++;
        }

        $this->newLine();
        $this->info("=== Результат импорта ===");
        $this->info("Всего обработано: {$count}");
        $this->info("Создано: {$created}");
        $this->info("Обновлено: {$updated}");

        if (count($errors) > 0) {
            $this->newLine();
            $this->error("Ошибки (".count($errors)."):");
            foreach ($errors as $error) {
                $this->error("  - {$error}");
            }
            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}