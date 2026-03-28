<?php

namespace App\Filament\Resources\LicenseGenerationLogs\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class GenerationLogInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('id')
                    ->label('Log ID'),
                TextEntry::make('user.name')
                    ->label('Admin name')
                    ->placeholder('—'),
                TextEntry::make('user.email')
                    ->label('Admin email')
                    ->placeholder('—'),
                TextEntry::make('license.license_key')
                    ->label('License key')
                    ->copyable(),
                TextEntry::make('channel')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'api' => 'info',
                        'filament' => 'success',
                        default => 'gray',
                    }),
                TextEntry::make('ip_address')
                    ->placeholder('—'),
                TextEntry::make('user_agent')
                    ->placeholder('—')
                    ->columnSpanFull(),
                TextEntry::make('metadata')
                    ->formatStateUsing(function (mixed $state): string {
                        if ($state === null || $state === [] || $state === '') {
                            return '—';
                        }
                        if (is_array($state)) {
                            return json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '—';
                        }

                        return (string) $state;
                    })
                    ->columnSpanFull(),
                TextEntry::make('created_at')
                    ->dateTime(),
            ]);
    }
}
