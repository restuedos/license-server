<?php

namespace App\Services;

use App\Models\License;
use App\Models\LicenseActivation;
use App\Models\LicenseDeviceBlock;
use App\Support\LicenseApiResponse;
use App\Support\LicenseEnvironmentBucket;
use App\Support\LicenseInboundRequestValidator;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LicenseVerificationService
{
    public function __construct(private readonly LicenseCryptoService $crypto) {}

    /**
     * @param  array<string, mixed>  $validated
     */
    public function verify(array $validated, Request $request): JsonResponse
    {
        if (! LicenseInboundRequestValidator::isAllowedAppUrl((string) $validated['app_url'])) {
            return response()->json(['valid' => false, 'message' => 'App URL tidak diizinkan.'], 403);
        }

        if (! LicenseInboundRequestValidator::isFreshTimestamp((string) $validated['timestamp'])) {
            return response()->json(['valid' => false, 'message' => 'Request expired atau timestamp tidak valid.'], 422);
        }

        if (! LicenseInboundRequestValidator::isNonceFresh((string) $validated['nonce'], LicenseInboundRequestValidator::NONCE_CACHE_SCOPE_VERIFY)) {
            return response()->json(['valid' => false, 'message' => 'Nonce sudah pernah dipakai.'], 422);
        }

        if (! LicenseInboundRequestValidator::verifyPayloadSignature($validated)) {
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

        if (! LicenseInboundRequestValidator::isLicenseUsable($license)) {
            return response()->json(['valid' => false, 'message' => 'License tidak aktif atau sudah expired.'], 422);
        }

        if (! LicenseInboundRequestValidator::isDomainAllowedForLicense($license, (string) $validated['app_url'])) {
            return response()->json(['valid' => false, 'message' => 'Domain tidak diizinkan untuk license ini.'], 403);
        }

        $deviceFingerprint = LicenseInboundRequestValidator::resolveDeviceFingerprint($request, $validated);
        $environmentBucket = LicenseEnvironmentBucket::fromClientEnvironment((string) $validated['environment']);

        if (LicenseDeviceBlock::isBlocked($license->id, $deviceFingerprint, $environmentBucket)) {
            return response()->json(
                LicenseApiResponse::invalidBody('Device ini diblokir untuk license ini.', true),
                422
            );
        }

        if (! $this->applyActivationPolicy($license, $deviceFingerprint, $environmentBucket)) {
            return response()->json(['valid' => false, 'message' => 'Batas aktivasi device tercapai.'], 422);
        }

        LicenseInboundRequestValidator::recordClientActivation(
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

    private function resolveLicense(string $licenseKey): ?License
    {
        return License::query()->where('key_hash', hash('sha256', $licenseKey))->first();
    }

    /**
     * Enforces max_activations per environment bucket (nonprod vs prod), not per APP_URL.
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
