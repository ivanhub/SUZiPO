<?php
// app/Http/Controllers/TeacherIncapacityPeriodController.php

namespace App\Http\Controllers;

use App\Models\TeacherIncapacityPeriod;
use App\Models\RequestsTeachers;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;

class TeacherIncapacityPeriodController extends Controller
{
    public function index(Request $request): View
    {
        $search = $request->input('search');
        
        $periods = TeacherIncapacityPeriod::with('teacher')
            ->when($search, function ($query, $search) {
                return $query->whereHas('teacher', function ($q) use ($search) {
                    $q->where('fio', 'ilike', '%' . $search . '%');
                });
            })
            ->orderBy('date_start', 'desc')
            ->paginate(20);

        return view('directories.teacher-incapacity.index', compact('periods'));
    }

    public function create(): View
    {
        $teachers = RequestsTeachers::orderBy('fio')->get();
        return view('directories.teacher-incapacity.create', compact('teachers'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'teacher_id' => 'required|exists:requests_teachers,id',
            'date_start' => 'required|date',
            'date_end' => 'required|date|after_or_equal:date_start',
            'absence_type' => 'required|in:больничный,отпуск',
        ]);

        TeacherIncapacityPeriod::create($validated);

        return redirect()->route('directories.teacher-incapacity.index')
            ->with('success', 'Период отсутствия добавлен.');
    }

    public function edit(TeacherIncapacityPeriod $teacherIncapacity): View
    {
        $teachers = RequestsTeachers::orderBy('fio')->get();
        return view('directories.teacher-incapacity.edit', compact('teacherIncapacity', 'teachers'));
    }

    public function update(Request $request, TeacherIncapacityPeriod $teacherIncapacity): RedirectResponse
    {
        $validated = $request->validate([
            'teacher_id' => 'required|exists:requests_teachers,id',
            'date_start' => 'required|date',
            'date_end' => 'required|date|after_or_equal:date_start',
            'absence_type' => 'required|in:больничный,отпуск',
        ]);

        $teacherIncapacity->update($validated);

        return redirect()->route('directories.teacher-incapacity.index')
            ->with('success', 'Период отсутствия обновлён.');
    }

    public function destroy(TeacherIncapacityPeriod $teacherIncapacity): RedirectResponse
    {
        $teacherIncapacity->delete();

        return redirect()->route('directories.teacher-incapacity.index')
            ->with('success', 'Период отсутствия удалён.');
    }
}