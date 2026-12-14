<x-layouts.app-with-sidebar>
    <div class="max-w-3xl mx-auto py-12">
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200">
                <h2 class="text-lg font-semibold text-gray-900">Редактирование периода отсутствия</h2>
            </div>

            <form action="{{ route('directories.teacher-incapacity.update', $teacherIncapacity) }}" method="POST" class="p-6"
                @csrf
                @method('PUT')

                <div class="mb-4">
                    <label for="teacher_id" class="block text-sm font-medium text-gray-700 mb-2">Преподаватель *</label>
                    <select name="teacher_id" id="teacher_id" 
                            class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent"
                            required>
                        <option value="">--- Выберите преподавателя ---</option>
                        @foreach($teachers as $teacher)
                            <option value="{{ $teacher->id }}" {{ old('teacher_id', $teacherIncapacity->teacher_id) == $teacher->id ? 'selected' : '' }}>
                                {{ $teacher->fio }}
                            </option>
                        @endforeach
                    </select>
                    @error('teacher_id')
                        <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div class="mb-4">
                    <label for="date_start" class="block text-sm font-medium text-gray-700 mb-2">Дата начала *</label>
                    <input type="date" 
                           name="date_start" 
                           id="date_start" 
                           value="{{ old('date_start', $teacherIncapacity->date_start ? $teacherIncapacity->date_start->format('Y-m-d') : '') }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent"
                           required>
                    @error('date_start')
                        <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div class="mb-4">
                    <label for="date_end" class="block text-sm font-medium text-gray-700 mb-2">Дата окончания *</label>
                    <input type="date" 
                           name="date_end" 
                           id="date_end" 
                           value="{{ old('date_end', $teacherIncapacity->date_end ? $teacherIncapacity->date_end->format('Y-m-d') : '') }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent"
                           required>
                    @error('date_end')
                        <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div class="mb-4">
                    <label for="absence_type" class="block text-sm font-medium text-gray-700 mb-2">Тип отсутствия *</label>
                    <select name="absence_type" id="absence_type" 
                            class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent"
                            required>
                        <option value="больничный" {{ old('absence_type', $teacherIncapacity->absence_type) == 'больничный' ? 'selected' : '' }}>Больничный</option>
                        <option value="отпуск" {{ old('absence_type', $teacherIncapacity->absence_type) == 'отпуск' ? 'selected' : '' }}>Отпуск</option>
                    </select>
                    @error('absence_type')
                        <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex justify-end space-x-2">
                    <a href="{{ route('directories.teacher-incapacity.index') }}" 
                       class="px-4 py-2 bg-gray-500 text-white rounded-md hover:bg-gray-600 transition">Отмена</a>
                    <button type="submit" 
                            class="px-4 py-2 bg-indigo-600 text-white rounded-md hover:bg-indigo-700 transition">Сохранить</button>
                </div>
            </form>
        </div>
    </div>
</x-layouts.app-with-sidebar>