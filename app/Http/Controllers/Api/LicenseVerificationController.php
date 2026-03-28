<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\LicenseVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class LicenseVerificationController extends Controller
{
    #[OA\Post(
        path: '/api/license/verify',
        operationId: 'licenseVerify',
        description: 'Menerima license key terenkripsi + metadata aplikasi. `timestamp` wajib dalam ±clock skew dari waktu server. '
            .'Kuota aktivasi: per **bucket** nonprod vs prod (dari `environment` / `LICENSE_PRODUCTION_ENVIRONMENTS`), bukan per `app_url` — deploy prod memakai slot prod saat verify pertama. '
            .'Untuk JSON siap uji: `php artisan license:build-verify-body "EDZ-..." --app-url=...` di host license-server. '
            .'Respons `valid: false` memakai HTTP 401/403/422. Validasi Laravel gagal → 422 `{ message, errors }` tanpa `valid`.',
        summary: 'Verify license (client activation)',
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\MediaType(
                mediaType: 'application/json',
                schema: new OA\Schema(
                    required: ['payload', 'app_url', 'environment', 'timestamp', 'nonce'],
                    properties: [
                        new OA\Property(
                            property: 'payload',
                            description: 'License key terenkripsi RSA-OAEP (base64), menggunakan **encryption public key** license-server.',
                            type: 'string',
                            example: 'BASE64_RSA_OAEP_CIPHERTEXT'
                        ),
                        new OA\Property(property: 'app_url', type: 'string', format: 'uri', example: 'https://edzero.test'),
                        new OA\Property(property: 'environment', type: 'string', maxLength: 64, example: 'local'),
                        new OA\Property(property: 'timestamp', description: 'ISO 8601; harus dalam clock skew server.', type: 'string', example: '2026-03-27T12:00:00+00:00'),
                        new OA\Property(property: 'nonce', type: 'string', minLength: 16, maxLength: 128),
                        new OA\Property(property: 'request_signature', description: 'HMAC-SHA256 jika server mengaktifkan HMAC.', type: 'string', nullable: true),
                        new OA\Property(property: 'device_fingerprint', type: 'string', maxLength: 128, nullable: true),
                    ],
                    type: 'object'
                )
            )
        ),
        tags: ['Verification'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'License diterima; token untuk disimpan di client.',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'valid', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'License valid.'),
                        new OA\Property(property: 'license_token', type: 'string'),
                        new OA\Property(property: 'signature', type: 'string'),
                    ],
                    type: 'object'
                )
            ),
            new OA\Response(
                response: 401,
                description: 'HMAC request tidak valid.',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'valid', type: 'boolean', example: false),
                        new OA\Property(property: 'message', type: 'string'),
                    ],
                    type: 'object'
                )
            ),
            new OA\Response(
                response: 403,
                description: 'App URL atau domain tidak diizinkan.',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'valid', type: 'boolean', example: false),
                        new OA\Property(property: 'message', type: 'string'),
                    ],
                    type: 'object'
                )
            ),
            new OA\Response(
                response: 422,
                description: 'Key tidak valid, expired, batas device, nonce/time, atau validasi Laravel.',
                content: new OA\JsonContent(
                    oneOf: [
                        new OA\Schema(
                            properties: [
                                new OA\Property(property: 'valid', type: 'boolean', example: false),
                                new OA\Property(property: 'message', type: 'string'),
                            ],
                            type: 'object'
                        ),
                        new OA\Schema(
                            properties: [
                                new OA\Property(property: 'message', type: 'string'),
                                new OA\Property(property: 'errors', type: 'object', additionalProperties: new OA\AdditionalProperties(type: 'array', items: new OA\Items(type: 'string'))),
                            ],
                            type: 'object'
                        ),
                    ]
                )
            ),
            new OA\Response(response: 429, description: 'Throttle (license-verify).'),
            new OA\Response(response: 500, description: 'Kesalahan server (mis. gagal sign token).'),
        ]
    )]
    public function verify(Request $request, LicenseVerificationService $verification): JsonResponse
    {
        $validated = $request->validate([
            'payload' => ['required', 'string'],
            'app_url' => ['required', 'url'],
            'environment' => ['required', 'string', 'max:64'],
            'timestamp' => ['required', 'date'],
            'nonce' => ['required', 'string', 'min:16', 'max:128'],
            'request_signature' => ['nullable', 'string'],
            'device_fingerprint' => ['nullable', 'string', 'max:128'],
        ]);

        return $verification->verify($validated, $request);
    }
}
