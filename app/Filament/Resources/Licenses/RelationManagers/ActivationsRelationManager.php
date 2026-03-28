<?php

namespace App\Filament\Resources\Licenses\RelationManagers;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ActivationsRelationManager extends RelationManager
{
    protected static string $relationship = 'activations';

    protected static ?string $title = 'Activations';

    public function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('app_url')
            ->columns([
                TextColumn::make('app_url')
                    ->searchable()
                    ->limit(40),
                TextColumn::make('environment')
                    ->badge(),
                TextColumn::make('environment_bucket')
                    ->badge()
                    ->color(fn (?string $state): string => $state === 'prod' ? 'danger' : 'gray')
                    ->label('Bucket'),
                TextColumn::make('device_fingerprint')
                    ->copyable()
                    ->copyableState(fn (?string $state): string => (string) $state)
                    ->limit(24)
                    ->toggleable(),
                TextColumn::make('ip_address')
                    ->toggleable(),
                TextColumn::make('last_seen_at')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('last_seen_at', 'desc')
            ->filters([
                //
            ])
            ->headerActions([
                //
            ])
            ->recordActions([
                DeleteAction::make()
                    ->label('Revoke'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->label('Revoke selected'),
                ]),
            ]);
    }
}
