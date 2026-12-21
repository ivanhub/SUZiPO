<x-layouts.app-with-sidebar>
    <div class="max-w-4xl mx-auto py-12">
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200 flex justify-between items-center">
                <h2 class="text-lg font-semibold text-gray-900">Просмотр аудитории</h2>
                <div class="flex space-x-2">
                    <a href="{{ route('directories.audiences.edit', $audience) }}" 
                       class="px-4 py-2 bg-indigo-600 text-white rounded-md hover:bg-indigo-700 transition">✏️ Редактировать</a>
                    <a href="{{ route('directories.audiences.index') }}" 
                       class="px-4 py-2 bg-gray-500 text-white rounded-md hover:bg-gray-600 transition">← Назад</a>
                </div>
            </div>

            <div class="p-6">
                <div class="grid grid-cols-2 gap-6">
                    <div>
                        <h3 class="text-sm font-medium text-gray-500">Номер аудитории</h3>
                        <p class="mt-1 text-sm font-semibold text-gray-900">{{ $audience->number }}</p>
                    </div>
                    <div>
                        <h3 class="text-sm font-medium text-gray-500">Место нахождения</h3>
                        <p class="mt-1 text-sm text-gray-900">{{ $audience->location ?? '—' }}</p>
                    </div>
                    <div>
                        <h3 class="text-sm font-medium text-gray-500">Ответственное лицо</h3>
                        <p class="mt-1 text-sm text-gray-900">{{ $audience->responsible_person ?? '—' }}</p>
                    </div>
                    <div>
                        <h3 class="text-sm font-medium text-gray-500">Количество мест</h3>
                        <p class="mt-1 text-sm text-gray-900">{{ $audience->seats ?? '—' }}</p>
                    </div>
                    <div class="col-span-2">
                        <h3 class="text-sm font-medium text-gray-500">Примечание</h3>
                        <p class="mt-1 text-sm text-gray-900">{{ $audience->note ?? '—' }}</p>
                    </div>
                    <div>
                        <h3 class="text-sm font-medium text-gray-500">Компьютеры</h3>
                        <p class="mt-1 text-sm text-gray-900">{{ $audience->computers ?? '—' }}</p>
                    </div>
                    <div>
                        <h3 class="text-sm font-medium text-gray-500">Статус блокировки</h3>
                        <p class="mt-1 text-sm text-gray-900">{{ $audience->is_blocked ? 'Заблокирована' : 'Активна' }}</p>
                    </div>
                </div>

                <!-- ПО 1 -->
                @if($audience->po1)
                <div class="mt-6 pt-6 border-t border-gray-200">
                    <h3 class="text-sm font-medium text-gray-500 mb-2">ПО 1</h3>
                    <div class="bg-gray-50 rounded-lg p-4">
                        <p class="text-sm text-gray-900">{{ $audience->po1 }}</p>
                        @if($audience->pc_po1)
                            <p class="text-xs text-gray-500 mt-1">ПК: {{ $audience->pc_po1 }}</p>
                        @endif
                    </div>
                </div>
                @endif

                <!-- ПО 2 -->
                @if($audience->po2)
                <div class="mt-4">
                    <h3 class="text-sm font-medium text-gray-500 mb-2">ПО 2</h3>
                    <div class="bg-gray-50 rounded-lg p-4">
                        <p class="text-sm text-gray-900">{{ $audience->po2 }}</p>
                        @if($audience->pc_po2)
                            <p class="text-xs text-gray-500 mt-1">ПК: {{ $audience->pc_po2 }}</p>
                        @endif
                    </div>
                </div>
                @endif

                <!-- Доступ к ИС -->
                @if($audience->access_to_is)
                <div class="mt-6 pt-6 border-t border-gray-200">
                    <h3 class="text-sm font-medium text-gray-500 mb-2">Доступ к ИС</h3>
                    <p class="text-sm text-gray-900">{{ $audience->access_to_is }}</p>
                </div>
                @endif
            </div>
        </div>
    </div>
</x-layouts.app-with-sidebar>