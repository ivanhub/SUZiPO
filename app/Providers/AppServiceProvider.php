<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Blade;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use LdapRecord\Connection;
use LdapRecord\Container;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Директива для роли URP (urp, urp admin, admin, stsup)
        Blade::if('urp', function () {
            return auth()->user() && auth()->user()->hasAnyRole(['urp', 'urp admin', 'admin', 'stsup']);
        });

        // Директива для роли OOO (ooo, ooo admin, ooo chief, admin, stsup)
        Blade::if('ooo', function () {
            return auth()->user() && auth()->user()->hasAnyRole(['ooo', 'ooo admin', 'ooo chief', 'admin', 'stsup']);
        });

        // Директива для роли ADMIN (только admin)
        Blade::if('admin', function () {
            return auth()->user() && auth()->user()->hasRole('admin');
        });

        // Директива для роли OOKOIT (ookoit, admin, stsup)
        Blade::if('ookoit', function () {
            return auth()->user() && auth()->user()->hasAnyRole(['ookoit', 'admin']);
        });

        // Директива для роли METODIST (metodist, admin, stsup)
        Blade::if('metodist', function () {
            return auth()->user() && auth()->user()->hasAnyRole(['metodist', 'admin']);
        });

        $credentialsPath = storage_path('secrets/ldap_credentials.json');

        if (File::exists($credentialsPath)) {
            $creds = json_decode(File::get($credentialsPath), true);

            if (is_array($creds)) {
                $ldapConfig = array_merge(config('ldap.connections.default', []), [
                    'hosts' => explode(',', $creds['host'] ?? env('LDAP_HOSTS', env('LDAP_HOST'))),
                    'username' => $creds['username'] ?? env('LDAP_USERNAME'),
                    'password' => isset($creds['password']) ? Crypt::decryptString($creds['password']) : env('LDAP_PASSWORD'),
                    'base_dn' => $creds['base_dn'] ?? env('LDAP_BASE_DN'),
                ]);

                Config::set('ldap.connections.default', $ldapConfig);

                // Перезаписываем соединение в LdapRecord с актуальной структурой опций
                Container::addConnection(new Connection($ldapConfig), 'default');
            }
        }

    }
}