<?php

namespace App\Filament\Resources\Licenses\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class LicenseGenerationLogsRelationManager extends RelationManager
{
    protected static string $relationship = 'generationLogs';

    protected static ?string $title = 'Generation audit';

    public function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('user.email')
                    ->label('Admin')
                    ->placeholder('—'),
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
            ->defaultSort('created_at', 'desc');
    }
}
