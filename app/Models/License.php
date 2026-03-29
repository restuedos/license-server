<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class License extends Model
{
    protected $fillable = [
        'license_key',
        'key_hash',
        'status',
        'plan',
        'customer_name',
        'customer_email',
        'max_activations',
        'activation_policy',
        'allowed_domains',
        'meta',
        'expires_at',
        'last_verified_at',
    ];

    protected function casts(): array
    {
        return [
            'allowed_domains' => 'array',
            'meta' => 'array',
            'expires_at' => 'datetime',
            'last_verified_at' => 'datetime',
        ];
    }

    public function activations(): HasMany
    {
        return $this->hasMany(LicenseActivation::class);
    }

    public function deviceBlocks(): HasMany
    {
        return $this->hasMany(LicenseDeviceBlock::class);
    }

    public function generationLogs(): HasMany
    {
        return $this->hasMany(LicenseGenerationLog::class);
    }
}
