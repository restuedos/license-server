<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

#[OA\OpenApi(
    openapi: '3.0.0',
    info: new OA\Info(
        title: 'License Server API',
        version: '1.0.0',
        description: 'Verifikasi license (dipanggil EDZero / license-client) dan generate license (admin). '
            .'Verify membutuhkan payload RSA-OAEP valid; generate membutuhkan header X-License-Admin-Key. '
            .'Keduanya di-throttle.'
    ),
    servers: [
        new OA\Server(
            url: '/',
            description: 'Origin license-server (mis. https://license.edzero.test)'
        ),
    ],
    tags: [
        new OA\Tag(name: 'Verification', description: 'Aktivasi / verify — dipanggil oleh EDZero'),
        new OA\Tag(name: 'Management', description: 'Generate license — membutuhkan admin API key'),
    ],
)]
#[OA\SecurityScheme(
    securityScheme: 'AdminApiKey',
    type: 'apiKey',
    in: 'header',
    name: 'X-License-Admin-Key',
    description: 'Plaintext key yang cocok dengan admin API key user Filament (bukan hash).'
)]
class OpenApiDefinition {}
