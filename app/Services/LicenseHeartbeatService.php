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
use Illuminate\Support\Arr;

class LicenseHeartbeatService
{
    public function __construct(private readonly LicenseCryptoService $crypto) {}

    /**
     * @param  array<string, mixed>  $validated
     */
    public function heartbeat(array $validated, Request $request): JsonResponse
    {
        if (! LicenseInboundRequestValidator::isAllowedAppUrl((string) $validated['app_url'])) {
            return response()->json(LicenseApiResponse::invalidBody('App URL tidak diizinkan.', true), 403);
        }

        if (! LicenseInboundRequestValidator::isFreshTimestamp((string) $validated['timestamp'])) {
            return response()->json(LicenseApiResponse::invalidBody('Request expired atau timestamp tidak valid.', false), 422);
        }

        if (! LicenseInboundRequestValidator::isNonceFresh((string) $validated['nonce'], LicenseInboundRequestValidator::NONCE_CACHE_SCOPE_HEARTBEAT)) {
            return response()->json(LicenseApiResponse::invalidBody('Nonce sudah pernah dipakai.', false), 422);
        }

        if (! LicenseInboundRequestValidator::heartbeatPayloadSignature($validated)) {
            return response()->json(LicenseApiResponse::invalidBody('Request signature tidak valid.', false), 401);
        }

        $licenseToken = (string) $validated['license_token'];
        $signature = (string) $validated['signature'];

        $claims = $this->crypto->verifyAndDecodeLicenseToken($licenseToken, $signature);
        if ($claims === null) {
            return response()->json(LicenseApiResponse::invalidBody('License token atau signature tidak valid.', true), 422);
        }

        if (! $this->heartbeatClaimsMatchRequest($claims, $validated)) {
            return response()->json(LicenseApiResponse::invalidBody('Token tidak cocok dengan aplikasi ini.', true), 403);
        }

        if (! $this->tokenClaimsNotExpired($claims)) {
            return response()->json(LicenseApiResponse::invalidBody('License token sudah expired.', true), 422);
        }

        $licenseId = Arr::get($claims, 'license_id');
        if (! is_int($licenseId) && ! (is_string($licenseId) && ctype_digit($licenseId))) {
            return response()->json(LicenseApiResponse::invalidBody('Token tidak valid.', true), 422);
        }

        $license = License::query()->find((int) $licenseId);
        if ($license === null) {
            return response()->json(LicenseApiResponse::invalidBody('License tidak ditemukan.', true), 422);
        }

        if (! LicenseInboundRequestValidator::isLicenseUsable($license)) {
            return response()->json(LicenseApiResponse::invalidBody('License tidak aktif atau sudah expired.', true), 422);
        }

        if (! LicenseInboundRequestValidator::isDomainAllowedForLicense($license, (string) $validated['app_url'])) {
            return response()->json(LicenseApiResponse::invalidBody('Domain tidak diizinkan untuk license ini.', true), 403);
        }

        $deviceFingerprint = LicenseInboundRequestValidator::resolveDeviceFingerprint($request, $validated);
        $environmentBucket = LicenseEnvironmentBucket::fromClientEnvironment((string) $validated['environment']);

        if (LicenseDeviceBlock::isBlocked($license->id, $deviceFingerprint, $environmentBucket)) {
            return response()->json(LicenseApiResponse::invalidBody('Device ini diblokir untuk license ini.', true), 422);
        }

        if (! $this->activationExistsForDevice($license, $deviceFingerprint, $environmentBucket)) {
            return response()->json(LicenseApiResponse::invalidBody('Aktivasi device tidak dikenal.', true), 422);
        }

        LicenseInboundRequestValidator::recordClientActivation(
            $license,
            $request,
            $deviceFingerprint,
            (string) $validated['app_url'],
            (string) $validated['environment'],
            $environmentBucket
        );

        return response()->json([
            'valid' => true,
            'message' => 'Heartbeat diterima.',
            'server_time' => CarbonImmutable::now()->toIso8601String(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $claims
     * @param  array<string, mixed>  $validated
     */
    private function heartbeatClaimsMatchRequest(array $claims, array $validated): bool
    {
        return (string) Arr::get($claims, 'app_url', '') === (string) $validated['app_url']
            && (string) Arr::get($claims, 'environment', '') === (string) $validated['environment'];
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private function tokenClaimsNotExpired(array $claims): bool
    {
        $expiresAt = (string) Arr::get($claims, 'expires_at', '');
        if ($expiresAt === '') {
            return false;
        }

        try {
            $expiry = CarbonImmutable::parse($expiresAt);
        } catch (\Throwable) {
            return false;
        }

        $skew = (int) config('license.clock_skew_seconds', 120);

        return $expiry->greaterThanOrEqualTo(CarbonImmutable::now()->subSeconds($skew));
    }

    private function activationExistsForDevice(License $license, string $deviceFingerprint, string $environmentBucket): bool
    {
        return LicenseActivation::query()
            ->where('license_id', $license->id)
            ->where('device_fingerprint', $deviceFingerprint)
            ->where('environment_bucket', $environmentBucket)
            ->exists();
    }
}
