<?php

require __DIR__ . '/vendor/autoload.php';

$app = require_once __DIR__ . '/bootstrap/app.php';

$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\RequestsAudience;
use PhpOffice\PhpSpreadsheet\IOFactory;

// Укажите путь к файлу
$filePath = __DIR__ . '/Посадочные места + Компьютеры.xlsx';

$spreadsheet = IOFactory::load($filePath);
$sheet = $spreadsheet->getActiveSheet();
$rows = $sheet->toArray();

$count = 0;
$updated = 0;
$errors = [];

// Пропускаем заголовок (первая строка)
for ($i = 1; $i < count($rows); $i++) {
    $row = $rows[$i];
    
    $audienceNumber = trim($row[0] ?? '');
    $seats = trim($row[1] ?? '');
    $note = trim($row[2] ?? '');
    $computers = trim($row[3] ?? '');
    $pcCol5 = trim($row[4] ?? '');
    $po = trim($row[5] ?? '');
    $accessIs = trim($row[6] ?? '');
    
    if (empty($audienceNumber)) {
        continue; // Пропускаем пустые строки
    }
    
    // Разбираем номер аудитории (может быть "4102" или "304 Пыть-Ях")
    $numberPart = preg_split('/\s+/', $audienceNumber)[0];
    
    // Находим аудиторию
    $audience = RequestsAudience::where('number', $numberPart)->first();
    
    if ($audience) {
        $audience->update([
            'seats' => $seats ?: $audience->seats,
            'note' => $note ?: null,
            'computers' => $computers ?: null,
            'po1' => $po ?: null,
            'pc_po1' => $pcCol5 ?: null,
            'access_to_is' => $accessIs != '-' ? $accessIs : null,
        ]);
        $updated++;
    } else {
        $errors[] = "Аудитория {$audienceNumber} не найдена";
    }
    
    $count++;
}

echo "Обработано строк: {$count}\n";
echo "Обновлено аудиторий: {$updated}\n";
echo "Ошибок: " . count($errors) . "\n";
foreach ($errors as $error) {
    echo "  - {$error}\n";
}