<?php

namespace App\Filament\Resources\Licenses\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class LicenseForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('license_key')
                    ->disabled()
                    ->dehydrated(false)
                    ->columnSpanFull(),
                Select::make('status')
                    ->options([
                        'active' => 'Active',
                        'suspended' => 'Suspended',
                    ])
                    ->required(),
                Select::make('plan')
                    ->options([
                        'TRIAL' => 'Trial',
                        'STD' => 'Standard',
                        'PRO' => 'Pro',
                        'ENT' => 'Enterprise',
                    ])
                    ->required(),
                TextInput::make('customer_name')
                    ->maxLength(255),
                TextInput::make('customer_email')
                    ->email()
                    ->maxLength(255),
                TextInput::make('max_activations')
                    ->numeric()
                    ->minValue(1)
                    ->required()
                    ->helperText('Max distinct devices per bucket (nonprod / prod), not per APP_URL.'),
                Select::make('activation_policy')
                    ->options([
                        'block_new' => 'Block new activations when quota is full',
                        'auto_revoke_oldest' => 'Revoke oldest activation when quota is full',
                    ])
                    ->required(),
                TagsInput::make('allowed_domains')
                    ->placeholder('e.g. edzero.test')
                    ->columnSpanFull(),
                KeyValue::make('meta')
                    ->keyLabel('Key')
                    ->valueLabel('Value')
                    ->columnSpanFull(),
                DateTimePicker::make('expires_at')
                    ->seconds(false),
                DateTimePicker::make('last_verified_at')
                    ->disabled()
                    ->dehydrated(false),
            ]);
    }
}
