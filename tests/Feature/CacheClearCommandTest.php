<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Invoice;
use App\Services\ContactCacheService;
use App\Services\InvoiceCacheService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class CacheClearCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::clear();
    }

    public function test_app_cache_clear_command_rotates_contact_and_invoice_generations_without_flushing_unrelated_cache_keys(): void
    {
        $contact = Contact::factory()->create();
        Invoice::factory()->create(['contact_id' => $contact->id]);

        // Warm both contact and invoice caches
        $this->getJson('/api/v1/contacts')->assertOk();
        $this->getJson('/api/v1/invoices')->assertOk();

        // Store an unrelated framework/application cache key to prove Cache::flush() is not used
        Cache::put('unrelated:framework:key', 'must-survive', 300);

        $contactCache = app(ContactCacheService::class);
        $invoiceCache = app(InvoiceCacheService::class);

        $contactTokenBefore = $contactCache->getGenerationToken();
        $invoiceTokenBefore = $invoiceCache->getGenerationToken();

        $this->artisan('app:cache-clear')
            ->expectsOutputToContain('Application contact and invoice caches cleared successfully.')
            ->assertSuccessful();

        $this->assertNotSame($contactTokenBefore, $contactCache->getGenerationToken());
        $this->assertNotSame($invoiceTokenBefore, $invoiceCache->getGenerationToken());
        $this->assertSame('must-survive', Cache::get('unrelated:framework:key'));
    }
}
