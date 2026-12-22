<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\RequestsTeachers;
use Illuminate\Console\Command;
use PhpOffice\PhpSpreadsheet\IOFactory;

class ImportTeachersFromExcel extends Command
{
    protected $signature = 'import:teachers {file : Путь к Excel файлу}';
    protected $description = 'Импорт преподавателей из Excel файла';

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
        $created = 0;
        $updated = 0;
        $errors = [];
        $totalRows = count($rows);

        // Пропускаем первые две строки (заголовок "Преподаватель | маркер | рейтинг" и "Ф.И.О. | Преподаватель")
        for ($i = 2; $i < $totalRows; $i++) {
            $row = array_map('trim', $rows[$i]);

            $fio = $row[0] ?? '';
            $status = $row[1] ?? '';

            if (empty($fio)) {
                continue;
            }

            // Пропускаем заголовки в данных, если они есть
            if (in_array($fio, ['Ф.И.О.', 'Преподаватель'], true)) {
                continue;
            }

            // Ищем преподавателя по ФИО
            $teacher = RequestsTeachers::where('fio', $fio)->first();

            $data = [
                'fio' => $fio,
                'status' => $status ?: null,
            ];

            if ($teacher) {
                $teacher->update($data);
                $updated++;
                $this->line("  ✓ Обновлён: {$fio} → {$status}");
            } else {
                try {
                    RequestsTeachers::create($data);
                    $created++;
                    $this->line("  + Добавлен: {$fio} → {$status}");
                } catch (\Exception $e) {
                    $errors[] = "Преподаватель {$fio}: {$e->getMessage()}";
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
            $this->error("Ошибки (" . count($errors) . "):");
            foreach ($errors as $error) {
                $this->error("  - {$error}");
            }
            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}