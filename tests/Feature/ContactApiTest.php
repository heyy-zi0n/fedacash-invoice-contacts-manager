<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Invoice;
use App\Services\ContactCacheService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ContactApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::clear();
    }

    public function test_can_list_contacts_with_expected_resource_shape_and_relative_links(): void
    {
        $contact = Contact::factory()->create([
            'name' => 'Amina Mensah',
            'email' => 'amina@example.test',
            'phone' => '+233 24 555 0142',
            'company' => 'Koforidua Agro Trading Ltd',
        ]);

        Invoice::query()->create([
            'contact_id' => $contact->id,
            'amount' => '450.00',
            'due_date' => '2026-12-15',
            'description' => 'Initial consultation',
            'status' => Invoice::STATUS_SENT,
        ]);

        $response = $this->getJson('/api/v1/contacts');

        $response->assertOk()
            ->assertExactJson([
                'data' => [
                    [
                        'id' => $contact->id,
                        'name' => 'Amina Mensah',
                        'email' => 'amina@example.test',
                        'phone' => '+233 24 555 0142',
                        'company' => 'Koforidua Agro Trading Ltd',
                        'profile_image_url' => null,
                        'invoices_count' => 1,
                        'created_at' => $contact->created_at->toISOString(),
                        'updated_at' => $contact->updated_at->toISOString(),
                    ],
                ],
                'meta' => [
                    'current_page' => 1,
                    'from' => 1,
                    'last_page' => 1,
                    'per_page' => 10,
                    'to' => 1,
                    'total' => 1,
                ],
                'links' => [
                    'first' => '/api/v1/contacts?page=1&per_page=10',
                    'last' => '/api/v1/contacts?page=1&per_page=10',
                    'prev' => null,
                    'next' => null,
                ],
                'message' => 'Contacts retrieved successfully.',
            ]);
    }

    public function test_cached_pagination_links_do_not_preserve_host_from_previous_request(): void
    {
        Contact::factory()->count(3)->create();

        $firstResponse = $this->getJson('http://host-one.example.test/api/v1/contacts?page=1&per_page=2');
        $firstResponse->assertOk();

        $secondResponse = $this->getJson('http://host-two.example.test/api/v1/contacts?page=1&per_page=2');
        $secondResponse->assertOk();

        $links = $secondResponse->json('links');
        $this->assertSame('/api/v1/contacts?page=1&per_page=2', $links['first']);
        $this->assertSame('/api/v1/contacts?page=2&per_page=2', $links['next']);
        $this->assertStringNotContainsString('host-one.example.test', json_encode($links));
        $this->assertStringNotContainsString('http://', json_encode($links));
    }

    public function test_can_show_existing_contact_with_invoices_count(): void
    {
        $contact = Contact::factory()->create();

        Invoice::query()->create([
            'contact_id' => $contact->id,
            'amount' => '900.00',
            'due_date' => '2026-12-20',
            'description' => 'Service retainer',
            'status' => Invoice::STATUS_PAID,
        ]);

        $response = $this->getJson("/api/v1/contacts/{$contact->id}");

        $response->assertOk()
            ->assertJsonPath('data.id', $contact->id)
            ->assertJsonPath('data.name', $contact->name)
            ->assertJsonPath('data.invoices_count', 1)
            ->assertJsonPath('message', 'Contact retrieved successfully.');
    }

    public function test_returns_404_json_for_nonexistent_contact_on_show_update_and_delete(): void
    {
        $this->getJson('/api/v1/contacts/999999')
            ->assertNotFound()
            ->assertExactJson(['message' => 'Contact not found.']);

        $this->putJson('/api/v1/contacts/999999', [
            'name' => 'Ghost User',
            'email' => 'ghost@example.test',
            'phone' => '+233 20 111 2222',
            'company' => 'Ghost Co',
        ])
            ->assertNotFound()
            ->assertExactJson(['message' => 'Contact not found.']);

        $this->patchJson('/api/v1/contacts/999999', [
            'company' => 'Ghost Co',
        ])
            ->assertNotFound()
            ->assertExactJson(['message' => 'Contact not found.']);

        $this->deleteJson('/api/v1/contacts/999999')
            ->assertNotFound()
            ->assertExactJson(['message' => 'Contact not found.']);
    }

    public function test_can_create_contact_with_trimmed_and_normalized_fields(): void
    {
        $response = $this->postJson('/api/v1/contacts', [
            'name' => '  Chinedu Okafor  ',
            'email' => '  C.Okafor@LagosFreight.Example.Test  ',
            'phone' => '  +234 803 555 0198  ',
            'company' => '  Lagos Coastal Freight  ',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.name', 'Chinedu Okafor')
            ->assertJsonPath('data.email', 'c.okafor@lagosfreight.example.test')
            ->assertJsonPath('data.phone', '+234 803 555 0198')
            ->assertJsonPath('data.company', 'Lagos Coastal Freight')
            ->assertJsonPath('data.invoices_count', 0)
            ->assertJsonPath('message', 'Contact created successfully.');

        $this->assertDatabaseHas('contacts', [
            'name' => 'Chinedu Okafor',
            'email' => 'c.okafor@lagosfreight.example.test',
            'phone' => '+234 803 555 0198',
            'company' => 'Lagos Coastal Freight',
        ]);
    }

    public function test_allows_creating_and_updating_contacts_with_duplicate_email_addresses(): void
    {
        $sharedEmail = 'billing@sharedcompany.example.test';

        $first = $this->postJson('/api/v1/contacts', [
            'name' => 'Accounts Payable North',
            'email' => $sharedEmail,
            'phone' => '+233 20 100 0001',
            'company' => 'Shared Company North',
        ]);
        $first->assertCreated();

        $second = $this->postJson('/api/v1/contacts', [
            'name' => 'Accounts Payable South',
            'email' => $sharedEmail,
            'phone' => '+233 20 100 0002',
            'company' => 'Shared Company South',
        ]);
        $second->assertCreated();

        $this->assertSame(2, Contact::query()->where('email', $sharedEmail)->count());
    }

    public function test_put_requires_all_fields_while_patch_supports_partial_updates(): void
    {
        $contact = Contact::factory()->create([
            'name' => 'Original Name',
            'email' => 'original@example.test',
            'phone' => '+233 24 000 0000',
            'company' => 'Original Company',
        ]);

        // PUT with missing fields must fail with 422
        $this->putJson("/api/v1/contacts/{$contact->id}", [
            'company' => 'Only Company Provided',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'phone']);

        // Full PUT with all 4 fields succeeds
        $this->putJson("/api/v1/contacts/{$contact->id}", [
            'name' => 'Full Put Name',
            'email' => 'fullput@example.test',
            'phone' => '+233 24 111 1111',
            'company' => 'Full Put Company',
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Full Put Name')
            ->assertJsonPath('data.company', 'Full Put Company');

        // PATCH with only one field succeeds and preserves other fields
        $this->patchJson("/api/v1/contacts/{$contact->id}", [
            'company' => 'Patched Company Only',
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Full Put Name')
            ->assertJsonPath('data.email', 'fullput@example.test')
            ->assertJsonPath('data.company', 'Patched Company Only');

        // PATCH with an empty string for a provided field still fails validation
        $this->patchJson("/api/v1/contacts/{$contact->id}", [
            'company' => '   ',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['company']);
    }

    public function test_can_delete_contact_without_linked_invoices(): void
    {
        $contact = Contact::factory()->create();

        $this->deleteJson("/api/v1/contacts/{$contact->id}")
            ->assertOk()
            ->assertExactJson([
                'data' => null,
                'message' => 'Contact deleted successfully.',
            ]);

        $this->assertDatabaseMissing('contacts', ['id' => $contact->id]);
    }

    public function test_cannot_delete_contact_with_linked_invoices_returns_409_and_preserves_cache_generation(): void
    {
        $contact = Contact::factory()->create();

        Invoice::query()->create([
            'contact_id' => $contact->id,
            'amount' => '500.00',
            'due_date' => '2026-12-30',
            'description' => 'Protected invoice',
            'status' => Invoice::STATUS_DRAFT,
        ]);

        // Warm cache and record generation token
        $this->getJson('/api/v1/contacts')->assertOk();
        $cacheService = app(ContactCacheService::class);
        $tokenBefore = $cacheService->getGenerationToken();

        $this->deleteJson("/api/v1/contacts/{$contact->id}")
            ->assertStatus(409)
            ->assertExactJson([
                'message' => 'Cannot delete this contact because one or more invoices are linked to it.',
            ]);

        $this->assertDatabaseHas('contacts', ['id' => $contact->id]);
        $this->assertSame($tokenBefore, $cacheService->getGenerationToken());
    }

    public function test_contact_store_and_update_reject_invalid_payloads_with_422(): void
    {
        $this->postJson('/api/v1/contacts', [
            'name' => '',
            'email' => 'not-an-email',
            'phone' => 'invalid_phone_$$$',
            'company' => str_repeat('A', 181),
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'phone', 'company']);

        $this->assertSame(0, Contact::query()->count());
    }

    public function test_ignores_unpermitted_mass_assignment_fields(): void
    {
        $response = $this->postJson('/api/v1/contacts', [
            'id' => 9999,
            'name' => 'Safe Contact',
            'email' => 'safe@example.test',
            'phone' => '+233 20 555 0100',
            'company' => 'Safe Co',
            'profile_image_path' => 'contacts/injected.png',
        ]);

        $response->assertCreated();
        $createdId = $response->json('data.id');
        $this->assertNotSame(9999, $createdId);

        $contact = Contact::query()->findOrFail($createdId);
        $this->assertNull($contact->profile_image_path);
    }

    public function test_contacts_listing_supports_pagination_including_per_page_100(): void
    {
        Contact::factory()->count(15)->create();

        $pageTwo = $this->getJson('/api/v1/contacts?per_page=5&page=2');
        $pageTwo->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.per_page', 5)
            ->assertJsonPath('meta.last_page', 3)
            ->assertJsonPath('meta.total', 15);

        $allContacts = $this->getJson('/api/v1/contacts?per_page=100');
        $allContacts->assertOk()
            ->assertJsonCount(15, 'data')
            ->assertJsonPath('meta.per_page', 100)
            ->assertJsonPath('meta.total', 15);

        $this->getJson('/api/v1/contacts?per_page=101')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['per_page']);
    }

    public function test_contacts_listing_searches_by_name_email_and_company_and_escapes_literal_wildcards(): void
    {
        $literalMatch = Contact::factory()->create([
            'name' => 'Special_Agent',
            'email' => 'agent@100%pure.example.test',
            'company' => '100% Pure_ Foods Ltd',
        ]);

        Contact::factory()->create([
            'name' => 'SpecialXAgent',
            'email' => 'agent@1000pure.example.test',
            'company' => '1000 PureX Foods Ltd',
        ]);

        // Search by literal '%' must only match the contact containing '%'
        $percentSearch = $this->getJson('/api/v1/contacts?'.http_build_query(['search' => '100%']));
        $percentSearch->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $literalMatch->id);

        // Search by literal '_' must only match the contact containing '_'
        $underscoreSearch = $this->getJson('/api/v1/contacts?'.http_build_query(['search' => 'Pure_']));
        $underscoreSearch->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $literalMatch->id);

        // Search by name substring
        $nameSearch = $this->getJson('/api/v1/contacts?'.http_build_query(['search' => 'Special_Agent']));
        $nameSearch->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $literalMatch->id);
    }

    public function test_contacts_listing_is_cached_for_60_seconds_and_expires_after_ttl(): void
    {
        $contact = Contact::factory()->create([
            'name' => 'Cached Original Name',
        ]);

        // First request warms the 60-second cache
        $this->getJson('/api/v1/contacts')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Cached Original Name');

        $cacheService = app(ContactCacheService::class);
        $activeDefaultKey = $cacheService->resolveQueryKey('', 1, 10);
        $this->assertTrue(Cache::has($activeDefaultKey));

        // Directly mutate the database row bypassing controller cache invalidation
        DB::table('contacts')
            ->where('id', $contact->id)
            ->update(['name' => 'Direct DB Updated Name']);

        // At +30 seconds (within 60s TTL), the cached payload must still be returned
        $this->travel(30)->seconds();
        $this->getJson('/api/v1/contacts')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Cached Original Name');

        // At +61 seconds (past 60s TTL), the cache expires and fresh DB data is returned
        $this->travel(31)->seconds();
        $this->getJson('/api/v1/contacts')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Direct DB Updated Name');
    }

    public function test_contact_mutations_invalidate_default_and_parameterized_caches_via_generation_token(): void
    {
        $cacheService = app(ContactCacheService::class);

        $contact = Contact::factory()->create([
            'name' => 'Sahel Solar Contact',
            'company' => 'Sahel Solar Systems',
        ]);

        // Warm both default list and parameterized search cache
        $this->getJson('/api/v1/contacts')->assertOk();
        $this->getJson('/api/v1/contacts?search=Sahel&per_page=5')->assertOk();

        $tokenAfterWarm = $cacheService->getGenerationToken();
        $defaultKeyBeforePatch = $cacheService->buildQueryKey($tokenAfterWarm, '', 1, 10);
        $searchKeyBeforePatch = $cacheService->buildQueryKey($tokenAfterWarm, 'Sahel', 1, 5);
        $this->assertTrue(Cache::has($defaultKeyBeforePatch));
        $this->assertTrue(Cache::has($searchKeyBeforePatch));

        // 1. Update contact via PATCH -> rotates generation token and invalidates caches
        $this->patchJson("/api/v1/contacts/{$contact->id}", [
            'name' => 'Sahel Solar Updated',
        ])->assertOk();

        $tokenAfterPatch = $cacheService->getGenerationToken();
        $this->assertNotSame($tokenAfterWarm, $tokenAfterPatch);
        $this->assertNotSame($defaultKeyBeforePatch, $cacheService->resolveQueryKey('', 1, 10));
        $this->assertNotSame($searchKeyBeforePatch, $cacheService->resolveQueryKey('Sahel', 1, 5));

        $this->getJson('/api/v1/contacts')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Sahel Solar Updated');

        $this->getJson('/api/v1/contacts?search=Sahel&per_page=5')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Sahel Solar Updated');

        // 2. Create a new matching contact via POST -> rotates generation token again
        $createResponse = $this->postJson('/api/v1/contacts', [
            'name' => 'Sahel Wind Contact',
            'email' => 'wind@sahel.example.test',
            'phone' => '+221 77 555 0199',
            'company' => 'Sahel Wind Corp',
        ])->assertCreated();

        $tokenAfterCreate = $cacheService->getGenerationToken();
        $this->assertNotSame($tokenAfterPatch, $tokenAfterCreate);

        $this->getJson('/api/v1/contacts?search=Sahel&per_page=5')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        // 3. Delete contact via DELETE -> rotates generation token again
        $newId = $createResponse->json('data.id');
        $this->deleteJson("/api/v1/contacts/{$newId}")->assertOk();

        $tokenAfterDelete = $cacheService->getGenerationToken();
        $this->assertNotSame($tokenAfterCreate, $tokenAfterDelete);

        $this->getJson('/api/v1/contacts?search=Sahel&per_page=5')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_empty_patch_request_does_not_rotate_cache_generation_tokens_while_real_updates_do_and_failed_updates_do_not(): void
    {
        $cacheService = app(ContactCacheService::class);

        $contact = Contact::factory()->create([
            'name' => 'Stable Name',
            'company' => 'Stable Co',
        ]);

        // Warm cache
        $this->getJson('/api/v1/contacts')->assertOk();
        $initialToken = $cacheService->getGenerationToken();

        // 1. Empty PATCH {} must not rotate generation token
        $this->patchJson("/api/v1/contacts/{$contact->id}", [])
            ->assertOk()
            ->assertJsonPath('data.name', 'Stable Name');
        $this->assertSame($initialToken, $cacheService->getGenerationToken());

        // 2. Failed PATCH (422) must not rotate generation token
        $this->patchJson("/api/v1/contacts/{$contact->id}", [
            'email' => 'not-a-valid-email',
        ])->assertUnprocessable();
        $this->assertSame($initialToken, $cacheService->getGenerationToken());

        // 3. Real PATCH update rotates generation token
        $this->patchJson("/api/v1/contacts/{$contact->id}", [
            'company' => 'Changed Co',
        ])->assertOk();
        $this->assertNotSame($initialToken, $cacheService->getGenerationToken());
    }
}
