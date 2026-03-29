<?php

namespace App\Support;

/**
 * Standard JSON fields for verify/heartbeat error bodies consumed by edzero/license-client.
 */
final class LicenseApiResponse
{
    /**
     * When true, license-client must delete local license state (e.g. {@code storage/app/private/license.json}).
     */
    public const INVALIDATE_APP_LICENSE = 'invalidate_app_license';

    /**
     * @return array{valid: false, message: string, self::INVALIDATE_APP_LICENSE?: true}
     */
    public static function invalidBody(string $message, bool $invalidateClientLicenseFile): array
    {
        $payload = ['valid' => false, 'message' => $message];
        if ($invalidateClientLicenseFile) {
            $payload[self::INVALIDATE_APP_LICENSE] = true;
        }

        return $payload;
    }
}
