<?php
// app/Http/Controllers/ScheduleController.php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\RequestsAudience;
use App\Models\RequestsTeachers;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ScheduleController extends Controller
{
    public function index(Request $request): View
    {
        // Определяем период
        $period = $request->get('period', 'all'); // all, future, past, week, month
        
        // Запрос
        $bookings = Booking::with(['audience', 'teacher', 'request.course', 'request.curator'])
            ->when($period, function ($query, $period) {
                switch ($period) {
                    case 'future':
                        $query->where('end_date', '>=', now());
                        break;
                    case 'past':
                        $query->where('end_date', '<', now());
                        break;
                    case 'week':
                        $query->whereBetween('start_date', [now()->startOfWeek(), now()->endOfWeek()]);
                        break;
                    case 'month':
                        $query->whereBetween('start_date', [now()->startOfMonth(), now()->endOfMonth()]);
                        break;
                }
            })
            // Фильтр по аудитории
            ->when($request->filled('audience_id'), fn($q) => $q->where('audience_id', $request->get('audience_id')))
            // Фильтр по преподавателю
            ->when($request->filled('teacher_id'), fn($q) => $q->where('teacher_id', $request->get('teacher_id')))
            // Фильтр по дате
            ->when($request->filled('date'), fn($q) => $q->whereDate('start_date', $request->get('date')))
            // Сортировка
            ->orderBy('start_date', 'desc')
            ->paginate(20);
        
        // Для фильтров
        $audiences = RequestsAudience::orderBy('number')->get();
        $teachers = RequestsTeachers::orderBy('fio')->get();
        
        return view('schedule.index', compact('bookings', 'audiences', 'teachers', 'period'));
    }
public static function getEloquentQuery(): Builder
{
    return Booking::withRequests();
}

}