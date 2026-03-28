<?php

namespace App\Support;

/**
 * Maps client-reported {@see $environment} (typically APP_ENV) to quota buckets on the license-server.
 * Must stay aligned with {@see config('license.production_environment_names')}.
 */
final class LicenseEnvironmentBucket
{
    public const NONPROD = 'nonprod';

    public const PROD = 'prod';

    public static function fromClientEnvironment(string $environment): string
    {
        $e = strtolower(trim($environment));
        /** @var array<int, string> $prodNames */
        $prodNames = config('license.production_environment_names', ['production', 'prod']);

        return in_array($e, $prodNames, true) ? self::PROD : self::NONPROD;
    }
}
