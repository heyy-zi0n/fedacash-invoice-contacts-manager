<?php

use App\Services\ContactCacheService;
use App\Services\InvoiceCacheService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('app:cache-clear', function (ContactCacheService $contactCache, InvoiceCacheService $invoiceCache) {
    $contactCache->invalidate();
    $invoiceCache->invalidate();

    $this->info('Application contact and invoice caches cleared successfully.');
})->purpose('Invalidate application-specific cached contact and invoice listings');
