<?php

use App\Http\Controllers\Api\ContactController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes (/api/v1)
|--------------------------------------------------------------------------
|
| This file registers the REST API routes for the FedaCash Mini Invoice &
| Contacts Manager. The "/api/v1" prefix is configured in bootstrap/app.php.
|
*/

Route::get('/health', function () {
    return response()->json([
        'status' => 'ok',
        'service' => 'FedaCash Invoice & Contacts Manager API',
        'version' => 'v1',
    ]);
})->name('api.v1.health');

Route::apiResource('contacts', ContactController::class);
