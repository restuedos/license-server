<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\LicenseHeartbeatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LicenseHeartbeatController extends Controller
{
    public function heartbeat(Request $request, LicenseHeartbeatService $heartbeat): JsonResponse
    {
        $validated = $request->validate([
            'license_token' => ['required', 'string'],
            'signature' => ['required', 'string'],
            'app_url' => ['required', 'url'],
            'environment' => ['required', 'string', 'max:64'],
            'timestamp' => ['required', 'date'],
            'nonce' => ['required', 'string', 'min:16', 'max:128'],
            'request_signature' => ['nullable', 'string'],
            'device_fingerprint' => ['nullable', 'string', 'max:128'],
        ]);

        return $heartbeat->heartbeat($validated, $request);
    }
}
