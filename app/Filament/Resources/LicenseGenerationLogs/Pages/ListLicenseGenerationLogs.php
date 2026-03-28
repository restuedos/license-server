<?php

namespace App\Filament\Resources\LicenseGenerationLogs\Pages;

use App\Filament\Resources\LicenseGenerationLogs\LicenseGenerationLogResource;
use Filament\Resources\Pages\ListRecords;

class ListLicenseGenerationLogs extends ListRecords
{
    protected static string $resource = LicenseGenerationLogResource::class;
}
