<?php

namespace App\Support;

use App\Models\License;
use App\Models\LicenseActivation;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;

/**
 * Shared validation for {@see \App\Http\Controllers\Api\LicenseVerificationController}
 * and {@see \App\Http\Controllers\Api\LicenseHeartbeatController} inbound payloads.
 */
final class LicenseInboundRequestValidator
{
    public const NONCE_CACHE_SCOPE_VERIFY = 'verify';

    public const NONCE_CACHE_SCOPE_HEARTBEAT = 'heartbeat';

    public static function isAllowedAppUrl(string $appUrl): bool
    {
        /** @var array<int, string> $allowed */
        $allowed = config('license.allowed_app_urls', []);
        if ($allowed === []) {
            return true;
        }

        $requestHost = parse_url($appUrl, PHP_URL_HOST);
        if (! is_string($requestHost) || $requestHost === '') {
            return false;
        }

        $normalizedAllowed = array_map(static function (string $url): string {
            $host = parse_url($url, PHP_URL_HOST);

            return is_string($host) ? strtolower($host) : '';
        }, $allowed);

        $requestHostLower = strtolower($requestHost);

        foreach ($normalizedAllowed as $allowedHost) {
            if ($allowedHost === '') {
                continue;
            }
            if (self::hostMatchesAllowlistEntry($requestHostLower, $allowedHost)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Exact host match or a single subdomain suffix (e.g. app.edzero.test → edzero.test).
     */
    public static function hostMatchesAllowlistEntry(string $requestHostLower, string $allowedHostLower): bool
    {
        if ($requestHostLower === $allowedHostLower) {
            return true;
        }

        return str_ends_with($requestHostLower, '.'.$allowedHostLower);
    }

    public static function isFreshTimestamp(string $timestamp): bool
    {
        try {
            $value = CarbonImmutable::parse($timestamp);
        } catch (\Throwable) {
            return false;
        }

        $skew = (int) config('license.clock_skew_seconds', 120);
        $now = CarbonImmutable::now();

        return $value->betweenIncluded($now->subSeconds($skew), $now->addSeconds($skew));
    }

    public static function isNonceFresh(string $nonce, string $scope): bool
    {
        $cacheKey = 'license_api_nonce_'.$scope.'_'.hash('sha256', $nonce);
        if (Cache::has($cacheKey)) {
            return false;
        }

        Cache::put($cacheKey, true, now()->addMinutes(10));

        return true;
    }

    /**
     * HMAC over verify payload fields (order must match license-client {@code signOutboundRequest}).
     *
     * @param  array<string, mixed>  $validated
     */
    public static function verifyPayloadSignature(array $validated): bool
    {
        $secret = (string) config('license.request_hmac_secret');
        $requireHmac = (bool) config('license.require_request_hmac', false);

        if ($secret === '') {
            return ! $requireHmac;
        }

        $provided = (string) Arr::get($validated, 'request_signature', '');
        if ($provided === '') {
            return false;
        }

        $data = implode('|', [
            (string) Arr::get($validated, 'payload', ''),
            (string) Arr::get($validated, 'app_url', ''),
            (string) Arr::get($validated, 'environment', ''),
            (string) Arr::get($validated, 'timestamp', ''),
            (string) Arr::get($validated, 'nonce', ''),
            (string) Arr::get($validated, 'device_fingerprint', ''),
        ]);

        return hash_equals(hash_hmac('sha256', $data, $secret), $provided);
    }

    /**
     * HMAC over heartbeat payload fields (order must match license-client {@code signHeartbeatRequest}).
     *
     * @param  array<string, mixed>  $validated
     */
    public static function heartbeatPayloadSignature(array $validated): bool
    {
        $secret = (string) config('license.request_hmac_secret');
        $requireHmac = (bool) config('license.require_request_hmac', false);

        if ($secret === '') {
            return ! $requireHmac;
        }

        $provided = (string) Arr::get($validated, 'request_signature', '');
        if ($provided === '') {
            return false;
        }

        $data = implode('|', [
            (string) Arr::get($validated, 'license_token', ''),
            (string) Arr::get($validated, 'signature', ''),
            (string) Arr::get($validated, 'app_url', ''),
            (string) Arr::get($validated, 'environment', ''),
            (string) Arr::get($validated, 'timestamp', ''),
            (string) Arr::get($validated, 'nonce', ''),
            (string) Arr::get($validated, 'device_fingerprint', ''),
        ]);

        return hash_equals(hash_hmac('sha256', $data, $secret), $provided);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public static function resolveDeviceFingerprint(Request $request, array $validated): string
    {
        $provided = (string) Arr::get($validated, 'device_fingerprint', '');
        if ($provided !== '') {
            return substr($provided, 0, 128);
        }

        return hash('sha256', implode('|', [
            (string) $request->ip(),
            (string) $request->userAgent(),
            (string) Arr::get($validated, 'app_url', ''),
        ]));
    }

    public static function isLicenseUsable(License $license): bool
    {
        if ($license->status !== 'active') {
            return false;
        }

        if ($license->expires_at !== null && $license->expires_at->isPast()) {
            return false;
        }

        return true;
    }

    public static function isDomainAllowedForLicense(License $license, string $appUrl): bool
    {
        $host = parse_url($appUrl, PHP_URL_HOST);
        if (! is_string($host) || $host === '') {
            return false;
        }

        /** @var array<int, string>|null $allowedDomains */
        $allowedDomains = $license->allowed_domains;
        if ($allowedDomains === null || $allowedDomains === []) {
            return true;
        }

        return in_array(strtolower($host), array_map('strtolower', $allowedDomains), true);
    }

    public static function recordClientActivation(
        License $license,
        Request $request,
        string $deviceFingerprint,
        string $appUrl,
        string $environment,
        string $environmentBucket
    ): void {
        LicenseActivation::updateOrCreate(
            [
                'license_id' => $license->id,
                'environment_bucket' => $environmentBucket,
                'device_fingerprint' => $deviceFingerprint,
            ],
            [
                'app_url' => $appUrl,
                'environment' => $environment,
                'ip_address' => (string) $request->ip(),
                'user_agent' => (string) $request->userAgent(),
                'last_seen_at' => now(),
            ]
        );

        $license->forceFill(['last_verified_at' => now()])->save();
    }
}
