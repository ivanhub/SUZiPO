<?php

declare(strict_types=1);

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
        $lastAudience = null;

        // Пропускаем первые 2 строки (заголовок + строка с названиями колонок)
        for ($i = 2; $i < $totalRows; $i++) {
            $row = array_map('trim', $rows[$i]);
            
            $audienceNumber = $row[0] ?? '';
            $seats = $row[1] ?? '';
            $note = $row[2] ?? '';
            $computers = $row[3] ?? '';
            $pcCol5 = $row[4] ?? '';
            $po = $row[5] ?? '';
            $accessIs = $row[6] ?? '';

            // Если номер аудитории содержит "№" или "Аудитория" — это заголовок, пропускаем
            if (str_contains($audienceNumber, '№') || str_contains($audienceNumber, 'Аудитория')) {
                continue;
            }

            // Если номер аудитории пустой — это продолжение предыдущей (ПО 2)
            if (empty($audienceNumber) && $lastAudience) {
                // Заполняем ПО 2
                if (!empty($po)) {
                    $lastAudience->update([
                        'po2' => $po,
                        'pc_po2' => $pcCol5 ?: null,
                    ]);
                    $this->line("  ✓ ПО 2 добавлено: {$lastAudience->number} → {$po}");
                }
                continue;
            }

            if (empty($audienceNumber)) {
                continue;
            }

            // Разбираем номер аудитории (может быть "4102" или "304 Пыть-Ях")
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
                $audience->update($data);
                $updated++;
                $this->line("  ✓ Обновлена: {$audience->number}");
                $lastAudience = $audience;
            } else {
                // Создаём новую
                $data['number'] = $numberPart;
                if ($location) {
                    $data['location'] = $location;
                }
                try {
                    $audience = RequestsAudience::create($data);
                    $created++;
                    $this->line("  + Создана: {$numberPart}");
                    $lastAudience = $audience;
                } catch (\Exception $e) {
                    $errors[] = "Аудитория {$numberPart}: {$e->getMessage()}";
                    $lastAudience = null;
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