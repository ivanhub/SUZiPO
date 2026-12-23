<x-layouts.app-with-sidebar>
    <div style="padding: 8px 0 32px 0;" x-data="eisotNormsPage()">
        <div class="suzipo-breadcrumbs">
            <a href="{{ route('directories.index') }}" class="suzipo-back-btn" title="Назад к справочникам">
                <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/>
                </svg>
            </a>
            <div style="font-size: 12px; color: var(--text-secondary); display: flex; align-items: center; gap: 6px;">
                <a href="{{ route('dashboard') }}" style="color: var(--text-secondary); text-decoration: none;">Главная</a>
                <span>›</span>
                <a href="{{ route('directories.index') }}" style="color: var(--text-secondary); text-decoration: none;">Справочники</a>
                <span>›</span>
                <span style="color: var(--text-primary); font-weight: 500;">Нормирование ЕИСОТ (УПБиОТ)</span>
            </div>
        </div>

        <!-- Заголовок и счётчики -->
        <div style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 16px; margin-bottom: 20px;">
            <div>
                <h1 class="suzipo-form-title" style="margin-bottom: 4px;">Нормирование ЕИСОТ (УПБиОТ)</h1>
                <p style="font-size: 13px; color: var(--text-secondary); margin: 0;">
                    Всего записей в плане: <strong style="color: var(--text-primary);">{{ number_format($stats['total'], 0, '', ' ') }}</strong>
                    · С отметкой ЕИСОТ: <strong style="color: #D97706;">{{ number_format($stats['eisot'], 0, '', ' ') }}</strong>
                </p>
            </div>
        </div>

        <!-- Карточка загрузки Excel-файла "План обучения с ЕИСОТ" -->
        <div class="suzipo-card" style="padding: 18px 20px; margin-bottom: 22px; border: 1px solid var(--border-color);">
            <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 16px;">
                <div>
                    <div style="font-size: 14px; font-weight: 600; color: var(--text-primary); margin-bottom: 4px;">
                        Загрузка плана обучения с ЕИСОТ (.xlsx / .xls)
                    </div>
                    <div style="font-size: 12px; color: var(--text-secondary);">
                        Потоковый импорт всех листов книги (распознаёт Ид. рабочего места, Таб. №, ФИО, Компетенцию и маркер «ЕИСОТ»)
                    </div>
                </div>

                <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 12px;">
                    <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 12px; color: var(--text-secondary); cursor: pointer;">
                        <input type="checkbox" x-model="truncateBefore" style="accent-color: #FFD100; width: 15px; height: 15px;">
                        <span>Перезаписать текущий план</span>
                    </label>

                    <input type="file" x-ref="excelFile" accept=".xlsx,.xls" @change="uploadPlan($event)" style="display: none;">

                    <button type="button" @click="$refs.excelFile.click()" :disabled="uploading" class="btn-suzipo-save">
                        <span x-show="!uploading">Загрузить файл Excel</span>
                        <span x-show="uploading" x-cloak>Импорт данных...</span>
                    </button>
                </div>
            </div>

            <!-- Прогресс-бар загрузки -->
            <div x-show="uploading || statusMessage" x-cloak style="margin-top: 14px;">
                <div x-show="uploading" style="width: 100%; height: 8px; background-color: var(--bg-page); border-radius: 9999px; overflow: hidden;">
                    <div :style="`width: ${progress}%; height: 100%; background-color: #FFD100; transition: width 0.25s ease;`"></div>
                </div>
                <div x-show="statusMessage" x-text="statusMessage"
                     :style="isError ? 'color: #EF4444; background: rgba(239,68,68,0.1);' : 'color: #10B981; background: rgba(16,185,129,0.12);'"
                     style="margin-top: 8px; padding: 10px 14px; border-radius: 10px; font-size: 13px; font-weight: 500;"></div>
                     <pre x-show="debugInfo" x-text="debugInfo" x-cloak
     style="margin-top: 8px; padding: 12px; border-radius: 10px; background-color: var(--bg-page); border: 1px solid var(--border-color); font-size: 11px; max-height: 260px; overflow: auto; color: var(--text-primary);"></pre>

            </div>
        </div>

        <!-- Панель фильтров -->
        <form method="GET" action="{{ route('eisot.norms.index') }}" style="display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin-bottom: 18px;">
            <input type="text" name="search" value="{{ request('search') }}"
                   placeholder="Поиск по ФИО, табельному №, ID рабочего места или программе..."
                   class="suzipo-field" style="width: 340px; max-width: 100%;">

            <select name="sheet" onchange="this.form.submit()" class="suzipo-field" style="width: 220px;">
                <option value="">Все программы (листы)</option>
                @foreach($sheets as $sheet)
                    <option value="{{ $sheet }}" {{ request('sheet') === $sheet ? 'selected' : '' }}>{{ $sheet }}</option>
                @endforeach
            </select>

            <label style="display: inline-flex; align-items: center; gap: 6px; padding: 8px 12px; border-radius: 10px; background-color: var(--bg-surface); border: 1px solid var(--border-color); font-size: 13px; cursor: pointer;">
                <input type="checkbox" name="only_eisot" value="1" onchange="this.form.submit()"
                       {{ request('only_eisot') === '1' ? 'checked' : '' }} style="accent-color: #FFD100;">
                <span>Только с ЕИСОТ</span>
            </label>

            <button type="submit" class="btn-suzipo-save" style="padding: 8px 16px;">Найти</button>

            @if(request()->hasAny(['search', 'sheet', 'only_eisot']))
                <a href="{{ route('eisot.norms.index') }}" class="btn-suzipo-cancel" style="padding: 8px 14px;">Сбросить</a>
            @endif
        </form>
        <!-- Двухслойная таблица нормирования ЕИСОТ -->
        <div class="suzipo-table-shell">
            <table class="suzipo-table-head">
                <colgroup>
                    <col style="width: 9%;">
                    <col style="width: 9%;">
                    <col style="width: 20%;">
                    <col style="width: 17%;">
                    <col style="width: 25%;">
                    <col style="width: 10%;">
                    <col style="width: 10%;">
                </colgroup>
                <thead>
                    <tr>
                        <th>ID раб. места</th>
                        <th>Таб. №</th>
                        <th>ФИО</th>
                        <th>Должность / Раб. место</th>
                        <th>Компетенция (Программа ОТ)</th>
                        <th>Статус</th>
                        <th style="text-align: center;">ЕИСОТ</th>
                    </tr>
                </thead>
            </table>

            <div class="suzipo-table-body-box">
                <table class="suzipo-table-body">
                    <colgroup>
                        <col style="width: 9%;">
                        <col style="width: 9%;">
                        <col style="width: 20%;">
                        <col style="width: 17%;">
                        <col style="width: 25%;">
                        <col style="width: 10%;">
                        <col style="width: 10%;">
                    </colgroup>
                    <tbody>
                        @forelse($norms as $norm)
                            <tr x-data="{ isEisot: {{ $norm->requires_eisot ? 'true' : 'false' }}, busy: false }" style="text-align: center;">
                                <td style="color: var(--table-head-text);">{{ $norm->workplace_id ?? '—' }}</td>
                                <td style="font-weight: 500;">{{ $norm->tab_number ?? '—' }}</td>
                                <td style="font-weight: 500;" title="{{ $norm->fio }}">{{ $norm->fio ?? '—' }}</td>
                                <td style="color: var(--table-head-text); text-align: left;" title="{{ $norm->position }} / {{ $norm->workplace_name }}">
                                    {{ $norm->position ?? $norm->workplace_name ?? '—' }}
                                </td>
                                <td style="color: var(--table-row-text);" title="{{ $norm->competence_name }}">
                                    {{ $norm->competence_name }}
                                </td>
                                <td style="color: var(--table-head-text); font-size: 12px;">
                                    {{ $norm->competence_status ?? '—' }}
                                </td>
                                <td style="text-align: center;">
                                    <button type="button"
                                            :disabled="busy"
                                            @click="
                                                busy = true;
                                                fetch('{{ route('eisot.norms.toggle', $norm->id) }}', {
                                                    method: 'PATCH',
                                                    headers: {
                                                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                                        'Accept': 'application/json'
                                                    }
                                                })
                                                .then(r => r.json())
                                                .then(d => { if (d.success) isEisot = d.requires_eisot; })
                                                .finally(() => busy = false);
                                            "
                                            :style="isEisot
                                                ? 'background-color: rgba(245, 158, 11, 0.18); color: #D97706; border: 1px solid #F59E0B;'
                                                : 'background-color: var(--bg-page); color: var(--text-secondary); border: 1px solid var(--border-color);'"
                                            style="padding: 4px 12px; border-radius: 9999px; font-size: 11px; font-weight: 700; cursor: pointer; transition: all 0.15s ease;">
                                        <span x-text="isEisot ? 'ЕИСОТ' : 'Нет'"></span>
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" style="padding: 28px; text-align: center; color: var(--table-head-text); font-size: 13px;">
                                    Записи нормирования не найдены. Загрузите файл Excel «План обучения с ЕИСОТ».
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <!-- Пагинация -->
            @if($norms->hasPages())
                <div style="padding: 12px 16px;">
                    {{ $norms->links() }}
                </div>
            @endif
        </div>
    </div>

    <script>
        function eisotNormsPage() {
            return {
                uploading: false,
                progress: 0,
                truncateBefore: true,
                statusMessage: '',
                isError: false,
                debugInfo: '',

                        async uploadPlan(event) {
                    const file = event.target.files[0];
                    if (!file) return;

                    this.uploading = true;
                    this.progress = 5;
                    this.statusMessage = 'Загрузка файла на сервер...';
                    this.isError = false;

                    try {
                        const formData = new FormData();
                        formData.append('file', file);

                        const initRes = await fetch('{{ route('eisot.norms.upload-init') }}', {
                            method: 'POST',
                            headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
                            body: formData
                        });
                        const initData = await initRes.json();
                        if (!initRes.ok) throw new Error(initData.message || 'Ошибка загрузки файла');

                        const sheets = initData.sheets || [];
                        const totalSheets = sheets.length;
                        let totalInserted = 0;
                        let totalEisot = 0;

                        for (let i = 0; i < totalSheets; i++) {
                            this.statusMessage = `Обработка листа ${i + 1} из ${totalSheets}: «${sheets[i]}»...`;
                            this.progress = Math.round(((i + 1) / totalSheets) * 95);

                            const stepRes = await fetch('{{ route('eisot.norms.import-step') }}', {
                                method: 'POST',
                                headers: {
                                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                    'Content-Type': 'application/json',
                                    'Accept': 'application/json'
                                },
                                body: JSON.stringify({
                                    token: initData.token,
                                    sheet_index: i,
                                    truncate: (i === 0 && this.truncateBefore),
                                    is_last: (i === totalSheets - 1)
                                })
                            });
                            const stepData = await stepRes.json();
                            if (!stepRes.ok) throw new Error(stepData.message || `Ошибка на листе ${sheets[i]}`);

                            totalInserted += stepData.result.inserted;
                            totalEisot += stepData.result.eisot;
                        }

                        this.progress = 100;
                        this.statusMessage = `Импорт завершён! Загружено записей: ${totalInserted.toLocaleString('ru-RU')}, из них ЕИСОТ: ${totalEisot.toLocaleString('ru-RU')}.`;
                        setTimeout(() => window.location.reload(), 1200);
                    } catch (err) {
                        this.isError = true;
                        this.statusMessage = err.message;
                    } finally {
                        this.uploading = false;
                        event.target.value = '';
                    }
                }

            };
        }
    </script>
</x-layouts.app-with-sidebar>
