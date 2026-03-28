<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $email = env('FILAMENT_ADMIN_EMAIL') ?: env('LICENSE_FILAMENT_ADMIN_EMAIL');
        $password = env('FILAMENT_ADMIN_PASSWORD') ?: env('LICENSE_FILAMENT_ADMIN_PASSWORD');
        $name = env('FILAMENT_ADMIN_NAME') ?: env('LICENSE_FILAMENT_ADMIN_NAME', 'License Admin');

        if ($email && $password) {
            $user = User::query()->updateOrCreate(
                ['email' => $email],
                [
                    'name' => $name,
                    'password' => $password,
                    'email_verified_at' => now(),
                ],
            );

            if (! $user->hasAdminApiKey()) {
                $plainFromEnv = env('LICENSE_ADMIN_API_KEY');
                if (is_string($plainFromEnv) && $plainFromEnv !== '') {
                    $user->setAdminApiKeyFromPlain($plainFromEnv);
                } else {
                    $plain = User::generatePlainAdminApiKey();
                    $user->setAdminApiKeyFromPlain($plain);
                    if ($this->command !== null) {
                        $this->command->warn('No LICENSE_ADMIN_API_KEY in environment; a random admin API key was generated.');
                        $this->command->line('Save as LICENSE_ADMIN_API_KEY in license-server .env (and in secure tooling that calls POST /api/license/generate — not in the EDZero app):');
                        $this->command->line($plain);
                    }
                }
            }
        }
    }
}
