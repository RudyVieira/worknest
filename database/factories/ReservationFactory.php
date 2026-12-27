<?php

namespace Database\Factories;

use App\Models\Space;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Reservation>
 */
class ReservationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * Values that depend on others are closures: they stay consistent when a
     * test or a seeder only chooses the space, the date or the status.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        // Same two-hour slots as the opening hours of the sample spaces (Monday to Friday, 8h-20h)
        $start = Carbon::today()
            ->addDays(fake()->numberBetween(-60, 30))
            ->nextWeekday()
            ->setTime(fake()->randomElement([8, 10, 12, 14, 16, 18]), 0);

        return [
            'user_id' => User::factory(),
            'space_id' => fn () => Space::inRandomOrder()->value('id') ?? Space::factory(),
            'number_of_people' => fake()->numberBetween(1, 4),
            'zap_appointment_id' => 0,
            'start_datetime' => $start,
            'end_datetime' => fn (array $attributes) => Carbon::parse($attributes['start_datetime'])->addHours(2),
            'status' => fn (array $attributes) => fake()->randomElement(
                Carbon::parse($attributes['start_datetime'])->isPast()
                    ? ['PAID', 'PAID', 'PAID', 'CANCELLED']
                    : ['PAID', 'PAID', 'PENDING', 'CANCELLED']
            ),
            // Sample reservations stay payable until they start
            'expires_at' => fn (array $attributes) => $attributes['status'] === 'PENDING' ? $attributes['start_datetime'] : null,
            'total_price' => fn (array $attributes) => round(
                Space::findOrFail($attributes['space_id'])->price_per_hour
                    * Carbon::parse($attributes['start_datetime'])->diffInHours($attributes['end_datetime'])
                    * $attributes['number_of_people'],
                2,
            ),
            'created_at' => fn (array $attributes) => Carbon::parse($attributes['start_datetime'])
                ->min(now())
                ->subMinutes(fake()->numberBetween(60, 14 * 24 * 60)),
            'paid_at' => fn (array $attributes) => $attributes['status'] === 'PAID'
                ? Carbon::parse($attributes['created_at'])->addMinutes(3)
                : null,
        ];
    }

    /**
     * Indicate that the reservation is waiting for its payment, which must happen before it starts.
     */
    public function pending(): static
    {
        return $this->state([
            'status' => 'PENDING',
            'start_datetime' => Carbon::today()->addDays(fake()->numberBetween(1, 30))->nextWeekday()->setTime(10, 0),
        ]);
    }

    /**
     * Indicate that the reservation is paid.
     */
    public function paid(): static
    {
        return $this->state(['status' => 'PAID']);
    }

    /**
     * Indicate that the reservation is cancelled.
     */
    public function cancelled(): static
    {
        return $this->state(['status' => 'CANCELLED']);
    }
}
