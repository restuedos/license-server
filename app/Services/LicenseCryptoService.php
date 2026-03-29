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

    /**
     * Verify RSA-SHA256 signature on the license token (same keypair as {@see signToken}) and decode claims.
     *
     * @return array<string, mixed>|null
     */
    public function verifyAndDecodeLicenseToken(string $licenseToken, string $signatureBase64): ?array
    {
        $path = (string) config('license.verification_public_key_path');
        if ($path === '' || ! File::exists($path)) {
            return null;
        }

        $publicKey = openssl_pkey_get_public(File::get($path));
        if ($publicKey === false) {
            return null;
        }

        $binarySignature = base64_decode($signatureBase64, true);
        if ($binarySignature === false) {
            unset($publicKey);

            return null;
        }

        $verified = openssl_verify($licenseToken, $binarySignature, $publicKey, OPENSSL_ALGO_SHA256);
        unset($publicKey);

        if ($verified !== 1) {
            return null;
        }

        $json = base64_decode($licenseToken, true);
        if ($json === false) {
            return null;
        }

        /** @var array<string, mixed> $claims */
        $claims = json_decode($json, true) ?? [];
        if ($claims === []) {
            return null;
        }

        return $claims;
    }
}
