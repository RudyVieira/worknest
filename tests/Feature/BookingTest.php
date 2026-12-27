<?php

namespace Tests\Feature;

use App\Models\Reservation;
use App\Models\Space;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use Zap\Enums\ScheduleTypes;

class BookingTest extends TestCase
{
    use RefreshDatabase;

    private Space $space;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-03-02 09:30:00');

        $this->space = Space::factory()->available()->create(['capacity' => 5, 'price_per_hour' => 10]);
        $schedule = $this->space->schedules()->create([
            'name' => 'Horaires',
            'schedule_type' => ScheduleTypes::AVAILABILITY,
            'start_date' => '2026-03-02',
            'end_date' => '2026-04-02',
            'is_active' => true,
        ]);

        foreach (['2026-03-02', '2026-03-03'] as $date) {
            foreach ([['08:00', '10:00'], ['10:00', '12:00']] as [$start, $end]) {
                $schedule->periods()->create(['date' => $date, 'start_time' => $start, 'end_time' => $end, 'is_available' => true]);
            }
        }

        $this->actingAs(User::factory()->create());
    }

    public function test_a_slot_can_be_booked(): void
    {
        $this->book()->assertRedirect()->assertSessionHas('success');

        $reservation = Reservation::sole();
        $this->assertSame('PENDING', $reservation->status);
        $this->assertSame('40.00', $reservation->total_price); // 10 € × 2 h × 2 people
    }

    public function test_capacity_cannot_be_exceeded(): void
    {
        $this->book(['number_of_people' => 4])->assertSessionHas('success');
        $this->book(['number_of_people' => 2])->assertSessionHas('error');
        $this->book(['number_of_people' => 1])->assertSessionHas('success');

        $this->assertSame(5, (int) Reservation::sum('number_of_people'));
    }

    public function test_cancelling_frees_the_slot(): void
    {
        $this->book(['number_of_people' => 5]);
        $this->post('/reservations/'.Reservation::sole()->id.'/cancel')->assertSessionHas('success');

        $this->book(['number_of_people' => 5])->assertSessionHas('success');
    }

    public function test_unpaid_places_are_released_after_the_payment_delay(): void
    {
        $this->book(['number_of_people' => 5]);
        $reservation = Reservation::sole();
        $this->assertTrue($reservation->expires_at->equalTo(now()->addMinutes(30)));

        $this->travel(29)->minutes();
        $this->book(['number_of_people' => 1])->assertSessionHas('error');

        $this->travel(1)->minutes();
        $this->get("/reservations/{$reservation->id}")->assertOk()->assertSee('Expirée')->assertDontSee('Procéder au paiement');
        $this->get('/my-reservations')->assertOk()->assertSee('Expirée');
        $this->get("/payment/{$reservation->id}")->assertSessionHas('error');
        $this->book(['number_of_people' => 5])->assertSessionHas('success');
    }

    public function test_a_reservation_cannot_be_paid_once_it_starts(): void
    {
        $this->travelTo('2026-03-02 09:50:00');
        $this->book(['date' => '2026-03-02', 'start_time' => '10:00', 'end_time' => '12:00']);

        $this->assertSame('10:00', Reservation::sole()->expires_at->format('H:i'));
    }

    public function test_past_reservations_can_no_longer_be_cancelled_or_paid(): void
    {
        $this->book();
        $reservation = Reservation::sole();
        $this->travelTo('2026-03-03 09:00');

        $this->post("/reservations/{$reservation->id}/cancel")->assertSessionHas('error');
        $this->get("/payment/{$reservation->id}")->assertSessionHas('error');
        $this->get('/my-reservations')->assertOk()->assertDontSee("/reservations/{$reservation->id}/cancel");

        $this->assertSame('PENDING', $reservation->fresh()->status);
    }

    public function test_only_real_and_future_slots_can_be_booked(): void
    {
        $this->book(['start_time' => '08:00', 'end_time' => '08:01'])->assertSessionHas('error');
        $this->book(['start_time' => '08:00', 'end_time' => '12:00'])->assertSessionHas('error');
        $this->book(['date' => '2026-03-02'])->assertSessionHas('error'); // started at 08:00, it is 09:30
        $this->book(['date' => '2026-03-01'])->assertSessionHasErrors('date');
        $this->book(['number_of_people' => 6])->assertSessionHasErrors('number_of_people');

        $this->assertDatabaseCount('reservations', 0);
    }

    public function test_the_calendar_only_shows_upcoming_slots(): void
    {
        $this->get("/spaces/{$this->space->id}?date=2026-03-02")
            ->assertOk()
            ->assertDontSee('08:00 - 10:00')
            ->assertSee('10:00 - 12:00');
    }

    public function test_unavailable_spaces_cannot_be_booked(): void
    {
        $this->space->update(['status' => 'MAINTENANCE']);

        $this->book()->assertSessionHas('error');
    }

    private function book(array $overrides = []): TestResponse
    {
        return $this->post("/spaces/{$this->space->id}/book", [
            'date' => '2026-03-03',
            'start_time' => '08:00',
            'end_time' => '10:00',
            'number_of_people' => 2,
            ...$overrides,
        ]);
    }
}
