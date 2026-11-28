<?php

namespace Database\Seeders;

use App\Models\Contact;
use App\Models\Invoice;
use Illuminate\Database\Seeder;

class InvoiceSeeder extends Seeder
{
    /**
     * Seed sample invoices linked to seeded contacts across draft, sent, and paid statuses.
     */
    public function run(): void
    {
        $invoices = [
            [
                'contact_email' => 'amina.mensah@koforiduatrading.example.test',
                'description' => 'Q4 Warehouse Inventory & Barcode System Setup',
                'amount' => '1850.00',
                'due_date' => '2026-12-10',
                'status' => Invoice::STATUS_PAID,
            ],
            [
                'contact_email' => 'c.okafor@lagosfreight.example.test',
                'description' => 'Monthly Fleet Tracking Portal Subscription & Maintenance',
                'amount' => '2400.50',
                'due_date' => '2026-12-18',
                'status' => Invoice::STATUS_SENT,
            ],
            [
                'contact_email' => 'f.diallo@sahelsolar.example.test',
                'description' => 'Field Technician Invoicing Workflow Consultation',
                'amount' => '975.00',
                'due_date' => '2026-12-05',
                'status' => Invoice::STATUS_PAID,
            ],
            [
                'contact_email' => 'k.boateng@accradigital.example.test',
                'description' => 'E-Commerce Checkout & Receipt Template Integration',
                'amount' => '1325.75',
                'due_date' => '2026-12-22',
                'status' => Invoice::STATUS_DRAFT,
            ],
            [
                'contact_email' => 'amina.mensah@koforiduatrading.example.test',
                'description' => 'Annual Staff Training & Technical Support Retainer',
                'amount' => '650.00',
                'due_date' => '2026-12-28',
                'status' => Invoice::STATUS_SENT,
            ],
        ];

        foreach ($invoices as $item) {
            $contact = Contact::query()->where('email', $item['contact_email'])->first();

            if (! $contact) {
                continue;
            }

            Invoice::query()->updateOrCreate(
                [
                    'contact_id' => $contact->id,
                    'description' => $item['description'],
                ],
                [
                    'amount' => $item['amount'],
                    'due_date' => $item['due_date'],
                    'status' => $item['status'],
                ]
            );
        }
    }
}
