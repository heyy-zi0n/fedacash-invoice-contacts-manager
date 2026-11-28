<?php

use App\Http\Controllers\Api\CompanySettingController;
use App\Http\Controllers\Api\ContactController;
use App\Http\Controllers\Api\ContactProfileImageController;
use App\Http\Controllers\Api\InvoiceController;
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
Route::post('/contacts/{contact}/profile-image', [ContactProfileImageController::class, 'store'])
    ->name('contacts.profile-image.store');
Route::delete('/contacts/{contact}/profile-image', [ContactProfileImageController::class, 'destroy'])
    ->name('contacts.profile-image.destroy');

Route::apiResource('invoices', InvoiceController::class);

Route::get('/settings/company', [CompanySettingController::class, 'show'])
    ->name('settings.company.show');
Route::post('/settings/company/logo', [CompanySettingController::class, 'uploadLogo'])
    ->name('settings.company.logo.store');
Route::delete('/settings/company/logo', [CompanySettingController::class, 'deleteLogo'])
    ->name('settings.company.logo.destroy');
