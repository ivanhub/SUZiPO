<x-layouts.app-with-sidebar>
    <div style="padding: 8px 0 32px 0;">
        <!-- Хлебные крошки -->
        <div class="suzipo-breadcrumbs">
            <a href="{{ route('dashboard') }}" class="suzipo-back-btn" title="Назад к главной">
                <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/>
                </svg>
            </a>
            <div style="font-size: 12px; color: var(--text-secondary); display: flex; align-items: center; gap: 6px;">
                <a href="{{ route('dashboard') }}" style="color: var(--text-secondary); text-decoration: none;">Главная</a>
                <span>›</span>
                <span style="color: var(--text-primary); font-weight: 500;">Расписание</span>
            </div>
        </div>

        <!-- Заголовок -->
        <div style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 16px; margin-bottom: 20px;">
            <h1 class="suzipo-form-title" style="margin-bottom: 0;">Расписание</h1>
        </div>

        <!-- Табы -->
        <div style="display: flex; gap: 0; border-bottom: 1px solid var(--border-color); margin-bottom: 20px; flex-wrap: wrap;">
            @php
                $tabs = [
                    'all' => 'Все',
                    'future' => 'Будущие',
                    'past' => 'Прошедшие',
                    'week' => 'Неделя',
                    'month' => 'Месяц',
                ];
            @endphp
            @foreach($tabs as $key => $label)
                <a href="{{ route('schedule.index', array_merge(request()->query(), ['period' => $key])) }}"
                   class="suzipo-tab-item {{ $period === $key ? 'active' : '' }}">
                    {{ $label }}
                </a>
            @endforeach
        </div>

        <!-- Фильтры -->
        <div class="suzipo-card" style="padding: 16px 20px; margin-bottom: 20px; border: 1px solid var(--border-color);">
            <form method="GET" action="{{ route('schedule.index') }}" id="scheduleFilterForm" style="display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-end;">
                <input type="hidden" name="period" value="{{ $period }}">
                
                <div style="min-width: 160px; flex: 1;">
                    <label class="suzipo-label">Дата</label>
                    <input type="date" name="date" value="{{ request('date') }}" class="suzipo-field req-filter-control"
                           style="height: 38px; padding: 6px 10px !important; font-size: 13px;">
                </div>

                <div style="min-width: 200px; flex: 1;">
                    <label class="suzipo-label">Аудитория</label>
                    <select name="audience_id" class="suzipo-field req-filter-control"
                            style="height: 38px; padding: 6px 10px !important; font-size: 13px;">
                        <option value="">Все аудитории</option>
                        @foreach($audiences as $audience)
                            <option value="{{ $audience->id }}" {{ request('audience_id') == $audience->id ? 'selected' : '' }}>
                                {{ $audience->number }} ({{ $audience->location }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div style="min-width: 200px; flex: 1;">
                    <label class="suzipo-label">Преподаватель</label>
                    <select name="teacher_id" class="suzipo-field req-filter-control"
                            style="height: 38px; padding: 6px 10px !important; font-size: 13px;">
                        <option value="">Все преподаватели</option>
                        @foreach($teachers as $teacher)
                            <option value="{{ $teacher->id }}" {{ request('teacher_id') == $teacher->id ? 'selected' : '' }}>
                                {{ $teacher->fio }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div style="display: flex; gap: 8px;">
                    @if(request()->hasAny(['date', 'audience_id', 'teacher_id']))
                        <a href="{{ route('schedule.index', ['period' => $period]) }}"
                           class="btn-suzipo-cancel" style="padding: 8px 16px; font-size: 12px;">
                            Сбросить
                        </a>
                    @endif
                </div>
            </form>
        </div>

        <!-- Таблица расписания -->
        <div class="suzipo-table-shell" style="overflow-x: auto;">
            @php
                $schedColGroup = '
                <colgroup>
                    <col style="width: 110px;">
                    <col style="width: 110px;">
                    <col style="width: 100px;">
                    <col style="width: 220px;">
                    <col style="width: 220px;">
                    <col style="width: 180px;">
                    <col style="width: 150px;">
                    <col style="width: 100px;">
                </colgroup>';
            @endphp

            <table class="suzipo-table-head" style="min-width: 1200px;">
                {!! $schedColGroup !!}
                <thead>
                    <tr>
                        <th>Дата начала</th>
                        <th>Дата окончания</th>
                        <th>Кабинет</th>
                        <th>Курс</th>
                        <th>Преподаватель</th>
                        <th>Куратор</th>
                        <th>Телефон куратора</th>
                        <th>Кабинет куратора</th>
                    </tr>
                </thead>
            </table>

            <div class="suzipo-table-body-box" style="min-width: 1200px;">
                <table class="suzipo-table-body" style="min-width: 1200px;">
                    {!! $schedColGroup !!}
                    <tbody>
                        @forelse($bookings as $booking)
                        <tr>
                            <td style="font-weight: 500;">{{ $booking->start_date ? $booking->start_date->format('d.m.Y') : '—' }}</td>
                            <td style="color: var(--table-row-text);">{{ $booking->end_date ? $booking->end_date->format('d.m.Y') : '—' }}</td>
                            <td style="color: var(--table-row-text);">{{ $booking->audience->number ?? '—' }}</td>
                            <td style="font-weight: 500;" title="{{ $booking->request->course->course ?? '' }}">
                                {{ $booking->request->course->course ?? '—' }}
                            </td>
                            <td style="color: var(--table-row-text);">{{ $booking->teacher->fio ?? '—' }}</td>
                            <td style="color: var(--table-row-text);">{{ $booking->request->curator->fio ?? '—' }}</td>
                            <td style="color: var(--table-row-text);">{{ $booking->request->curator->phone ?? '—' }}</td>
                            <td style="color: var(--table-row-text);">{{ $booking->request->curator->office ?? '—' }}</td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="8" style="padding: 28px; text-align: center; color: var(--table-row-text); font-size: 13px;">
                                Записей в расписании не найдено
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Пагинация -->
        <div style="margin-top: 20px;">
            {{ $bookings->appends(request()->query())->links() }}
        </div>
    </div>

    <script>
        // Автообновление при изменении фильтров
        document.addEventListener('DOMContentLoaded', function() {
            const form = document.getElementById('scheduleFilterForm');
            if (!form) return;

            // Select и date - по change
            form.querySelectorAll('select, input[type="date"]').forEach(el => {
                el.addEventListener('change', function() {
                    form.submit();
                });
            });
        });
    </script>
</x-layouts.app-with-sidebar>