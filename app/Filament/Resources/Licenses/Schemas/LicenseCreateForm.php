<?php

namespace App\Filament\Resources\Licenses\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;

class LicenseCreateForm
{
    /**
     * @return array<Component>
     */
    public static function components(): array
    {
        return [
            Select::make('plan')
                ->options([
                    'TRIAL' => 'Trial',
                    'STD' => 'Standard',
                    'PRO' => 'Pro',
                    'ENT' => 'Enterprise',
                ])
                ->default('PRO')
                ->required(),
            TextInput::make('customer_name')
                ->maxLength(255),
            TextInput::make('customer_email')
                ->email()
                ->maxLength(255),
            TextInput::make('max_activations')
                ->numeric()
                ->minValue(1)
                ->helperText('Per environment bucket (non-production vs production): each bucket allows this many distinct devices. Prod URL is not required upfront; the prod bucket fills when the app first verifies with production APP_ENV.'),
            Select::make('activation_policy')
                ->options([
                    'block_new' => 'Block new activations when quota is full',
                    'auto_revoke_oldest' => 'Revoke oldest activation when quota is full',
                ])
                ->default(fn (): string => (string) config('license.default_activation_policy', 'block_new'))
                ->required(),
            TextInput::make('expires_in_days')
                ->numeric()
                ->minValue(1)
                ->helperText('Optional. Number of days until the license expires.'),
            TagsInput::make('allowed_domains')
                ->placeholder('e.g. edzero.test')
                ->helperText('Optional domain allowlist for verification.')
                ->columnSpanFull(),
        ];
    }
}
