<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;
use LdapRecord\Laravel\Auth\LdapAuthenticatable;
use LdapRecord\Laravel\Auth\AuthenticatesWithLdap;
use Illuminate\Support\Str;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements LdapAuthenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, HasRoles, AuthenticatesWithLdap;


 protected $fillable = [
        'name',
        'email',
        'password',
        'employee_id',
        'position',
        'department',
	'guid',
        'domain',
	'enable_notifications',   
        'notification_priority',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];


    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'enable_notifications' => 'boolean',  
        ];
    }


    /**
     * Срабатывает ОДИН РАЗ при первичном создании пользователя в БД
     */
    protected static function booted(): void
    {
        static::created(function (User $user) {
            if ($user->roles()->exists() || empty($user->department)) {
                return;
            }

            // ignoreCase: true гарантирует поиск без учета регистра даже в кириллице
            $role = match (true) {
                Str::contains($user->department, ['отдел портальных решений'], ignoreCase: true) => 'admin',
                Str::contains($user->department, ['управление развития персонала', 'урп', 'Учебный центр', 'Сектор технического сопровождения учебного процесса'], ignoreCase: true) => 'urp',
                Str::contains($user->department, ['отдел организации обучения', 'ооо', 'Отдел технического сопровождения процесса обучения'], ignoreCase: true) => 'ooo',
                Str::contains($user->department, ['окоит', 'Отдел обеспечения качества обучения и тренинга', 'информационных технологий'], ignoreCase: true) => 'ookoit',
                Str::contains($user->department, ['метод'], ignoreCase: true) => 'metodist',
                default => null,
            };

            if ($role) {
                $user->assignRole($role);
            }
        });
    }

}
