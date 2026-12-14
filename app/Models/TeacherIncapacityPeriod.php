<?php
// app/Models/TeacherIncapacityPeriod.php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeacherIncapacityPeriod extends Model
{
    use HasFactory;

    protected $table = 'teachers_incapacity_period';

    protected $fillable = [
        'teacher_id',
        'date_start',
        'date_end',
        'absence_type',
    ];

    protected $casts = [
        'date_start' => 'date',
        'date_end' => 'date',
    ];

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(RequestsTeachers::class, 'teacher_id');
    }
}