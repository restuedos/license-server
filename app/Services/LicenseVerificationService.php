<?php

namespace App\Services;

use App\Models\License;
use App\Models\LicenseActivation;
use App\Support\LicenseEnvironmentBucket;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;

class LicenseVerificationService
{
    public function __construct(private readonly LicenseCryptoService $crypto) {}

    /**
     * @param  array<string, mixed>  $validated
     */
    public function verify(array $validated, Request $request): JsonResponse
    {
        if (! $this->isAllowedAppUrl((string) $validated['app_url'])) {
            return response()->json(['valid' => false, 'message' => 'App URL tidak diizinkan.'], 403);
        }

        if (! $this->isFreshTimestamp((string) $validated['timestamp'])) {
            return response()->json(['valid' => false, 'message' => 'Request expired atau timestamp tidak valid.'], 422);
        }

        if (! $this->isNonceFresh((string) $validated['nonce'])) {
            return response()->json(['valid' => false, 'message' => 'Nonce sudah pernah dipakai.'], 422);
        }

        if (! $this->verifyRequestSignature($validated)) {
            return response()->json(['valid' => false, 'message' => 'Request signature tidak valid.'], 401);
        }

        $licenseKey = $this->crypto->decryptPayload((string) $validated['payload']);
        if ($licenseKey === null) {
            return response()->json(['valid' => false, 'message' => 'Payload lisensi gagal didekripsi.'], 422);
        }

        $license = $this->resolveLicense($licenseKey);
        if ($license === null) {
            return response()->json(['valid' => false, 'message' => 'License key tidak valid.'], 422);
        }

        if (! $this->isLicenseUsable($license)) {
            return response()->json(['valid' => false, 'message' => 'License tidak aktif atau sudah expired.'], 422);
        }

        if (! $this->isDomainAllowedForLicense($license, (string) $validated['app_url'])) {
            return response()->json(['valid' => false, 'message' => 'Domain tidak diizinkan untuk license ini.'], 403);
        }

        $deviceFingerprint = $this->resolveDeviceFingerprint($request, $validated);
        $environmentBucket = LicenseEnvironmentBucket::fromClientEnvironment((string) $validated['environment']);
        if (! $this->applyActivationPolicy($license, $deviceFingerprint, $environmentBucket)) {
            return response()->json(['valid' => false, 'message' => 'Batas aktivasi device tercapai.'], 422);
        }

        $this->recordActivation(
            $license,
            $request,
            $deviceFingerprint,
            (string) $validated['app_url'],
            (string) $validated['environment'],
            $environmentBucket
        );

        $claims = [
            'license_id' => $license->id,
            'app_url' => (string) $validated['app_url'],
            'environment' => (string) $validated['environment'],
            'environment_bucket' => $environmentBucket,
            'plan' => $license->plan,
            'issued_at' => CarbonImmutable::now()->toIso8601String(),
            'expires_at' => $this->resolveTokenExpiry($license)->toIso8601String(),
        ];

        $licenseToken = base64_encode(json_encode($claims, JSON_UNESCAPED_SLASHES));
        $signature = $this->crypto->signToken($licenseToken);

        if ($signature === null) {
            return response()->json(['valid' => false, 'message' => 'Gagal menandatangani license token.'], 500);
        }

        return response()->json([
            'valid' => true,
            'message' => 'License valid.',
            'license_token' => $licenseToken,
            'signature' => $signature,
        ]);
    }

    private function isAllowedAppUrl(string $appUrl): bool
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
            if ($this->hostMatchesAllowlistEntry($requestHostLower, $allowedHost)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Exact host match or a single subdomain suffix (e.g. app.edzero.test → edzero.test).
     */
    private function hostMatchesAllowlistEntry(string $requestHostLower, string $allowedHostLower): bool
    {
        if ($requestHostLower === $allowedHostLower) {
            return true;
        }

        return str_ends_with($requestHostLower, '.'.$allowedHostLower);
    }

    private function isFreshTimestamp(string $timestamp): bool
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

    private function isNonceFresh(string $nonce): bool
    {
        $cacheKey = 'license_nonce_'.hash('sha256', $nonce);
        if (Cache::has($cacheKey)) {
            return false;
        }

        Cache::put($cacheKey, true, now()->addMinutes(10));

        return true;
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function verifyRequestSignature(array $validated): bool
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

        $expected = hash_hmac('sha256', $data, $secret);

        return hash_equals($expected, $provided);
    }

    private function resolveLicense(string $licenseKey): ?License
    {
        return License::query()->where('key_hash', hash('sha256', $licenseKey))->first();
    }

    private function isLicenseUsable(License $license): bool
    {
        if ($license->status !== 'active') {
            return false;
        }

        if ($license->expires_at !== null && $license->expires_at->isPast()) {
            return false;
        }

        return true;
    }

    private function isDomainAllowedForLicense(License $license, string $appUrl): bool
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

    /**
     * @param  array<string, mixed>  $validated
     */
    private function resolveDeviceFingerprint(Request $request, array $validated): string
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

    /**
     * Enforces max_activations per environment bucket (nonprod vs prod), not per APP_URL.
     * Prod slot is consumed on first verify with a production APP_ENV and whatever APP_URL is then.
     */
    private function applyActivationPolicy(License $license, string $deviceFingerprint, string $environmentBucket): bool
    {
        $exists = LicenseActivation::query()
            ->where('license_id', $license->id)
            ->where('device_fingerprint', $deviceFingerprint)
            ->where('environment_bucket', $environmentBucket)
            ->exists();

        if ($exists) {
            return true;
        }

        $current = $this->countDistinctActivationsForBucket($license->id, $environmentBucket);

        if ($current < $license->max_activations) {
            return true;
        }

        if ($license->activation_policy !== 'auto_revoke_oldest') {
            return false;
        }

        $oldest = LicenseActivation::query()
            ->where('license_id', $license->id)
            ->where('environment_bucket', $environmentBucket)
            ->orderBy('last_seen_at')
            ->orderBy('created_at')
            ->first();

        if ($oldest === null) {
            return false;
        }

        $oldest->delete();

        return true;
    }

    private function countDistinctActivationsForBucket(int $licenseId, string $environmentBucket): int
    {
        $value = LicenseActivation::query()
            ->where('license_id', $licenseId)
            ->where('environment_bucket', $environmentBucket)
            ->selectRaw('count(distinct device_fingerprint) as cnt')
            ->value('cnt');

        return (int) $value;
    }

    private function recordActivation(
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

    private function resolveTokenExpiry(License $license): CarbonImmutable
    {
        $ttlExpiry = CarbonImmutable::now()->addSeconds((int) config('license.token_ttl_seconds', 86400));

        if ($license->expires_at === null) {
            return $ttlExpiry;
        }

        $licenseExpiry = CarbonImmutable::instance($license->expires_at);

        return $licenseExpiry->lessThan($ttlExpiry) ? $licenseExpiry : $ttlExpiry;
    }
}
