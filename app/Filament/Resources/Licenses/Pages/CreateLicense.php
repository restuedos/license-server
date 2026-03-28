<?php

namespace App\Filament\Resources\Licenses\Pages;

use App\Filament\Resources\Licenses\LicenseResource;
use App\Filament\Resources\Licenses\Schemas\LicenseCreateForm;
use App\Services\LicenseManagerService;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

class CreateLicense extends CreateRecord
{
    protected static string $resource = LicenseResource::class;

    public function form(Schema $schema): Schema
    {
        return $this->defaultForm($schema)
            ->components(LicenseCreateForm::components());
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $payload = [
            'plan' => $data['plan'] ?? 'PRO',
            'customer_name' => $data['customer_name'] ?? null,
            'customer_email' => $data['customer_email'] ?? null,
            'max_activations' => $data['max_activations'] ?? null,
            'activation_policy' => $data['activation_policy'] ?? null,
            'expires_in_days' => $data['expires_in_days'] ?? null,
            'allowed_domains' => ! empty($data['allowed_domains']) ? $data['allowed_domains'] : null,
        ];

        $request = request();

        return app(LicenseManagerService::class)->generate($payload, [
            'user_id' => auth()->id(),
            'channel' => 'filament',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'metadata' => [
                'source' => 'filament',
                'form' => $payload,
            ],
        ]);
    }
}
