<?php

namespace Database\Seeders;

use App\Models\Contact;
use Illuminate\Database\Seeder;

class ContactSeeder extends Seeder
{
    /**
     * Seed realistic sample contacts without creating duplicates on repeated runs.
     */
    public function run(): void
    {
        $contacts = [
            [
                'name' => 'Amina Mensah',
                'email' => 'amina.mensah@koforiduatrading.example.test',
                'phone' => '+233 24 555 0142',
                'company' => 'Koforidua Agro Trading Ltd',
                'profile_image_path' => null,
            ],
            [
                'name' => 'Chinedu Okafor',
                'email' => 'c.okafor@lagosfreight.example.test',
                'phone' => '+234 803 555 0198',
                'company' => 'Lagos Coastal Freight & Logistics',
                'profile_image_path' => null,
            ],
            [
                'name' => 'Fatoumata Diallo',
                'email' => 'f.diallo@sahelsolar.example.test',
                'phone' => '+221 77 555 0164',
                'company' => 'Sahel Solar Energy Systems',
                'profile_image_path' => null,
            ],
            [
                'name' => 'Kwame Boateng',
                'email' => 'k.boateng@accradigital.example.test',
                'phone' => '+233 20 555 0175',
                'company' => 'Accra Digital Retail Studio',
                'profile_image_path' => null,
            ],
        ];

        foreach ($contacts as $contact) {
            Contact::query()->updateOrCreate(
                ['email' => $contact['email']],
                $contact
            );
        }
    }
}
