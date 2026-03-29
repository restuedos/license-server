<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LicenseDeviceBlock extends Model
{
    protected $fillable = [
        'license_id',
        'license_activation_id',
        'device_fingerprint',
        'environment_bucket',
        'reason',
        'blocked_by_user_id',
    ];

    public function license(): BelongsTo
    {
        return $this->belongsTo(License::class);
    }

    /**
     * Activation row this block was created from (null if the row was deleted after blocking).
     */
    public function activation(): BelongsTo
    {
        return $this->belongsTo(LicenseActivation::class, 'license_activation_id');
    }

    public function blockedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocked_by_user_id');
    }

    public static function isBlocked(int $licenseId, string $deviceFingerprint, string $environmentBucket): bool
    {
        return static::query()
            ->where('license_id', $licenseId)
            ->where('device_fingerprint', $deviceFingerprint)
            ->where('environment_bucket', $environmentBucket)
            ->exists();
    }
}
