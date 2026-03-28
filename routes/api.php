<?php

use App\Http\Controllers\Api\LicenseManagementController;
use App\Http\Controllers\Api\LicenseVerificationController;
use Illuminate\Support\Facades\Route;

Route::post('/license/verify', [LicenseVerificationController::class, 'verify'])
    ->middleware('throttle:license-verify');
Route::post('/license/generate', [LicenseManagementController::class, 'generate'])
    ->middleware('throttle:license-generate');
