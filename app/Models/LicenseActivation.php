<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LicenseActivation extends Model
{
    protected $fillable = [
        'license_id',
        'app_url',
        'environment',
        'environment_bucket',
        'device_fingerprint',
        'ip_address',
        'user_agent',
        'last_seen_at',
    ];

    protected function casts(): array
    {
        return [
            'last_seen_at' => 'datetime',
        ];
    }

    public function license(): BelongsTo
    {
        return $this->belongsTo(License::class);
    }

    /**
     * Block records that referenced this activation when it was created (FK may be null after activation delete).
     */
    public function deviceBlocks(): HasMany
    {
        return $this->hasMany(LicenseDeviceBlock::class, 'license_activation_id');
    }
}
