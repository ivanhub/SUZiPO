<?php

namespace App\Services;

use App\Models\AppProtocol;
use App\Models\UcExtReport;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

class ExcelReportService
{
    public function generateProtocolReport($protocolId)
    {
        $protocol = AppProtocol::with(['demand.course', 'demand.learningType', 'demand.employees', 'demand.curator'])->findOrFail($protocolId);
        $report = UcExtReport::where('id_protocol', $protocolId)->first();
        $employees = collect($protocol->demand?->employees ?? []);
        $matrixNum = $protocol->demand?->matrix_num;

        $templatePath = storage_path('app/templates/protocol_blank.xlsx');
        if (!file_exists($templatePath)) {
            throw new \Exception('Файл шаблона не найден по пути: storage/app/templates/protocol_blank.xlsx');
        }

        $reader = IOFactory::createReader('Xlsx');
        $spreadsheet = $reader->load($templatePath);

        $rawSavedResults = DB::table('uc_ext_studentsprotocol')->where('id_protocol', $protocolId)->get();
        $savedResults = collect();
        foreach ($rawSavedResults as $row) {
            $studentInfo = DB::table('uc_ext_students')->where('id_student', $row->id_students)->first();
            $key = $studentInfo?->snils ? preg_replace('/[^0-9]/', '', $studentInfo->snils) : ($studentInfo?->personnelnumber ?? null);
            if (empty($key)) {
                $key = (string)$row->id_students;
            }
            if (!empty($key)) {
                $savedResults->put($key, $row);
            }
        }

        $commissionRows = DB::table('uc_ext_commissionprotocol')->where('id_protocol', $protocolId)->orderBy('sortorder')->get();
        $chairmanFio = $commissionRows->where('note', 'Председатель')->first()?->fio ?? '—';
        $deputyFio   = $commissionRows->where('note', 'Заместитель председателя')->first()?->fio ?? '—';
        $membersList = $commissionRows->where('note', 'Член комиссии')->pluck('fio')->join(', ');

        // ==========================================
        // ЛИСТ 1: ОТЧЕТ
        // ==========================================
        $sheetReport = $spreadsheet->getSheetByName('Отчет');
        if ($sheetReport) {
            $sheetReport->setCellValue('C11', $report->specialist ?? '—');
            $sheetReport->setCellValue('C12', $protocol->order_num ?? '—');
            $sheetReport->setCellValue('E12', $protocol->order_date ? Carbon::parse($protocol->order_date)->format('d.m.Y') : '—');
            $sheetReport->setCellValue('C13', $protocol->prot_num ?? '—');
            $sheetReport->setCellValue('E13', $protocol->prot_date ? Carbon::parse($protocol->prot_date)->format('d.m.Y') : '—');
            $sheetReport->setCellValue('C14', $protocol->prot_num ?? '—');
            $sheetReport->setCellValue('C15', $protocol->demand?->audience_id ?? '—');

            $sheetReport->setCellValue('C17', $employees->where('position_type', 'Рабочий')->count());
            $sheetReport->setCellValue('C18', $employees->where('position_type', 'Руководитель')->count());
            $sheetReport->setCellValue('C19', $employees->where('position_type', 'Специалист')->count());

            $sheetReport->setCellValue('C20', $protocol->demand?->learningType?->name ?? 'Курсы');
            $sheetReport->setCellValue('C21', $protocol->demand?->education_form ?? 'Очное');
            $sheetReport->setCellValue('C22', 'Программа обучения: ' . ($protocol->demand?->course?->course ?? '—'));

            $sheetReport->setCellValue('C23', $protocol->date_start ? Carbon::parse($protocol->date_start)->format('d.m.Y') : '—');
            $sheetReport->setCellValue('C24', $protocol->date_end ? Carbon::parse($protocol->date_end)->format('d.m.Y') : '—');
            $sheetReport->setCellValue('C26', $protocol->program_hours ?? 0);
            $sheetReport->setCellValue('C27', $protocol->theory_hours ?? 0);
            $sheetReport->setCellValue('C28', 0);
            $sheetReport->setCellValue('C29', $protocol->practice_hours ?? 0);
            $sheetReport->setCellValue('C31', 0);
            $sheetReport->setCellValue('C32', 0);

            $sheetReport->setCellValue('C33', $report ? $report->Show : $employees->count());
            $sheetReport->setCellValue('C34', $report ? $report->noshow : 0);
            $sheetReport->setCellValue('C35', $report ? $report->passed : $employees->count());
            $sheetReport->setCellValue('C36', $report ? $report->nopassed : 0);

            $sheetReport->setCellValue('C37', $report ? $report->countman : $employees->where('gender_key', '1')->count());
            $sheetReport->setCellValue('C38', $report ? $report->countwoman : $employees->where('gender_key', '2')->count());

            $sheetReport->setCellValue('C40', $employees->where('company_type', 'РН-ЮНГ')->count());
            $sheetReport->setCellValue('C41', $employees->where('company_type', 'Сервис')->count());
            $sheetReport->setCellValue('C42', $employees->where('company_type', 'Прочие')->count());
            $sheetReport->setCellValue('C43', $employees->where('company_type', 'Наличные')->count());

            $teacherFios = $protocol->demand?->teachers ? $protocol->demand->teachers->pluck('fio')->join(', ') : ($protocol->demand?->teacher?->fio ?? '—');
            $sheetReport->setCellValue('C44', $teacherFios);
            $sheetReport->setCellValue('C45', $report->specialist ?? '—');
            $sheetReport->setCellValue('C46', $protocol->demand?->curator?->fio ?? '—');
        }
        // ==========================================
        // ЛИСТ 2: СПИСОК
        // ==========================================
        $sheetList = $spreadsheet->getSheetByName('Список');
        if ($sheetList) {
            $sheetList->setCellValue('E6', ($protocol->order_num ?? '—'));
            $sheetList->setCellValue('C7', $protocol->demand?->course?->course ?? '—');
            $sheetList->setCellValue('C11', $protocol->prot_num ?? '—'); 
            $sheetList->setCellValue('D11', $report->specialist ?? '---'); 
            $sheetList->setCellValue('D12', $protocol->date_start ? Carbon::parse($protocol->date_start)->format('d.m.Y') : '—');
            $sheetList->setCellValue('D13', $protocol->date_end ? Carbon::parse($protocol->date_end)->format('d.m.Y') : '—');

            $startRow = 17;
            foreach ($employees as $index => $employee) {
                $currentRow = $startRow + $index;

                if ($index >= 2) {
                    $sheetList->insertNewRowBefore($currentRow, 1);
                }

                $empFullName = trim(($employee->last_name ?? '') . ' ' . ($employee->first_name ?? '') . ' ' . ($employee->middle_name ?? ''));
                if (empty($empFullName)) {
                    $empFullName = $employee->fio ?? $employee->name ?? '—';
                }

                $sheetList->setCellValue('B' . $currentRow, $index + 1); 
                $sheetList->setCellValue('C' . $currentRow, $employee->tab_number ?? $employee->tab_num ?? '—'); 
                $sheetList->setCellValue('D' . $currentRow, $empFullName); 
                $sheetList->setCellValue('E' . $currentRow, $employee->position ?? '—'); 
                $sheetList->setCellValue('F' . $currentRow, $employee->rank ?? '—'); 
                $sheetList->setCellValue('G' . $currentRow, $employee->company ?? $employee->level_3_name ?? '---'); 
                $sheetList->setCellValue('H' . $currentRow, $employee->department ?? $employee->level_4_name ?? '—'); 
                $sheetList->setCellValue('I' . $currentRow, $employee->process_management ?? '—'); 
                $sheetList->setCellValue('J' . $currentRow, $employee->phone ?? '—'); 

                $birthDate = $employee->birth_date ? Carbon::parse($employee->birth_date)->format('d.m.Y') : '—';
                $sheetList->setCellValue('K' . $currentRow, $birthDate); 
                $sheetList->setCellValue('L' . $currentRow, $employee->snils ?? $employee->pfr_certificate ?? '—'); // СНИЛС
                $sheetList->setCellValue('M' . $currentRow, $employee->gender ?? '—'); // Пол
            }
        }

        // ==========================================
        // ЛИСТ 3: ПРОТОКОЛ
        // ==========================================
        $sheetTitle = 'Протокол Курсы';
        if ($matrixNum == 4) {
            $sheetTitle = 'Протокол ОТ';
        } elseif ($matrixNum == 5) {
            $sheetTitle = 'Протокол Мультимедиа';
        }

        $sheetProt = $spreadsheet->getSheetByName($sheetTitle) ?? $spreadsheet->getSheet(2);
        if ($sheetProt) {
            $sheetProt->setCellValue('E2', $protocol->prot_num ?? '—');
            $sheetProt->setCellValue('H2', $protocol->prot_date ? \Carbon\Carbon::parse($protocol->prot_date)->translatedFormat('d F Y') : '—');
            $sheetProt->setCellValue('F4', $protocol->order_num ?? '—');
            $sheetProt->setCellValue('I4', $protocol->order_date ? \Carbon\Carbon::parse($protocol->order_date)->translatedFormat('d F Y') : '—');
            $sheetProt->setCellValue('E5', $chairmanFio);
            $sheetProt->setCellValue('E6', $membersList ?: '-');
            $sheetProt->setCellValue('E8', $protocol->prot_num ?? '—');
            $sheetProt->setCellValue('G8', $protocol->demand?->course?->course ?? '—');
            $sheetProt->setCellValue('F9', $protocol->date_start ? \Carbon\Carbon::parse($protocol->date_start)->format('d.m.Y') : '—');
            $sheetProt->setCellValue('M9', $protocol->date_end ? \Carbon\Carbon::parse($protocol->date_end)->format('d.m.Y') : '—');
            $sheetProt->setCellValue('F10', $protocol->program_hours ?? 8);

            $baseRowProt = 20; 
            $totalEmployees = $employees->count();

            foreach ($employees as $index => $employee) {
                $currentRow = $baseRowProt + $index;

                if ($index > 0) {
                    $sheetProt->insertNewRowBefore($currentRow, 1);
                }

                foreach (range('A', 'N') as $column) {
                    $sourceStyle = $sheetProt->getStyle($column . 18);
                    $sheetProt->duplicateStyle($sourceStyle, $column . $currentRow);

                    $sheetProt->getStyle($column . $currentRow)->getFont()->setBold(false);

                    if (!in_array($column, ['C', 'D'])) {
                        $sheetProt->getStyle($column . $currentRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
                    } else {
                        $sheetProt->getStyle($column . $currentRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_LEFT);
                    }
                    $sheetProt->getStyle($column . $currentRow)->getAlignment()->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER);
                }

                $sheetProt->getRowDimension($currentRow)->setRowHeight(-1);

                $empFullName = trim(($employee->last_name ?? '') . ' ' . ($employee->first_name ?? '') . ' ' . ($employee->middle_name ?? ''));
                if (empty($empFullName)) {
                    $empFullName = $employee->fio ?? $employee->name ?? '—';
                }

                $dbRow = $savedResults->get((string)$employee->id) ?? $savedResults->get(preg_replace('/[^0-9]/', '', $employee->snils ?? ''));
                $finalMark = $dbRow?->markitog ?? 'зачет';
                $eisotNum = $dbRow?->regnumber ?? $dbRow?->documentnumber ?? '—';

                $sheetProt->setCellValue('A' . $currentRow, $index + 1); // № пп
                $sheetProt->getCell('B' . $currentRow)->setValueExplicit($employee->tab_number ?? $employee->tab_num ?? '—', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING); // № табельный
                $sheetProt->setCellValue('C' . $currentRow, $empFullName); // ФИО
                $sheetProt->setCellValue('D' . $currentRow, $employee->position ?? '—'); // Должность/профессия
                $sheetProt->setCellValue('E' . $currentRow, $employee->rank ?? '—'); // Разряд
                $sheetProt->setCellValue('F' . $currentRow, $finalMark); // Итоговый зачет
                $sheetProt->setCellValue('G' . $currentRow, ''); // Оценка за практику

                // Рег. номер ЕИСОТ для Охраны Труда
                if ($matrixNum == 4) {
                    $sheetProt->getCell('H' . $currentRow)->setValueExplicit($eisotNum, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                } else {
                    $sheetProt->setCellValue('H' . $currentRow, '');
                }

                $sheetProt->setCellValue('I' . $currentRow, $employee->company ?? $employee->level_3_name ?? '-'); // Предприятие
                $sheetProt->setCellValue('J' . $currentRow, $finalMark); // Результат тестирования
                $sheetProt->setCellValue('K' . $currentRow, ''); // Подпись

                $dateStartFact = $dbRow?->begindatefact ? \Carbon\Carbon::parse($dbRow->begindatefact)->format('d.m.Y') : ($protocol->date_start ? \Carbon\Carbon::parse($protocol->date_start)->format('d.m.Y') : '—');
                $dateEndFact = $dbRow?->enddatefact ? \Carbon\Carbon::parse($dbRow->enddatefact)->format('d.m.Y') : ($protocol->date_end ? \Carbon\Carbon::parse($protocol->date_end)->format('d.m.Y') : '—');

                $sheetProt->setCellValue('L' . $currentRow, $dateStartFact); // Начало обучения (факт)
                $sheetProt->setCellValue('M' . $currentRow, $dateEndFact); // Окончание обучения (факт)
                $sheetProt->setCellValue('N' . $currentRow, (int)($dbRow?->counthourfact ?? $protocol->program_hours ?? 8)); // Фактически пройдено

                $sheetProt->getStyle('C' . $currentRow)->getAlignment()->setWrapText(true);
                $sheetProt->getStyle('I' . $currentRow)->getAlignment()->setWrapText(true);
            }

            $insertedRows = $totalEmployees > 2 ? $totalEmployees - 2 : 0;

            // TODO: Доделать состав комиссии
            $sheetProt->setCellValue('F' . (25 + $insertedRows), $chairmanFio);
            $sheetProt->setCellValue('F' . (29 + $insertedRows), 'Сидоров С.В.');
            $sheetProt->setCellValue('F' . (31 + $insertedRows), 'Логинова И.М.');
            $sheetProt->setCellValue('B' . (35 + $insertedRows), 'Исполнитель: ' . ($report->specialist ?? '—'));
        }


        if ($sheetReport) {
            $this->prepareSheetForPrintAndProtect($sheetReport, 11, ['B', 'C']);
        }
        if ($sheetList) {
            $this->prepareSheetForPrintAndProtect($sheetList, 17, ['D', 'E', 'G', 'H', 'I']);
        }
        if ($sheetProt) {
            $this->prepareSheetForPrintAndProtect($sheetProt, 20, ['C', 'D', 'I']);
        }

        // Сохранение копии в сетевую папку (если путь задан в .env через PROTOCOLS_NETWORK_PATH)
        $networkDir = env('PROTOCOLS_NETWORK_PATH');
        if (!empty($networkDir) && is_dir($networkDir)) {
            $safeNum = str_replace(['/', '\\', ':', '*', '?', '"', '<', '>', '|'], '_', (string) $protocol->prot_num);
            $networkFilePath = rtrim($networkDir, '/\\') . DIRECTORY_SEPARATOR . "Протокол_{$safeNum}.xlsx";
            $writer = IOFactory::createWriter($spreadsheet, 'Xlsx');
            $writer->save($networkFilePath);
        }

        return $spreadsheet;
    }

   
    public function generateYukosProtocol($protocolId)
    {
        // 1. Загружаем протокол со всеми связями
        $protocol = AppProtocol::with([
            'demand.course',
            'demand.learningType',
            'demand.educationType',
            'demand.teacher',
            'demand.employees'
        ])->findOrFail($protocolId);

        $employees = collect($protocol->demand?->employees ?? [])->values();

        // 2. Подгружаем сохраненные результаты студентов (snapshot)
        $rawSavedResults = DB::table('uc_ext_studentsprotocol')->where('id_protocol', $protocolId)->get();
        $savedResults = collect();
        foreach ($rawSavedResults as $row) {
            $studentInfo = DB::table('uc_ext_students')->where('id_student', $row->id_students)->first();
            $key = $studentInfo?->snils ? preg_replace('/[^0-9]/', '', $studentInfo->snils) : ($studentInfo?->personnelnumber ?? null);
            if (empty($key)) {
                $key = (string)$row->id_students;
            }
            if (!empty($key)) {
                $savedResults->put($key, $row);
            }
        }

        // 3. Подгружаем состав комиссии
        $commissionRows = DB::table('uc_ext_commissionprotocol')->where('id_protocol', $protocolId)->orderBy('sortorder')->get();
        $chairmanFio = $commissionRows->where('note', 'Председатель')->first()?->fio ?? '';
        $membersList = $commissionRows->where('note', 'Член комиссии')->pluck('fio')->join(', ');

        // 4. Загружаем чистый шаблон ЮКОС
        $templatePath = storage_path('app/templates/protocol_yukos_blank.xlsx');
        if (!file_exists($templatePath)) {
            throw new \Exception('Файл шаблона не найден по пути: storage/app/templates/protocol_yukos_blank.xlsx');
        }

        $reader = IOFactory::createReader('Xlsx');
        $spreadsheet = $reader->load($templatePath);
        $sheet = $spreadsheet->getActiveSheet();

        $sheet->setCellValue('H2', $protocol->prot_num ?? '');
        $sheet->setCellValue('L2', $protocol->prot_date ? Carbon::parse($protocol->prot_date)->format('d.m.Y') : ($protocol->date_end ? Carbon::parse($protocol->date_end)->format('d.m.Y') : ''));

        $sheet->setCellValue('D4', $protocol->order_num ?? '');
        $sheet->setCellValue('H4', $protocol->order_date ? Carbon::parse($protocol->order_date)->format('d.m.Y') : '');

        $sheet->setCellValue('D5', $chairmanFio);
        $sheet->setCellValue('D6', $membersList);

        $sheet->setCellValue('E9', $protocol->prot_num ?? '');
        $sheet->setCellValue('D10', $protocol->date_start ? Carbon::parse($protocol->date_start)->format('d.m.Y') : '');
        $sheet->setCellValue('L10', $protocol->date_end ? Carbon::parse($protocol->date_end)->format('d.m.Y') : '');

        $theoryHours = (int)($protocol->theory_hours ?? $protocol->theoryhours ?? 0);
        $practiceHours = (int)($protocol->practice_hours ?? $protocol->practicehours ?? 0);

        $sheet->setCellValue('F11', $theoryHours);
        $sheet->setCellValue('N11', $theoryHours);
        $sheet->setCellValue('F12', $practiceHours);
        $sheet->setCellValue('N12', $practiceHours);

        $teacherFios = $protocol->demand?->teacher?->fio ?? '';
        $sheet->setCellValue('D13', $teacherFios);


        $baseRow = 21;
        $totalEmployees = $employees->count();
        $courseName = $protocol->demand?->course?->course ?? '—';
        $learningType = $protocol->demand?->learningType?->name ?? $protocol->demand?->educationType?->name ?? '—';

        // Если обучаемых больше 2, вставляем недостающие строки единым блоком после 22-й строки,
        // чтобы аккуратно сдвинуть подвал с подписями вниз
        if ($totalEmployees > 2) {
            $sheet->insertNewRowBefore($baseRow + 2, $totalEmployees - 2);
        }

        $baseRowHeight = $sheet->getRowDimension($baseRow)->getRowHeight();
        if ($baseRowHeight <= 0) {
            $baseRowHeight = 45; // Резервная высота под многострочный текст программы
        }

        foreach ($employees as $index => $employee) {
            $currentRow = $baseRow + $index;

            // Для всех новых строк (начиная со 23-й) копируем стили и объединение колонок J:K
            if ($index >= 2) {
                $sheet->getRowDimension($currentRow)->setRowHeight($baseRowHeight);
                foreach (range('A', 'N') as $col) {
                    $styleArray = $sheet->getStyle($col . $baseRow)->exportArray();
                    $sheet->getStyle($col . $currentRow)->applyFromArray($styleArray);
                }
                // Восстанавливаем объединение колонок J и K под наименование курса
                $sheet->mergeCells("J{$currentRow}:K{$currentRow}");
            }

            $empFullName = trim(($employee->last_name ?? '') . ' ' . ($employee->first_name ?? '') . ' ' . ($employee->middle_name ?? ''));
            if (empty($empFullName)) {
                $empFullName = $employee->fio ?? $employee->name ?? '—';
            }

            // Поиск сохраненных результатов студента
            $empSnilsClean = !empty($employee->pfr_certificate) ? preg_replace('/[^0-9]/', '', $employee->pfr_certificate) : '';
            $empTabNum = (string)($employee->tab_number ?? $employee->tab_num ?? '');

            $dbRow = null;
            if (!empty($empSnilsClean)) { $dbRow = $savedResults->get($empSnilsClean); }
            if (!$dbRow && !empty($empTabNum)) { $dbRow = $savedResults->get($empTabNum); }
            if (!$dbRow) { $dbRow = $savedResults->get((string)$employee->id); }

            // Запись значений в ячейки строки
            $sheet->setCellValue('A' . $currentRow, $index + 1); // № пп
            $sheet->getCell('B' . $currentRow)->setValueExplicit($empTabNum ?: '—', DataType::TYPE_STRING); // Таб. Номер
            $sheet->setCellValue('C' . $currentRow, $empFullName); // ФИО
            $sheet->setCellValue('D' . $currentRow, $employee->position ?? '—'); // Профессия/должность
            $sheet->setCellValue('E' . $currentRow, $employee->level_4_name ?? $employee->department ?? '—'); // Место работы
            $sheet->setCellValue('F' . $currentRow, $employee->rank ?? '—'); // Разряд
            $sheet->setCellValue('G' . $currentRow, $learningType); // Вид обучения
            $sheet->setCellValue('H' . $currentRow, $dbRow?->markitog ?? 'зачет'); // Оценка теории
            $sheet->setCellValue('I' . $currentRow, $dbRow?->markpractic ?? ''); // Оценка практики
            $sheet->setCellValue('J' . $currentRow, $courseName); // Присваиваемая профессия / курс (J:K)
            $sheet->setCellValue('L' . $currentRow, $dbRow?->assignedgrade ?? ''); // Присваиваемый разряд

            $certNum = $dbRow?->documentnumber ?? $dbRow?->regnumber ?? '';
            $sheet->getCell('M' . $currentRow)->setValueExplicit((string)$certNum, DataType::TYPE_STRING); // № удостоверения
            $sheet->setCellValue('N' . $currentRow, ''); // Подпись
        }

        return $spreadsheet;
    }

        private function prepareSheetForPrintAndProtect(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet, int $startDataRow = 17, array $textColumns = ['C', 'D', 'G', 'I']): void
    {
        // 1. Настройка страницы для корректной печати (A4, альбомная, все колонки на 1 лист по ширине)
        $pageSetup = $sheet->getPageSetup();
        $pageSetup->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE);
        $pageSetup->setPaperSize(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A4);
        $pageSetup->setFitToWidth(1);
        $pageSetup->setFitToHeight(0);
        $sheet->setShowGridlines(true);

        // 2. Расчёт точной высоты каждой строки по длине самого длинного текста в ней
        $highestRow = $sheet->getHighestRow();
        for ($row = $startDataRow; $row <= $highestRow; $row++) {
            $maxLines = 1;
            foreach ($textColumns as $col) {
                $val = trim((string) $sheet->getCell($col . $row)->getValue());
                if ($val === '') continue;

                $colWidth = $sheet->getColumnDimension($col)->getWidth();
                if ($colWidth <= 0) {
                    $colWidth = 22;
                }
                $effectiveCharsPerLine = max(10, (int) floor($colWidth * 0.85));
                $linesCount = 0;
                foreach (explode("\n", $val) as $paragraph) {
                    $linesCount += max(1, (int) ceil(mb_strlen($paragraph) / $effectiveCharsPerLine));
                }
                if ($linesCount > $maxLines) {
                    $maxLines = $linesCount;
                }
            }

            if ($maxLines > 1) {
                $sheet->getRowDimension($row)->setRowHeight($maxLines * 15 + 8);
            }
        }

        // 3. Защита листа: запрещаем редактирование данных, разрешаем ТОЛЬКО форматирование столбцов и строк
        $protection = $sheet->getProtection();
        $protection->setSheet(true);
        $protection->setFormatColumns(false); // false = разрешить менять ширину столбцов
        $protection->setFormatRows(false);    // false = разрешить менять высоту строк
        $protection->setSelectLockedCells(false);
        $protection->setSelectUnlockedCells(false);
    }

}
