<?php

namespace App\Filament\Resources\Licenses\RelationManagers;

use App\Models\LicenseActivation;
use App\Models\LicenseDeviceBlock;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Forms\Components\Textarea;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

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
                Action::make('blockDevice')
                    ->label('Block device')
                    ->color('danger')
                    ->icon(Heroicon::OutlinedNoSymbol)
                    ->modalHeading('Block this device?')
                    ->modalDescription('This device fingerprint cannot activate again for this license and environment bucket until the block is removed. The activation row is deleted so the slot is freed for other devices.')
                    ->schema([
                        Textarea::make('reason')
                            ->label('Reason (optional)')
                            ->maxLength(2000)
                            ->rows(3),
                    ])
                    ->action(function (LicenseActivation $record, array $data): void {
                        DB::transaction(function () use ($record, $data): void {
                            LicenseDeviceBlock::query()->create([
                                'license_id' => $record->license_id,
                                'license_activation_id' => $record->id,
                                'device_fingerprint' => $record->device_fingerprint,
                                'environment_bucket' => $record->environment_bucket,
                                'reason' => isset($data['reason']) && is_string($data['reason']) && trim($data['reason']) !== ''
                                    ? trim($data['reason'])
                                    : null,
                                'blocked_by_user_id' => Auth::id(),
                            ]);
                            $record->delete();
                        });
                    }),
                DeleteAction::make()
                    ->label('Remove activation'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->label('Remove selected activations'),
                ]),
            ]);
    }
}
