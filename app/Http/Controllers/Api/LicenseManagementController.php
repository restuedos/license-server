<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\LicenseManagerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use OpenApi\Attributes as OA;

class LicenseManagementController extends Controller
{
    #[OA\Post(
        path: '/api/license/generate',
        operationId: 'licenseGenerate',
        description: 'Membuat license baru dan mengembalikan plaintext `license_key` (sekali tampil). '
            .'Audit tercatat (user, IP, metadata).',
        summary: 'Generate license (admin API)',
        security: [['AdminApiKey' => []]],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'plan', type: 'string', enum: ['TRIAL', 'STD', 'PRO', 'ENT'], nullable: true),
                    new OA\Property(property: 'customer_name', type: 'string', maxLength: 255, nullable: true),
                    new OA\Property(property: 'customer_email', type: 'string', format: 'email', nullable: true),
                    new OA\Property(property: 'max_activations', type: 'integer', minimum: 1, maximum: 1000, nullable: true),
                    new OA\Property(property: 'activation_policy', type: 'string', enum: ['block_new', 'auto_revoke_oldest'], nullable: true),
                    new OA\Property(property: 'expires_in_days', type: 'integer', minimum: 1, maximum: 3650, nullable: true),
                    new OA\Property(
                        property: 'allowed_domains',
                        description: 'Host yang diizinkan untuk aktivasi (mis. edzero.test).',
                        type: 'array',
                        items: new OA\Items(type: 'string', maxLength: 255),
                        nullable: true
                    ),
                ],
                type: 'object'
            )
        ),
        tags: ['Management'],
        responses: [
            new OA\Response(
                response: 201,
                description: 'License dibuat.',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'license_key', type: 'string'),
                        new OA\Property(property: 'status', type: 'string'),
                        new OA\Property(property: 'plan', type: 'string', nullable: true),
                        new OA\Property(property: 'max_activations', type: 'integer'),
                        new OA\Property(property: 'activation_policy', type: 'string'),
                        new OA\Property(property: 'allowed_domains', type: 'array', items: new OA\Items(type: 'string'), nullable: true),
                        new OA\Property(property: 'expires_at', type: 'string', format: 'date-time', nullable: true),
                        new OA\Property(property: 'activation_url', type: 'string', format: 'uri'),
                        new OA\Property(property: 'verify_url', type: 'string'),
                        new OA\Property(property: 'request_hmac_required', type: 'boolean'),
                    ],
                    type: 'object'
                )
            ),
            new OA\Response(
                response: 401,
                description: 'Header X-License-Admin-Key salah atau tidak dikenal.',
                content: new OA\JsonContent(
                    properties: [new OA\Property(property: 'message', type: 'string', example: 'Unauthorized.')],
                    type: 'object'
                )
            ),
            new OA\Response(response: 422, description: 'Validasi body gagal.'),
            new OA\Response(response: 429, description: 'Throttle (license-generate).'),
        ]
    )]
    public function generate(Request $request, LicenseManagerService $manager): JsonResponse
    {
        $user = User::findByAdminApiKey((string) $request->header('X-License-Admin-Key'));
        if ($user === null) {
            return response()->json(['message' => 'Unauthorized.'], 401);
        }

        $allowedPlans = array_keys(config('license.plan_max_activations', []));

        if ($request->has('plan')) {
            $p = $request->input('plan');
            if (is_string($p)) {
                $normalized = strtoupper(trim($p));
                $request->merge(['plan' => $normalized === '' ? null : $normalized]);
            }
        }

        $validated = $request->validate([
            'plan' => ['nullable', 'string', 'max:64', Rule::in($allowedPlans)],
            'customer_name' => ['nullable', 'string', 'max:255'],
            'customer_email' => ['nullable', 'email', 'max:255'],
            'max_activations' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'activation_policy' => ['nullable', 'in:block_new,auto_revoke_oldest'],
            'expires_in_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'allowed_domains' => ['nullable', 'array'],
            'allowed_domains.*' => ['string', 'max:255'],
        ]);

        $license = $manager->generate($validated, [
            'user_id' => $user->id,
            'channel' => 'api',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'metadata' => [
                'endpoint' => 'POST /api/license/generate',
                'request' => $validated,
            ],
        ]);

        return response()->json([
            'license_key' => $license->license_key,
            'status' => $license->status,
            'plan' => $license->plan,
            'max_activations' => $license->max_activations,
            'activation_policy' => $license->activation_policy,
            'allowed_domains' => $license->allowed_domains,
            'expires_at' => optional($license->expires_at)->toIso8601String(),
            'activation_url' => rtrim((string) config('license.activation_url_hint'), '/').'/license/activate',
            'verify_url' => (string) config('license.verify_url_hint'),
            'request_hmac_required' => ((string) config('license.request_hmac_secret')) !== ''
                || (bool) config('license.require_request_hmac', false),
        ], 201);
    }
}
