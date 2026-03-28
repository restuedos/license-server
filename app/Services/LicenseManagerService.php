<?php

namespace App\Services;

use App\Models\License;
use App\Models\LicenseGenerationLog;
use Carbon\CarbonImmutable;

class LicenseManagerService
{
    /**
     * @param  array<string, mixed>  $attributes
     * @param  array{user_id?: int|null, channel: string, ip_address?: string|null, user_agent?: string|null, metadata?: array<string, mixed>|null}|null  $audit
     */
    public function generate(array $attributes = [], ?array $audit = null): License
    {
        $year = date('Y');

        $rawPlan = $attributes['plan'] ?? null;
        $plan = ($rawPlan === null || $rawPlan === '') ? 'PRO' : strtoupper((string) $rawPlan);

        /** @var array<string, int> $allowedByConfig */
        $allowedByConfig = config('license.plan_max_activations', []);
        $allowedPlans = array_keys($allowedByConfig);
        if (! in_array($plan, $allowedPlans, true)) {
            throw new \InvalidArgumentException(
                'Plan tidak valid. Nilai yang diizinkan: '.implode(', ', $allowedPlans).'.'
            );
        }

        $suffix = strtoupper(bin2hex(random_bytes(16)));

        $licenseKey = sprintf('EDZ-%s-%s-%s', $plan, $year, $suffix);

        $expiresAt = null;
        if (isset($attributes['expires_in_days']) && is_numeric($attributes['expires_in_days'])) {
            $days = (int) $attributes['expires_in_days'];
            if ($days > 0) {
                $expiresAt = CarbonImmutable::now()->addDays($days);
            }
        }

        $maxActivations = $this->resolveMaxActivations($plan, $attributes);
        $activationPolicy = $this->resolveActivationPolicy($attributes);

        $license = License::create([
            'license_key' => $licenseKey,
            'key_hash' => hash('sha256', $licenseKey),
            'status' => 'active',
            'plan' => $plan,
            'customer_name' => $attributes['customer_name'] ?? null,
            'customer_email' => $attributes['customer_email'] ?? null,
            'max_activations' => $maxActivations,
            'activation_policy' => $activationPolicy,
            'allowed_domains' => $attributes['allowed_domains'] ?? null,
            'meta' => $attributes['meta'] ?? null,
            'expires_at' => $expiresAt,
        ]);

        if ($audit !== null) {
            LicenseGenerationLog::query()->create([
                'user_id' => $audit['user_id'] ?? null,
                'license_id' => $license->id,
                'channel' => $audit['channel'],
                'ip_address' => $audit['ip_address'] ?? null,
                'user_agent' => $audit['user_agent'] ?? null,
                'metadata' => $audit['metadata'] ?? null,
            ]);
        }

        return $license;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function resolveMaxActivations(string $plan, array $attributes): int
    {
        if (isset($attributes['max_activations']) && is_numeric($attributes['max_activations'])) {
            return max(1, (int) $attributes['max_activations']);
        }

        /** @var array<string, int> $defaults */
        $defaults = config('license.plan_max_activations', []);

        return max(1, (int) ($defaults[$plan] ?? 1));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function resolveActivationPolicy(array $attributes): string
    {
        $policy = strtolower((string) ($attributes['activation_policy'] ?? config('license.default_activation_policy', 'block_new')));

        return in_array($policy, ['block_new', 'auto_revoke_oldest'], true) ? $policy : 'block_new';
    }
}
