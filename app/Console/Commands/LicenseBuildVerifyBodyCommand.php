<?php

namespace App\Console\Commands;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class LicenseBuildVerifyBodyCommand extends Command
{
    protected $signature = 'license:build-verify-body
                            {license_key : Plaintext license key (mis. EDZ-PRO-2026-...)}
                            {--app-url= : Harus sama dengan APP_URL aplikasi klien (default: license.activation_url_hint)}
                            {--environment=local : Nilai APP_ENV klien}
                            {--device-fingerprint= : Opsional; kosong jika tidak dipakai}
                            {--pretty : JSON ter-indent}';

    protected $description = 'Cetak JSON untuk POST /api/license/verify (payload RSA-OAEP + timestamp/nonce segar; HMAC jika LICENSE_REQUEST_HMAC_SECRET di-set)';

    public function handle(): int
    {
        $path = (string) config('license.decrypt_private_key_path');
        if (! File::exists($path)) {
            $this->error("File private key tidak ada: {$path}");

            return self::FAILURE;
        }

        $private = openssl_pkey_get_private(File::get($path));
        if ($private === false) {
            $this->error('Private key PEM tidak valid.');

            return self::FAILURE;
        }

        $details = openssl_pkey_get_details($private);
        unset($private);

        if (! is_array($details) || empty($details['key'])) {
            $this->error('Tidak bisa menurunkan public key dari private key.');

            return self::FAILURE;
        }

        $public = openssl_pkey_get_public($details['key']);
        if ($public === false) {
            $this->error('Public key turunan tidak valid.');

            return self::FAILURE;
        }

        $plain = (string) $this->argument('license_key');
        $encrypted = null;
        if (! openssl_public_encrypt($plain, $encrypted, $public, OPENSSL_PKCS1_OAEP_PADDING)) {
            $this->error('Enkripsi RSA-OAEP gagal (panjang data melebihi batas untuk ukuran kunci?).');

            return self::FAILURE;
        }
        unset($public);

        $payload = base64_encode($encrypted);

        $appUrl = (string) ($this->option('app-url') ?: config('license.activation_url_hint'));
        if ($appUrl === '') {
            $this->error('Isi --app-url atau set license.activation_url_hint di .env/config.');

            return self::FAILURE;
        }

        $environment = (string) $this->option('environment');
        $timestamp = CarbonImmutable::now()->toIso8601String();
        $nonce = bin2hex(random_bytes(16));
        $deviceFingerprint = (string) $this->option('device-fingerprint');

        $body = [
            'payload' => $payload,
            'app_url' => $appUrl,
            'environment' => $environment,
            'timestamp' => $timestamp,
            'nonce' => $nonce,
            'device_fingerprint' => $deviceFingerprint,
        ];

        $secret = (string) config('license.request_hmac_secret');
        if ($secret !== '') {
            $data = implode('|', [
                $payload,
                $appUrl,
                $environment,
                $timestamp,
                $nonce,
                $deviceFingerprint,
            ]);
            $body['request_signature'] = hash_hmac('sha256', $data, $secret);
        }

        $flags = $this->option('pretty')
            ? JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
            : JSON_UNESCAPED_SLASHES;
        $this->line(json_encode($body, $flags));

        $this->newLine();
        $this->comment('Tempel ke Swagger/curl segera; jangan pakai ulang JSON yang sama (nonce disimpan ±10 menit).');

        return self::SUCCESS;
    }
}
