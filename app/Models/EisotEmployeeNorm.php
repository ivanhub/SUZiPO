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
    public static function checkEmployeeRequiresEisot(?string $tabNumber, ?string $fio, ?string $courseName): bool
    {
        if (!$courseName || (!$tabNumber && !$fio)) {
            return false;
        }

        $courseNorm = mb_strtolower(trim($courseName), 'UTF-8');

        $query = static::where('requires_eisot', true);

        if ($tabNumber) {
            $query->where('tab_number', trim($tabNumber));
        } elseif ($fio) {
            $query->whereRaw('LOWER(TRIM(fio)) = ?', [mb_strtolower(trim($fio), 'UTF-8')]);
        }

        $norms = $query->get(['competence_name']);

        foreach ($norms as $norm) {
            $comp = mb_strtolower(trim($norm->competence_name), 'UTF-8');
            if ($comp !== '' && (str_contains($courseNorm, $comp) || str_contains($comp, $courseNorm))) {
                return true;
            }
        }

        return false;
    }
}
