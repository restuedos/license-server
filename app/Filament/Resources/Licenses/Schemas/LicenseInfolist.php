<?php

namespace App\Filament\Resources\Licenses\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class LicenseInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('license_key')
                    ->copyable(),
                TextEntry::make('key_hash')
                    ->copyable(),
                TextEntry::make('status')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'active' ? 'success' : 'warning'),
                TextEntry::make('plan'),
                TextEntry::make('customer_name'),
                TextEntry::make('customer_email'),
                TextEntry::make('max_activations'),
                TextEntry::make('activation_policy'),
                TextEntry::make('allowed_domains')
                    ->formatStateUsing(function (mixed $state): string {
                        if ($state === null || $state === '' || $state === []) {
                            return '—';
                        }
                        if (is_array($state)) {
                            return implode(', ', $state);
                        }
                        if (is_string($state)) {
                            $decoded = json_decode($state, true);
                            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                                return $decoded === [] ? '—' : implode(', ', $decoded);
                            }

                            return $state;
                        }

                        return '—';
                    }),
                TextEntry::make('meta')
                    ->formatStateUsing(function (mixed $state): string {
                        if ($state === null || $state === '' || $state === []) {
                            return '—';
                        }
                        if (is_array($state)) {
                            return json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '—';
                        }
                        if (is_string($state)) {
                            $decoded = json_decode($state, true);
                            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                                return json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '—';
                            }

                            return $state;
                        }

                        return '—';
                    }),
                TextEntry::make('expires_at')
                    ->dateTime(),
                TextEntry::make('last_verified_at')
                    ->dateTime(),
                TextEntry::make('created_at')
                    ->dateTime(),
                TextEntry::make('updated_at')
                    ->dateTime(),
            ]);
    }
}
