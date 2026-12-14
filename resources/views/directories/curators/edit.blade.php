<x-layouts.app-with-sidebar>
    <div class="max-w-3xl mx-auto py-12">
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200">
                <h2 class="text-lg font-semibold text-gray-900">Редактирование куратора</h2>
            </div>

            <form action="{{ route('directories.curators.update', $curator) }}" method="POST" class="p-6">
                @csrf
                @method('PUT')

                <div class="mb-4">
                    <label for="fio" class="block text-sm font-medium text-gray-700 mb-2">ФИО *</label>
                    <input type="text" 
                           name="fio" 
                           id="fio" 
                           value="{{ old('fio', $curator->fio) }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent"
                           required>
                    @error('fio')
                        <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div class="mb-4">
                    <label for="profession" class="block text-sm font-medium text-gray-700 mb-2">Профессия/Должность</label>
                    <input type="text" 
                           name="profession" 
                           id="profession" 
                           value="{{ old('profession', $curator->profession) }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent">
                    @error('profession')
                        <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div class="mb-4">
                    <label for="phone" class="block text-sm font-medium text-gray-700 mb-2">Рабочий телефон</label>
                    <input type="text" 
                           name="phone" 
                           id="phone" 
                           value="{{ old('phone', $curator->phone) }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent">
                    @error('phone')
                        <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                    @enderror
                </div>
<!-- Поле: Кабинет -->
<div class="mb-4">
    <label for="office" class="block text-sm font-medium text-gray-700 mb-2">Кабинет</label>
    <input type="text" 
           name="office" 
           id="office" 
           value="{{ old('office', $curator->office) }}"
           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent">
    @error('office')
        <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
    @enderror
</div>
<!-- Поле: Email -->
<div class="mb-4">
    <label for="email" class="block text-sm font-medium text-gray-700 mb-2">Email</label>
    <input type="email" 
           name="email" 
           id="email" 
           value="{{ old('email', $curator->email) }}"
           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent">
    @error('email') 
        <p class="text-red-500 text-xs mt-1">{{ $message }}</p> 
    @enderror
</div>

                <div class="flex justify-end space-x-2">
                    <a href="{{ route('directories.curators.index') }}" 
                       class="px-4 py-2 bg-gray-500 text-white rounded-md hover:bg-gray-600 transition">Отмена</a>
                    <button type="submit" 
                            class="px-4 py-2 bg-indigo-600 text-white rounded-md hover:bg-indigo-700 transition">Сохранить</button>
                </div>
            </form>
        </div>
    </div>
</x-layouts.app-with-sidebar>