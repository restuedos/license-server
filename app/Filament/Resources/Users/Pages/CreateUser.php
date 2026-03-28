<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected ?string $plainAdminApiKey = null;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->plainAdminApiKey = User::generatePlainAdminApiKey();
        $data['admin_api_key_hash'] = hash('sha256', $this->plainAdminApiKey);

        return $data;
    }

    protected function getCreatedNotification(): ?Notification
    {
        return null;
    }

    protected function afterCreate(): void
    {
        Notification::make()
            ->title('Admin API key (copy now — shown once)')
            ->body((string) $this->plainAdminApiKey)
            ->success()
            ->persistent()
            ->send();
    }
}
