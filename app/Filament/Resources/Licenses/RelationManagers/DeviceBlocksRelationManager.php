<?php

namespace App\Filament\Resources\Licenses\RelationManagers;

use Filament\Actions\DeleteAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class DeviceBlocksRelationManager extends RelationManager
{
    protected static string $relationship = 'deviceBlocks';

    protected static ?string $title = 'Blocked devices';

    public function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('device_fingerprint')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('blockedBy'))
            ->columns([
                TextColumn::make('device_fingerprint')
                    ->label('Fingerprint')
                    ->copyable()
                    ->limit(32),
                TextColumn::make('environment_bucket')
                    ->badge()
                    ->color(fn (?string $state): string => $state === 'prod' ? 'danger' : 'gray'),
                TextColumn::make('blockedBy.name')
                    ->label('Blocked by')
                    ->description(fn ($record): ?string => $record->blockedBy?->email)
                    ->placeholder('—'),
                TextColumn::make('reason')
                    ->limit(40)
                    ->toggleable(),
                TextColumn::make('license_activation_id')
                    ->label('Source activation #')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                DeleteAction::make()
                    ->label('Remove block')
                    ->modalHeading('Remove this device block?')
                    ->modalDescription('The device will be allowed to activate again if within quota and policy.'),
            ]);
    }
}
