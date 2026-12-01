<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;

class LdapKeyService
{
    public function getCredentials(): array
    {
        $secretsPath = storage_path('secrets/ldap_credentials.json');
        
        if (!file_exists($secretsPath)) {
            throw new \RuntimeException('LDAP credentials file not found');
        }
        
        $secrets = json_decode(
            file_get_contents($secretsPath),
            true
        );
        
        // Данные зашифрованы, расшифровываем
        return [
            'username' => $secrets['username'],
            'password' => Crypt::decryptString($secrets['password']),
            'host' => $secrets['host'],
            'base_dn' => $secrets['base_dn'],
        ];
    }
}