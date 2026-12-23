<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EisotEmployeeNorm extends Model
{
    protected $table = 'eisot_employee_norms';

        protected $fillable = [
        'workplace_id',
        'tab_number',
        'fio',
        'workplace_name',
        'position',
        'work_location',
        'competence_name',
        'last_passed_date',
        'protocol_number',
        'competence_status',
        'valid_until',
        'validity_period',
        'training_type',
        'absence_from',
        'absence_to',
        'absence_type',
        'assigned_from',
        'org_unit',
        'department_code',
        'staff_category',
        'note',
        'requires_eisot',
        'source_sheet',
    ];

    protected $casts = [
        'requires_eisot'   => 'boolean',
        'last_passed_date' => 'date',
        'valid_until'      => 'date',
        'absence_from'     => 'date',
        'absence_to'       => 'date',
        'assigned_from'    => 'date',
    ];


    public function parentProtocol(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_protocol_id', 'prot_id');
    }

    public function childProtocols()
    {
        return $this->hasMany(self::class, 'parent_protocol_id', 'prot_id');
    }
    
    // Проверяет, требуется ли сотруднику ЕИСОТ по указанной программе обучения
    // public static function checkEmployeeRequiresEisot(?string $tabNumber, ?string $fio, ?string $courseName): bool
    // {
    //     if (!$tabNumber && !$fio) {
    //         return false;
    //     }

    //     $query = static::where('requires_eisot', true);

    //     if ($tabNumber) {
    //         $cleanTab = ltrim(trim($tabNumber), '0');
    //         $query->where(function ($q) use ($tabNumber, $cleanTab) {
    //             $q->where('tab_number', trim($tabNumber))
    //               ->orWhere('tab_number', $cleanTab);
    //         });
    //     } elseif ($fio) {
    //         $query->whereRaw('LOWER(TRIM(fio)) = ?', [mb_strtolower(trim($fio), 'UTF-8')]);
    //     }

    //     $norms = $query->get(['competence_name', 'source_sheet']);
    //     if ($norms->isEmpty()) {
    //         return false;
    //     }

    //     if (!$courseName) {
    //         return true;
    //     }

    //     $courseNorm = self::normalizeProgramString($courseName);

    //     foreach ($norms as $norm) {
    //         $compNorm = self::normalizeProgramString($norm->competence_name);
    //         $sheetNorm = self::normalizeProgramString((string) $norm->source_sheet);

    //         if ($compNorm !== '' && (str_contains($courseNorm, $compNorm) || str_contains($compNorm, $courseNorm))) {
    //             return true;
    //         }
    //         if ($sheetNorm !== '' && (str_contains($courseNorm, $sheetNorm) || str_contains($sheetNorm, $courseNorm))) {
    //             return true;
    //         }

    //         // Сопоставление программ ОТ по ключевым маркерам (А), (Б), (В), высота, первая помощь
    //         if (self::matchesOtProgramMarkers($courseNorm, $compNorm) || self::matchesOtProgramMarkers($courseNorm, $sheetNorm)) {
    //             return true;
    //         }
    //     }

    //     return false;
    // }

    /**
     * Проверяет, требуется ли сотруднику ЕИСОТ.
     * ВРЕМЕННО: проверяем только наличие отметки ЕИСОТ у сотрудника в таблице нормирования без привязки к программе.
     */
    public static function checkEmployeeRequiresEisot(?string $tabNumber, ?string $fio, ?string $courseName = null): bool
    {
        if (!$tabNumber && !$fio) {
            return false;
        }

        $query = static::where('requires_eisot', true);

        if ($tabNumber) {
            $cleanTab = ltrim(trim($tabNumber), '0');
            $query->where(function ($q) use ($tabNumber, $cleanTab) {
                $q->where('tab_number', trim($tabNumber))
                  ->orWhere('tab_number', $cleanTab);
            });
        } elseif ($fio) {
            $query->whereRaw('LOWER(TRIM(fio)) = ?', [mb_strtolower(trim($fio), 'UTF-8')]);
        }

        return $query->exists();
    }


    /**
     * Поиск данных сотрудника в нормировании ЕИСОТ, если его нет в SAP
     */
    public static function findEmployeeInfoByTab(string $tabNumber): ?self
    {
        $cleanTab = ltrim(trim($tabNumber), '0');
        return static::where('tab_number', trim($tabNumber))
            ->orWhere('tab_number', $cleanTab)
            ->orderByDesc('requires_eisot')
            ->first();
    }

    private static function normalizeProgramString(string $str): string
    {
        $s = mb_strtolower(trim($str), 'UTF-8');
        $s = str_replace(['ё', '«', '»', '"', "'"], ['е', '', '', '', ''], $s);
        return preg_replace('/\s+/u', ' ', $s);
    }

    private static function matchesOtProgramMarkers(string $course, string $competence): bool
    {
        if ($course === '' || $competence === '') {
            return false;
        }

        // Проверяем ключевые маркеры программ ОТ
        $markers = ['первая помощь', 'высоте', 'сиз', 'ограниченных и замкнутых', 'электробезопасность'];
        foreach ($markers as $m) {
            if (str_contains($course, $m) && str_contains($competence, $m)) {
                return true;
            }
        }

        // Проверяем буквенные индексы программ ОТ: (а), (б), (в)
        $hasOtContext = str_contains($course, 'охране труда') || str_contains($course, 'от ') || str_starts_with($course, 'от');
        if ($hasOtContext && (str_contains($competence, 'от ') || str_contains($competence, 'программа'))) {
            foreach (['(а)', '(б)', '(в)', 'программа а', 'программа б', 'программа в'] as $code) {
                if (str_contains($course, $code) && str_contains($competence, $code)) {
                    return true;
                }
            }
        }

        return false;
    }

}
