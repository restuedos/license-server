<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'admin_api_key_hash'])]
#[Hidden(['password', 'remember_token', 'admin_api_key_hash'])]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'admin';
    }

    public function licenseGenerationLogs(): HasMany
    {
        return $this->hasMany(LicenseGenerationLog::class);
    }

    public function licenseDeviceBlocks(): HasMany
    {
        return $this->hasMany(LicenseDeviceBlock::class, 'blocked_by_user_id');
    }

    public static function generatePlainAdminApiKey(): string
    {
        return 'lic_'.bin2hex(random_bytes(24));
    }

    public function setAdminApiKeyFromPlain(string $plain): void
    {
        $this->forceFill([
            'admin_api_key_hash' => hash('sha256', $plain),
        ])->save();
    }

    public static function findByAdminApiKey(?string $headerValue): ?self
    {
        if ($headerValue === null || $headerValue === '') {
            return null;
        }

        $hash = hash('sha256', $headerValue);

        return static::query()->where('admin_api_key_hash', $hash)->first();
    }

    public function hasAdminApiKey(): bool
    {
        return $this->admin_api_key_hash !== null && $this->admin_api_key_hash !== '';
    }
}
