<?php

namespace App\Filament\Resources\LicenseGenerationLogs\Tables;

use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class GenerationLogsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->sortable(),
                TextColumn::make('user.email')
                    ->label('Admin')
                    ->searchable()
                    ->placeholder('—'),
                TextColumn::make('license.license_key')
                    ->label('License')
                    ->searchable()
                    ->limit(28)
                    ->copyable(),
                TextColumn::make('channel')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'api' => 'info',
                        'filament' => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('ip_address')
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('channel')
                    ->options([
                        'api' => 'API',
                        'filament' => 'Dashboard',
                    ]),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}
