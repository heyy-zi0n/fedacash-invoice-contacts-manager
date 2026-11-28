<?php

namespace Tests\Feature;

use App\Models\CompanySetting;
use App\Models\Contact;
use App\Models\Invoice;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseSchemaAndSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_contact_and_invoice_relationships_and_foreign_key_restrict(): void
    {
        $contact = Contact::query()->create([
            'name' => 'Ada Example',
            'email' => 'ada@example.test',
            'phone' => '+233 20 000 0000',
            'company' => 'Ada Ventures',
            'profile_image_path' => 'contacts/ada.png',
        ]);

        $invoice = Invoice::query()->create([
            'contact_id' => $contact->id,
            'amount' => '1250.50',
            'due_date' => '2026-12-15',
            'description' => 'Consulting services',
            'status' => Invoice::STATUS_SENT,
        ]);

        $this->assertTrue($contact->invoices->contains($invoice));
        $this->assertTrue($invoice->contact->is($contact));
        $this->assertSame('1250.50', $invoice->amount);
        $this->assertSame('2026-12-15', $invoice->due_date->format('Y-m-d'));

        // Deleting a contact with linked invoices must be restricted at the database level
        $this->expectException(QueryException::class);
        $contact->delete();
    }

    public function test_company_setting_singleton_and_repeatable_database_seeder(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(4, Contact::query()->count());
        $this->assertSame(5, Invoice::query()->count());
        $this->assertSame(1, CompanySetting::query()->count());
        $this->assertSame(CompanySetting::SINGLETON_ID, CompanySetting::singleton()->id);
    }
}
