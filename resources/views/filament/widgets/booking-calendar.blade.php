<x-filament-widgets::widget>
    <div class="fi-section rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10" style="padding: 1.25rem;">
        {{-- Шапка с легендой цветов на чистых стилях --}}
        <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem; margin-bottom: 1rem;">
            <h2 style="font-size: 1rem; font-weight: 600; margin: 0;">
                Календарь занятости аудиторий и преподавателей
            </h2>

            <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 1rem; font-size: 0.75rem; opacity: 0.85;">
                <span style="display: inline-flex; align-items: center; gap: 0.4rem;">
                    <span style="width: 10px; height: 10px; border-radius: 50%; background-color: #d97706; display: inline-block;"></span>
                    Из заявки
                </span>
                <span style="display: inline-flex; align-items: center; gap: 0.4rem;">
                    <span style="width: 10px; height: 10px; border-radius: 50%; background-color: #fbbf24; display: inline-block;"></span>
                    Ручная бронь
                </span>
                <span style="display: inline-flex; align-items: center; gap: 0.4rem;">
                    <span style="width: 10px; height: 10px; border-radius: 50%; background-color: #10b981; display: inline-block;"></span>
                    Завершено
                </span>
                <span style="display: inline-flex; align-items: center; gap: 0.4rem;">
                    <span style="width: 10px; height: 10px; border-radius: 50%; background-color: #ef4444; display: inline-block;"></span>
                    Отменено
                </span>
            </div>
        </div>

        <div 
            id="booking-calendar"
            data-bookings="{{ json_encode($bookings) }}"
        ></div>
    </div>

    <style>
        /* Сетка и границы */
        .fc-theme-standard td,
        .fc-theme-standard th,
        .fc-theme-standard .fc-scrollgrid {
            border-color: rgba(156, 163, 175, 0.2) !important;
        }

        /* Убираем белый фон у шапки дней недели (ПН, ВТ, СР...) */
.fc .fc-scrollgrid-section-header > *,
.fc .fc-scrollgrid-section-header table,
.fc .fc-col-header,
.fc .fc-col-header-cell,
.fc thead {
    background-color: transparent !important;
    background: transparent !important;
}
.fc .fc-col-header-cell {
    background-color: rgba(156, 163, 175, 0.1) !important;
}
.fc .fc-col-header-cell-cushion {
    padding: 8px 4px !important;
    font-size: 12px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: inherit !important;
    text-decoration: none !important;
}

        /* Кнопки управления FullCalendar */
        .fc .fc-button-primary {
            background-color: rgba(156, 163, 175, 0.15) !important;
            border-color: rgba(156, 163, 175, 0.25) !important;
            color: inherit !important;
            border-radius: 0.5rem !important;
            font-size: 0.8125rem !important;
            font-weight: 500 !important;
            padding: 0.35rem 0.75rem !important;
            box-shadow: none !important;
            transition: all 0.15s ease;
        }
        .fc .fc-button-primary:hover,
        .fc .fc-button-primary:not(:disabled).fc-button-active {
            background-color: #fbbf24 !important;
            border-color: #fbbf24 !important;
            color: #18181b !important;
            font-weight: 600 !important;
        }

        /* Плашки событий */
        .fc-event {
            cursor: pointer;
            padding: 3px 8px !important;
            border-radius: 6px !important;
            font-size: 12px !important;
            font-weight: 600 !important;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.2);
            transition: transform 0.15s ease, opacity 0.15s ease;
        }
        .fc-event:hover {
            opacity: 0.92;
            transform: translateY(-1px);
        }

        .fc-daygrid-day {
            min-height: 105px;
        }
/* Тёмная тема для годового вида (multiMonthYear) */
.fc .fc-multimonth {
    border-color: rgba(156, 163, 175, 0.2) !important;
    background-color: transparent !important;
}
.fc .fc-multimonth-header {
    background-color: rgba(156, 163, 175, 0.08) !important;
}
.fc .fc-multimonth-title {
    color: inherit !important;
    font-weight: 600 !important;
    text-transform: capitalize;
}
.fc .fc-multimonth-daygrid {
    background-color: transparent !important;
}
    </style>
</x-filament-widgets::widget>
