<?php

namespace Database\Factories;

use App\Models\Contact;
use App\Models\Invoice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Invoice>
 */
class InvoiceFactory extends Factory
{
    protected $model = Invoice::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'contact_id' => Contact::factory(),
            'amount' => fake()->randomFloat(2, 50, 5000),
            'due_date' => fake()->dateTimeBetween('+1 day', '+60 days')->format('Y-m-d'),
            'description' => fake()->sentence(6),
            'status' => fake()->randomElement(Invoice::STATUSES),
        ];
    }
}
