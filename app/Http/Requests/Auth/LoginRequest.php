<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LdapRecord\Container;
use LdapRecord\Models\ActiveDirectory\User as LdapUser;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'string'],
            'password' => ['required', 'string'],
        ];
    }

    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

             $rawLogin = trim($this->string('email'));
        $password = $this->string('password');

        // 1. Сначала пробуем войти как локальный пользователь из БД (Eloquent) по email или имени
        $localUser = User::whereRaw('LOWER(email) = ?', [Str::lower($rawLogin)])
            ->orWhereRaw('LOWER(name) = ?', [Str::lower($rawLogin)])
            ->first();

        // Если пользователь есть в БД и у него локальный пароль (не случайный LDAP-хэш или не привязан к AD)
        if ($localUser && empty($localUser->guid) && Hash::check($password, $localUser->password)) {
            Auth::login($localUser, $this->boolean('remember'));
            RateLimiter::clear($this->throttleKey());
            return;
        }

        // 2. Пробуем аутентификацию через Active Directory (LDAP)
        // Отрезаем префикс 'rosneft\' если пользователь ввёл 'rosneft\iaaleksandrov6'
        $samAccountName = Str::afterLast($rawLogin, '\\');

        try {
            $ldapUser = LdapUser::query()
                ->where('samaccountname', '=', $samAccountName)
                ->orWhere('mail', '=', $rawLogin)
                ->first();

            if ($ldapUser) {
                $connection = Container::getDefaultConnection();

                // Проверяем пароль пользователя в AD по его Distinguished Name (DN)
                if ($connection->auth()->attempt($ldapUser->getDn(), $password)) {
                    $guid = $ldapUser->getConvertedGuid();
                    $email = $ldapUser->getFirstAttribute('mail') ?? ($samAccountName . '@rosneft.ru');

                    $user = User::query()
                        ->when(! empty($guid), fn ($q) => $q->where('guid', $guid))
                        ->orWhereRaw('LOWER(email) = ?', [Str::lower($email)])
                        ->first();

                    if (! $user) {
                        if (! env('LDAP_AUTO_REGISTER', false)) {
                            RateLimiter::hit($this->throttleKey());
                            throw ValidationException::withMessages([
                                'email' => 'У вас нет доступа к системе. Обратитесь к администратору.',
                            ]);
                        }

                        $user = new User();
                        $user->password = bcrypt(Str::random(32));
                    }

                    if (! empty($guid)) {
                        $user->guid = $guid;
                    }
                    $user->domain = 'default';
                    $user->name = $ldapUser->getFirstAttribute('cn') ?? $samAccountName;
                    $user->email = $email;
                    $user->department = $ldapUser->getFirstAttribute('department') ?? $user->department;
                    $user->position = $ldapUser->getFirstAttribute('title') ?? $user->position;
                    $user->save();

                    Auth::login($user, $this->boolean('remember'));
                    RateLimiter::clear($this->throttleKey());
                    return;
                }
            }
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            // Если контроллер домена временно недоступен — пробуем резервный вход по локальному паролю БД
            if ($localUser && Hash::check($password, $localUser->password)) {
                Auth::login($localUser, $this->boolean('remember'));
                RateLimiter::clear($this->throttleKey());
                return;
            }
        }

        RateLimiter::hit($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => trans('auth.failed'),
        ]);
    }

    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')).'|'.$this->ip());
    }
}
