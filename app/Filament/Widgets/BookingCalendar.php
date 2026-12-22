<?php

namespace App\Filament\Widgets;

use App\Models\Booking;
use Carbon\Carbon;
use Filament\Widgets\Widget;
use Illuminate\Contracts\View\View;

class BookingCalendar extends Widget
{
    protected string $view = 'filament.widgets.booking-calendar';
    protected int|string|array $columnSpan = 'full';
    protected static ?int $sort = 1;

    public static function canView(): bool
    {
        return true;
    }

    public function render(): View
    {
        return view('filament.widgets.booking-calendar', [
            'bookings' => $this->getBookings(),
        ]);
    }

    public function getBookings(): array
    {
        return Booking::withRequests()
            ->whereNotNull('start_date')
            ->with(['audience', 'teacher', 'request.course'])
            ->get()
            ->map(function ($booking) {
                // Если заполнено request_id ИЛИ запись пришла напрямую из requests — это заявка
                $targetRequestId = $booking->request_id ?: ($booking->source_type === 'request' ? $booking->id : null);
                $isRequest = !empty($targetRequestId);

                if ($booking->status === 'cancelled') {
                    $color = '#ef4444';
                    $textColor = '#ffffff';
                } elseif ($booking->status === 'completed') {
                    $color = '#10b981';
                    $textColor = '#ffffff';
                } else {
                    $color = $isRequest ? '#d97706' : '#fbbf24';
                    $textColor = $isRequest ? '#ffffff' : '#18181b';
                }

                $audienceNum = $booking->audience?->number ?? 'Без ауд.';
                $teacherFio = $booking->teacher?->fio ?? 'Без преп.';
                $courseName = $booking->request?->course?->course;

                $title = $courseName
                    ? "{$audienceNum} — {$teacherFio} ({$courseName})"
                    : "{$audienceNum} — {$teacherFio}";

                $start = Carbon::parse($booking->start_date);
                $end = $booking->end_date ? Carbon::parse($booking->end_date)->addDay() : null;

                return [
                    'id'              => $booking->row_key,
                    'title'           => $title,
                    'start'           => $start->format('Y-m-d'),
                    'end'             => $end?->format('Y-m-d'),
                    'backgroundColor' => $color,
                    'borderColor'     => $color,
                    'textColor'       => $textColor,
                    'audience'        => $audienceNum,
                    'teacher'         => $teacherFio,
                    'status'          => $booking->status,
                    'url'             => $isRequest
                        ? route('requests.edit', $targetRequestId)
                        : '/admin/bookings/' . $booking->id . '/edit',
                ];
            })
            ->values()
            ->toArray();
    }

    public function getStats(): array
    {
        return [
            'total'     => Booking::withRequests()->count(),
            'active'    => Booking::withRequests()->where('status', 'active')->count(),
            'cancelled' => Booking::withRequests()->where('status', 'cancelled')->count(),
            'completed' => Booking::withRequests()->where('status', 'completed')->count(),
        ];
    }
}
