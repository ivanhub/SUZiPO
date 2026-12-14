<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use LdapRecord\Models\ActiveDirectory\User as LdapUser;
use Symfony\Component\HttpFoundation\Response;

class WindowsSsoAuthenticate
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check()) {
            return $next($request);
        }

	// Если пользователь нажал «Выйти» и не зашёл принудительно на /sso — пропускаем авто-вход
	if ($request->session()->get('sso_disabled') && ! $request->is('sso')) {
	    return $next($request);
	}
	// Если пользователь специально перешёл по ссылке /sso, сбрасываем этот флаг:
	if ($request->is('sso')) {
	    $request->session()->forget('sso_disabled');
	}

        $remoteUser = $request->server('REMOTE_USER')
            ?? $request->server('AUTH_USER')
            ?? (app()->isLocal() ? env('LOCAL_SSO_USER') : null);

        if (empty($remoteUser)) {
            return $next($request);
        }

        $samAccountName = Str::afterLast($remoteUser, '\\');


        try {
        // Ищем сотрудника в Active Directory
        $ldapUser = LdapUser::where('samaccountname', '=', $samAccountName)->first();

        if ($ldapUser) {
            $guid = $ldapUser->getConvertedGuid();
            $email = $ldapUser->getFirstAttribute('mail');

            // Если в AD вообще пустые и GUID, и Email — прерываем
            if (empty($guid) && empty($email)) {
                return $next($request);
            }

            // Ищем пользователя в таблице users
            $user = User::query()
                ->where(function ($query) use ($guid, $email) {
                    if (! empty($guid)) {
                        $query->where('guid', $guid);
                    }

                    if (! empty($email)) {
                        $query->orWhereRaw('LOWER(email) = ?', [Str::lower($email)]);
                    }
                })
                ->first();

            // Если пользователя нет в БД
            if (! $user) {
                // Если авторегистрация выключена — никого не создаем и не пускаем
                if (! env('LDAP_AUTO_REGISTER', false)) {
                    return $next($request);
                }

                // Если авторегистрация включена — создаем нового пользователя
                $user = new User();
                $user->password = bcrypt(Str::random(32));
            }

            // Обновляем данные из AD и авторизовываем
            if (! empty($guid)) {
                $user->guid = $guid;
            }
            $user->domain = 'default';
            $user->name = $ldapUser->getFirstAttribute('cn') ?? $samAccountName;
            if (! empty($email)) {
                $user->email = $email;
            } elseif (empty($user->email)) {
                $user->email = $samAccountName . '@rosneft.ru';
            }
            $user->department = $ldapUser->getFirstAttribute('department') ?? $user->department;
            $user->position = $ldapUser->getFirstAttribute('title') ?? $user->position;
            $user->save();

            Auth::login($user, true);
        }
 } catch (\Throwable $e) {
            // 3. Если контроллер домена недоступен — пишем в лог, но не роняем сайт (откроется форма /login)
            Log::warning('LDAP SSO недоступен при входе: ' . $e->getMessage(), [
                'user' => $samAccountName,
            ]);
        }

        return $next($request);
    }
}
