<?php

namespace Database\Factories;

use App\Models\Reservation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Invoice>
 */
class InvoiceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'reservation_id' => Reservation::factory(),
            'amount' => fake()->randomFloat(2, 10, 500),
            'number' => fake()->unique()->numerify('F-2026-9#####'),
            'vat_rate' => 20,
            'details' => [
                'seller' => ['name' => 'WorkNest'],
                'customer' => ['name' => fake()->name(), 'email' => fake()->safeEmail()],
                'space' => 'WorkNest Turbigo',
                'starts_at' => '2026-03-03 10:00:00',
                'ends_at' => '2026-03-03 12:00:00',
                'people' => 2,
                'paid_at' => '2026-03-02 10:00:00',
            ],
        ];
    }
}
