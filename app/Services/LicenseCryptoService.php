<?php

namespace App\Services;

use Illuminate\Support\Facades\File;

class LicenseCryptoService
{
    public function decryptPayload(string $payload): ?string
    {
        $path = (string) config('license.decrypt_private_key_path');
        if (! File::exists($path)) {
            return null;
        }

        $privateKey = openssl_pkey_get_private(File::get($path));
        if ($privateKey === false) {
            return null;
        }

        $binary = base64_decode($payload, true);
        if ($binary === false) {
            unset($privateKey);

            return null;
        }

        $decrypted = null;
        $ok = openssl_private_decrypt($binary, $decrypted, $privateKey, OPENSSL_PKCS1_OAEP_PADDING);
        unset($privateKey);

        if (! $ok || ! is_string($decrypted)) {
            return null;
        }

        return $decrypted;
    }

    public function signToken(string $token): ?string
    {
        $path = (string) config('license.sign_private_key_path');
        if (! File::exists($path)) {
            return null;
        }

        $privateKey = openssl_pkey_get_private(File::get($path));
        if ($privateKey === false) {
            return null;
        }

        $signature = null;
        $ok = openssl_sign($token, $signature, $privateKey, OPENSSL_ALGO_SHA256);
        unset($privateKey);

        if (! $ok || ! is_string($signature)) {
            return null;
        }

        return base64_encode($signature);
    }
}
