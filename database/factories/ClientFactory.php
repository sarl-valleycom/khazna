<?php

namespace Database\Factories;

use App\Models\Client;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Client>
 */
class ClientFactory extends Factory
{
    protected $model = Client::class;

    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'contact' => fake()->name(),
            'phone' => '0'.fake()->unique()->numerify('5########'),
            'email' => fake()->unique()->companyEmail(),
            'address' => fake()->address(),
            'notes' => null,
            'crm_lead_id' => null,
        ];
    }
}
