<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Invoice;
use App\Services\ContactCacheService;
use App\Services\InvoiceCacheService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InvoiceApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::clear();
    }

    public function test_can_list_invoices_with_eager_loaded_contact_and_without_n_plus_one_queries(): void
    {
        $contacts = Contact::factory()->count(4)->create();

        foreach ($contacts as $index => $contact) {
            Invoice::factory()->create([
                'contact_id' => $contact->id,
                'amount' => (string) (($index + 1) * 250.00),
                'due_date' => '2026-12-15',
                'description' => "Service engagement #{$index}",
                'status' => Invoice::STATUS_SENT,
            ]);
        }

        DB::enableQueryLog();
        $response = $this->getJson('/api/v1/invoices');
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $response->assertOk()
            ->assertJsonCount(4, 'data')
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'contact_id',
                        'amount',
                        'due_date',
                        'description',
                        'status',
                        'contact' => [
                            'id',
                            'name',
                            'email',
                            'phone',
                            'company',
                            'profile_image_url',
                        ],
                        'created_at',
                        'updated_at',
                    ],
                ],
                'meta' => [
                    'current_page',
                    'from',
                    'last_page',
                    'per_page',
                    'to',
                    'total',
                ],
                'links' => [
                    'first',
                    'last',
                    'prev',
                    'next',
                ],
                'message',
            ]);

        // Ensure invoice_number is not included
        $this->assertArrayNotHasKey('invoice_number', $response->json('data.0'));

        // Eager loading must execute at most 3 queries (COUNT, SELECT invoices, SELECT contacts WHERE id IN (...))
        $this->assertLessThanOrEqual(3, count($queries));
    }

    public function test_cached_invoice_pagination_links_remain_host_relative(): void
    {
        Invoice::factory()->count(3)->create();

        $this->getJson('http://host-alpha.example.test/api/v1/invoices?page=1&per_page=2')->assertOk();
        $second = $this->getJson('http://host-beta.example.test/api/v1/invoices?page=1&per_page=2')->assertOk();

        $links = $second->json('links');
        $this->assertSame('/api/v1/invoices?page=1&per_page=2', $links['first']);
        $this->assertSame('/api/v1/invoices?page=2&per_page=2', $links['next']);
        $this->assertStringNotContainsString('host-alpha.example.test', json_encode($links));
    }

    public function test_can_show_existing_invoice_with_contact_and_returns_404_when_missing(): void
    {
        $contact = Contact::factory()->create([
            'name' => 'Fatoumata Diallo',
            'email' => 'f.diallo@sahel.example.test',
            'company' => 'Sahel Solar Energy Systems',
        ]);

        $invoice = Invoice::factory()->create([
            'contact_id' => $contact->id,
            'amount' => '1425.75',
            'due_date' => '2026-12-20',
            'description' => 'Solar microgrid consultation',
            'status' => Invoice::STATUS_PAID,
        ]);

        $this->getJson("/api/v1/invoices/{$invoice->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $invoice->id)
            ->assertJsonPath('data.amount', '1425.75')
            ->assertJsonPath('data.due_date', '2026-12-20')
            ->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('data.contact.id', $contact->id)
            ->assertJsonPath('data.contact.name', 'Fatoumata Diallo')
            ->assertJsonPath('data.contact.company', 'Sahel Solar Energy Systems')
            ->assertJsonPath('message', 'Invoice retrieved successfully.');

        $this->getJson('/api/v1/invoices/999999')
            ->assertNotFound()
            ->assertExactJson(['message' => 'Invoice not found.']);
    }

    public function test_can_create_invoice_and_invalidates_invoice_and_contact_caches(): void
    {
        $contact = Contact::factory()->create();

        // Warm both caches
        $this->getJson('/api/v1/contacts')->assertOk()->assertJsonPath('data.0.invoices_count', 0);
        $this->getJson('/api/v1/invoices')->assertOk()->assertJsonCount(0, 'data');

        $contactCache = app(ContactCacheService::class);
        $invoiceCache = app(InvoiceCacheService::class);
        $contactTokenBefore = $contactCache->getGenerationToken();
        $invoiceTokenBefore = $invoiceCache->getGenerationToken();

        $response = $this->postJson('/api/v1/invoices', [
            'contact_id' => $contact->id,
            'amount' => '1850.50',
            'due_date' => '2026-12-25',
            'description' => '  Warehouse Inventory System Setup  ',
            'status' => '  SENT ',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.contact_id', $contact->id)
            ->assertJsonPath('data.amount', '1850.50')
            ->assertJsonPath('data.due_date', '2026-12-25')
            ->assertJsonPath('data.description', 'Warehouse Inventory System Setup')
            ->assertJsonPath('data.status', 'sent')
            ->assertJsonPath('data.contact.id', $contact->id)
            ->assertJsonPath('message', 'Invoice created successfully.');

        $this->assertNotSame($contactTokenBefore, $contactCache->getGenerationToken());
        $this->assertNotSame($invoiceTokenBefore, $invoiceCache->getGenerationToken());

        // Subsequent contact list fetch reflects updated invoices_count = 1
        $this->getJson('/api/v1/contacts')
            ->assertOk()
            ->assertJsonPath('data.0.invoices_count', 1);
    }

    public function test_put_requires_all_invoice_fields_while_patch_supports_partial_updates_and_contact_reassignment(): void
    {
        $contactA = Contact::factory()->create();
        $contactB = Contact::factory()->create();

        $invoice = Invoice::factory()->create([
            'contact_id' => $contactA->id,
            'amount' => '500.00',
            'due_date' => '2026-12-10',
            'description' => 'Original Description',
            'status' => Invoice::STATUS_DRAFT,
        ]);

        // PUT with missing fields fails with 422
        $this->putJson("/api/v1/invoices/{$invoice->id}", [
            'status' => 'sent',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['contact_id', 'amount', 'due_date', 'description']);

        // Full PUT succeeds
        $this->putJson("/api/v1/invoices/{$invoice->id}", [
            'contact_id' => $contactB->id,
            'amount' => '750.25',
            'due_date' => '2026-12-18',
            'description' => 'Updated Description via PUT',
            'status' => Invoice::STATUS_SENT,
        ])
            ->assertOk()
            ->assertJsonPath('data.contact_id', $contactB->id)
            ->assertJsonPath('data.amount', '750.25')
            ->assertJsonPath('data.status', 'sent');

        // Partial PATCH updating only status succeeds
        $this->patchJson("/api/v1/invoices/{$invoice->id}", [
            'status' => Invoice::STATUS_PAID,
        ])
            ->assertOk()
            ->assertJsonPath('data.contact_id', $contactB->id)
            ->assertJsonPath('data.amount', '750.25')
            ->assertJsonPath('data.status', 'paid');
    }

    public function test_can_delete_invoice_and_subsequently_delete_parent_contact(): void
    {
        $contact = Contact::factory()->create();
        $invoice = Invoice::factory()->create([
            'contact_id' => $contact->id,
        ]);

        // While invoice exists, deleting the contact returns 409
        $this->deleteJson("/api/v1/contacts/{$contact->id}")
            ->assertStatus(409);

        // Delete the invoice
        $this->deleteJson("/api/v1/invoices/{$invoice->id}")
            ->assertOk()
            ->assertExactJson([
                'data' => null,
                'message' => 'Invoice deleted successfully.',
            ]);

        $this->assertDatabaseMissing('invoices', ['id' => $invoice->id]);

        // Now the parent contact can be deleted cleanly
        $this->deleteJson("/api/v1/contacts/{$contact->id}")
            ->assertOk();

        $this->assertDatabaseMissing('contacts', ['id' => $contact->id]);
    }

    public function test_invoice_validation_rejects_invalid_contact_amount_due_date_description_and_status(): void
    {
        $contact = Contact::factory()->create();

        // Nonexistent contact_id, zero amount, invalid date format, empty description, invalid status
        $this->postJson('/api/v1/invoices', [
            'contact_id' => 999999,
            'amount' => 0,
            'due_date' => '15-12-2026',
            'description' => '',
            'status' => 'overdue',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['contact_id', 'amount', 'due_date', 'description', 'status']);

        // Negative amount and >2 decimal places
        $this->postJson('/api/v1/invoices', [
            'contact_id' => $contact->id,
            'amount' => -15.50,
            'due_date' => '2026-12-15',
            'description' => 'Negative check',
            'status' => 'draft',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['amount']);

        $this->postJson('/api/v1/invoices', [
            'contact_id' => $contact->id,
            'amount' => '100.999',
            'due_date' => '2026-12-15',
            'description' => 'Three decimals check',
            'status' => 'draft',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['amount']);
    }

    public function test_invoice_listing_supports_status_filter_contact_filter_search_with_escaped_wildcards_and_pagination(): void
    {
        $contactA = Contact::factory()->create([
            'name' => 'Kwame Boateng',
            'company' => '100% Digital_Studio',
        ]);
        $contactB = Contact::factory()->create([
            'name' => 'Chinedu Okafor',
            'company' => '1000 DigitalXStudio',
        ]);

        $inv1 = Invoice::factory()->create([
            'contact_id' => $contactA->id,
            'description' => '50% Deposit_Milestone',
            'status' => Invoice::STATUS_PAID,
        ]);

        Invoice::factory()->create([
            'contact_id' => $contactB->id,
            'description' => '500 DepositXMilestone',
            'status' => Invoice::STATUS_DRAFT,
        ]);

        // Filter by status=paid
        $this->getJson('/api/v1/invoices?status=paid')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $inv1->id);

        // Filter by contact_id
        $this->getJson("/api/v1/invoices?contact_id={$contactA->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $inv1->id);

        // Search description with literal '%'
        $this->getJson('/api/v1/invoices?'.http_build_query(['search' => '50%']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $inv1->id);

        // Search contact company with literal '_'
        $this->getJson('/api/v1/invoices?'.http_build_query(['search' => 'Digital_Studio']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $inv1->id);

        // Invalid status filter returns 422
        $this->getJson('/api/v1/invoices?status=invalid_status')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
    }

    public function test_invoice_listing_is_cached_for_60_seconds_and_expires_after_ttl(): void
    {
        $invoice = Invoice::factory()->create([
            'description' => 'Initial Cached Invoice Description',
        ]);

        $this->getJson('/api/v1/invoices')
            ->assertOk()
            ->assertJsonPath('data.0.description', 'Initial Cached Invoice Description');

        // Direct DB update bypassing controller invalidation
        DB::table('invoices')
            ->where('id', $invoice->id)
            ->update(['description' => 'Direct DB Mutated Description']);

        // At +30s, cached description is returned
        $this->travel(30)->seconds();
        $this->getJson('/api/v1/invoices')
            ->assertOk()
            ->assertJsonPath('data.0.description', 'Initial Cached Invoice Description');

        // At +61s, cache expires and fresh DB description is returned
        $this->travel(31)->seconds();
        $this->getJson('/api/v1/invoices')
            ->assertOk()
            ->assertJsonPath('data.0.description', 'Direct DB Mutated Description');
    }

    public function test_updating_contact_invalidates_cached_invoice_listings(): void
    {
        $contact = Contact::factory()->create([
            'name' => 'Before Contact Update',
        ]);

        Invoice::factory()->create([
            'contact_id' => $contact->id,
        ]);

        // Warm invoice listing cache
        $this->getJson('/api/v1/invoices')
            ->assertOk()
            ->assertJsonPath('data.0.contact.name', 'Before Contact Update');

        // Update the contact via PATCH /api/v1/contacts/{id}
        $this->patchJson("/api/v1/contacts/{$contact->id}", [
            'name' => 'After Contact Update',
        ])->assertOk();

        // Invoice listing immediately reflects the updated contact name
        $this->getJson('/api/v1/invoices')
            ->assertOk()
            ->assertJsonPath('data.0.contact.name', 'After Contact Update');
    }

    public function test_empty_patch_request_does_not_rotate_invoice_or_contact_cache_tokens_while_real_updates_do_and_failed_updates_do_not(): void
    {
        $contact = Contact::factory()->create();
        $invoice = Invoice::factory()->create([
            'contact_id' => $contact->id,
            'status' => Invoice::STATUS_DRAFT,
        ]);

        $invoiceCache = app(InvoiceCacheService::class);
        $contactCache = app(ContactCacheService::class);

        $this->getJson('/api/v1/invoices')->assertOk();
        $this->getJson('/api/v1/contacts')->assertOk();

        $invoiceTokenInitial = $invoiceCache->getGenerationToken();
        $contactTokenInitial = $contactCache->getGenerationToken();

        // 1. Empty PATCH {} must not rotate either token
        $this->patchJson("/api/v1/invoices/{$invoice->id}", [])
            ->assertOk()
            ->assertJsonPath('data.status', 'draft');
        $this->assertSame($invoiceTokenInitial, $invoiceCache->getGenerationToken());
        $this->assertSame($contactTokenInitial, $contactCache->getGenerationToken());

        // 2. Failed PATCH (422) must not rotate either token
        $this->patchJson("/api/v1/invoices/{$invoice->id}", [
            'amount' => -10,
        ])->assertUnprocessable();
        $this->assertSame($invoiceTokenInitial, $invoiceCache->getGenerationToken());
        $this->assertSame($contactTokenInitial, $contactCache->getGenerationToken());

        // 3. Real PATCH changing status rotates invoice token (and preserves contact token since contact_id did not change)
        $this->patchJson("/api/v1/invoices/{$invoice->id}", [
            'status' => Invoice::STATUS_PAID,
        ])->assertOk();
        $this->assertNotSame($invoiceTokenInitial, $invoiceCache->getGenerationToken());
        $this->assertSame($contactTokenInitial, $contactCache->getGenerationToken());
    }
}
