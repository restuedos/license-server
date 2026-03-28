<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('regenerateAdminApiKey')
                ->label('Regenerate API key')
                ->color('warning')
                ->requiresConfirmation()
                ->modalDescription('The current key stops working immediately. Copy the new key from the notification that appears after confirming.')
                ->action(function (): void {
                    $plain = User::generatePlainAdminApiKey();
                    $this->record->setAdminApiKeyFromPlain($plain);
                    Notification::make()
                        ->title('New admin API key (copy now)')
                        ->body($plain)
                        ->success()
                        ->persistent()
                        ->send();
                }),
        ];
    }
}
