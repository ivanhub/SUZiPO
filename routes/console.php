<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use App\Console\Commands\GeneratePostgresModels;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Экспорт пользователей и их ролей в JSON
Artisan::command('users:export', function () {
    $users = User::with('roles')->get()->map(function (User $user) {
        return [
            'name'        => $user->name,
            'email'       => $user->email,
            'employee_id' => $user->employee_id,
            'position'    => $user->position,
            'department'  => $user->department,
            'guid'        => $user->guid,
            'domain'      => $user->domain,
            'roles'       => $user->getRoleNames()->toArray(),
        ];
    });

    $path = database_path('seeders/data/users_backup.json');
    File::ensureDirectoryExists(dirname($path));
    File::put($path, $users->toJson(JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

    $this->info("Экспортировано пользователей: {$users->count()} -> {$path}");
})->purpose('Выгрузить пользователей и их роли в JSON');

// Импорт пользователей и их ролей из JSON
Artisan::command('users:import', function () {
    $path = database_path('seeders/data/users_backup.json');

    if (! File::exists($path)) {
        $this->error("Файл не найден: {$path}");
        return;
    }

    $items = json_decode(File::get($path), true);

    foreach ($items as $item) {
        $user = User::updateOrCreate(
            ['email' => $item['email']],
            [
                'name'        => $item['name'],
                'employee_id' => $item['employee_id'] ?? null,
                'position'    => $item['position'] ?? null,
                'department'  => $item['department'] ?? null,
                'guid'        => $item['guid'] ?? null,
                'domain'      => $item['domain'] ?? 'default',
                'password'    => bcrypt(Str::random(32)),
            ]
        );

        if (! empty($item['roles'])) {
            $user->syncRoles($item['roles']);
        }
    }

    $this->info('Импорт пользователей и ролей успешно завершен (' . count($items) . ' чел.).');
})->purpose('Загрузить пользователей и их роли из JSON');