<?php

use App\Services\LicenseManagerService;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

Artisan::command('health:check', function () {
    $request = Request::create('/up', 'GET');
    $kernel = app(Kernel::class);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);

    if ($response->getStatusCode() !== 200) {
        $this->error('Health check failed.');

        return 1;
    }

    $this->line('OK');

    return 0;
})->purpose('HTTP health probe for load balancers / Docker healthcheck');

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('license:generate
    {--plan=PRO}
    {--customer-name=}
    {--customer-email=}
    {--max-activations=}
    {--activation-policy=}
    {--expires-in-days=}
    {--allowed-domain=*}', function (LicenseManagerService $manager): void {
    $license = $manager->generate([
        'plan' => (string) $this->option('plan'),
        'customer_name' => $this->option('customer-name'),
        'customer_email' => $this->option('customer-email'),
        'max_activations' => $this->option('max-activations'),
        'activation_policy' => $this->option('activation-policy'),
        'expires_in_days' => $this->option('expires-in-days'),
        'allowed_domains' => $this->option('allowed-domain') ?: null,
    ]);

    $this->info('License created successfully.');
    $this->line('License Key: '.$license->license_key);
    $this->line('Plan: '.($license->plan ?? '-'));
    $this->line('Max Activations: '.$license->max_activations);
    $this->line('Activation Policy: '.$license->activation_policy);
    $this->line('Expires At: '.($license->expires_at?->toIso8601String() ?? 'never'));
})->purpose('Generate license and persist to database');
