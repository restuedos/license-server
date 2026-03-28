<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Models\User;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(255),
                TextInput::make('email')
                    ->email()
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->maxLength(255),
                TextInput::make('password')
                    ->password()
                    ->revealable()
                    ->required(fn (string $operation): bool => $operation === 'create')
                    ->dehydrated(fn (?string $state): bool => filled($state))
                    ->minLength(8)
                    ->maxLength(255)
                    ->helperText('Leave empty on edit to keep the current password.'),
                Placeholder::make('api_key_status')
                    ->label('License admin API key')
                    ->content(fn (?User $record): string => $record?->hasAdminApiKey()
                        ? 'A key is set. Use “Regenerate API key” on this page to rotate (plain value is never shown).'
                        : 'Will be generated when the user is created.')
                    ->visibleOn('edit'),
            ]);
    }
}
