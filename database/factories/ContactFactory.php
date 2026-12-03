<?php

namespace Database\Factories;

use App\Models\Client;
use App\Models\Contact;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Contact>
 */
class ContactFactory extends Factory
{
    protected $model = Contact::class;

    public function definition(): array
    {
        return [
            'client_id' => Client::factory(),
            'name' => fake()->name(),
            'job_title' => fake()->randomElement(['Manager', 'Accountant', 'IT', null]),
            'is_primary' => false,
            'is_billing' => false,
            'is_technical' => false,
            'is_decision_maker' => false,
            'phone' => '213'.fake()->unique()->numerify('5########'),
            'phone_is_whatsapp' => true,
            'email' => fake()->unique()->safeEmail(),
            'preferred_language' => null,
            'notes' => null,
            'left_on' => null,
        ];
    }
}
