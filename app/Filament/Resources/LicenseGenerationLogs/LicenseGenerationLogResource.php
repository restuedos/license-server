<?php

namespace App\Filament\Resources\LicenseGenerationLogs;

use App\Filament\Resources\LicenseGenerationLogs\Pages\ListLicenseGenerationLogs;
use App\Filament\Resources\LicenseGenerationLogs\Pages\ViewLicenseGenerationLog;
use App\Filament\Resources\LicenseGenerationLogs\Schemas\GenerationLogInfolist;
use App\Filament\Resources\LicenseGenerationLogs\Tables\GenerationLogsTable;
use App\Models\LicenseGenerationLog;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class LicenseGenerationLogResource extends Resource
{
    protected static ?string $model = LicenseGenerationLog::class;

    protected static ?string $navigationLabel = 'License generation log';

    protected static ?string $modelLabel = 'generation log';

    protected static ?string $pluralModelLabel = 'generation logs';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|\UnitEnum|null $navigationGroup = 'Licenses';

    protected static ?int $navigationSort = 20;

    public static function infolist(Schema $schema): Schema
    {
        return GenerationLogInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return GenerationLogsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLicenseGenerationLogs::route('/'),
            'view' => ViewLicenseGenerationLog::route('/{record}'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    /**
     * @return Builder<LicenseGenerationLog>
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['user', 'license']);
    }
}
