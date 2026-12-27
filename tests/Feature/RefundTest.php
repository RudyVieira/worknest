<?php

namespace Tests\Feature;

use App\Filament\Widgets\StatsOverview;
use App\Models\Reservation;
use App\Services\InvoiceIssuer;
use App\Services\StripeGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Mockery\MockInterface;
use Stripe\Exception\ApiConnectionException;
use Stripe\PaymentIntent;
use Stripe\Refund;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\Concerns\SendsStripeWebhooks;
use Tests\TestCase;

class RefundTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase, SendsStripeWebhooks;

    private Reservation $reservation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-03-02 10:00:00');
        $this->configureStripe();

        $this->reservation = Reservation::factory()->paid()->create([
            'start_datetime' => '2026-03-03 10:00:00',
            'total_price' => 80,
            'stripe_payment_intent_id' => 'pi_1',
        ]);
        $this->actingAs($this->reservation->user);
    }

    public function test_cancelling_24_hours_before_refunds_the_whole_price(): void
    {
        $this->fakeRefund();
        app(InvoiceIssuer::class)->invoice($this->reservation);

        $this->get("/reservations/{$this->reservation->id}")->assertSee('Annulation gratuite')->assertSee('intégralement remboursée');
        $this->cancel()->assertSessionHas('success');

        $this->reservation->refresh();
        $this->assertSame('CANCELLED', $this->reservation->status);
        $this->assertSame('re_1', $this->reservation->stripe_refund_id);
        $this->assertSame('80.00', $this->reservation->refunded_amount);
        $this->assertNotNull($this->reservation->cancelled_at);
        $this->assertSame('-80.00', $this->reservation->creditNote->amount);
        $this->get("/reservations/{$this->reservation->id}")->assertSee('Remboursée');

        $this->cancel()->assertSessionHas('error'); // the mock accepts a single refund
    }

    public function test_cancelling_later_is_possible_without_a_refund(): void
    {
        $this->mock(StripeGateway::class)->shouldNotReceive('refund');
        $this->travel(1)->minutes();

        $this->get("/reservations/{$this->reservation->id}")->assertSee('ne sera pas remboursée');
        $this->cancel()->assertSessionHas('success');

        $this->reservation->refresh();
        $this->assertSame('CANCELLED', $this->reservation->status);
        $this->assertNull($this->reservation->refund_status);

        // Stripe repeating the notification of the original payment must not trigger a refund
        $this->sendWebhook('payment_intent.succeeded', $this->intent())->assertOk();
        $this->assertNull($this->reservation->refresh()->refund_status);
    }

    public function test_the_reservation_is_kept_when_the_refund_cannot_be_made(): void
    {
        $this->partialMock(StripeGateway::class, fn (MockInterface $mock) => $mock
            ->expects('refund')->andThrow(new ApiConnectionException('Network error')));
        $this->cancel()->assertSessionHas('error');
        $this->assertSame('PAID', $this->reservation->refresh()->status);

        $this->reservation->update(['stripe_payment_intent_id' => null]);
        $this->cancel()->assertSessionHas('error');
        $this->assertSame('PAID', $this->reservation->refresh()->status);
    }

    public function test_stripe_can_report_a_failed_refund_later(): void
    {
        $this->fakeRefund(Refund::STATUS_PENDING);
        $this->cancel()->assertSessionHas('success');
        $this->get("/reservations/{$this->reservation->id}")->assertSee('Remboursement en cours');

        $this->sendWebhook('refund.updated', $this->refund('re_other', Refund::STATUS_FAILED))->assertOk();
        $this->assertSame('pending', $this->reservation->refresh()->refund_status);

        $this->sendWebhook('refund.failed', $this->refund('re_1', Refund::STATUS_FAILED))->assertOk();
        $this->sendWebhook('refund.updated', $this->refund('re_1', Refund::STATUS_PENDING))->assertOk();

        $this->reservation->refresh();
        $this->assertSame('failed', $this->reservation->refund_status);
        $this->assertSame('0.00', $this->reservation->refunded_amount);
        $this->get("/reservations/{$this->reservation->id}")->assertSee('Remboursement échoué');
    }

    public function test_a_payment_received_after_the_cancellation_is_refunded_once(): void
    {
        $this->fakeRefund();
        $this->reservation->update(['status' => 'CANCELLED', 'paid_at' => null]);

        $this->sendWebhook('payment_intent.succeeded', $this->intent())->assertOk();
        $this->sendWebhook('payment_intent.succeeded', $this->intent())->assertOk();

        $this->assertSame('succeeded', $this->reservation->refresh()->refund_status);
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_a_payment_that_comes_too_late_is_refunded_and_explained(): void
    {
        $this->reservation->update(['status' => 'PENDING', 'paid_at' => null, 'expires_at' => now()]);
        Reservation::factory()->paid()->create([
            'space_id' => $this->reservation->space_id,
            'start_datetime' => $this->reservation->start_datetime,
            'number_of_people' => $this->reservation->space->capacity,
        ]);
        $this->fakeRefund()->allows('retrieveIntent')->andReturn(PaymentIntent::constructFrom($this->intent()));

        $this->get("/payment/{$this->reservation->id}/success")
            ->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'intégralement remboursé'));

        $this->assertSame('CANCELLED', $this->reservation->refresh()->status);
        $this->assertSame('succeeded', $this->reservation->refund_status);
    }

    public function test_revenue_excludes_refunds_but_not_late_cancellations(): void
    {
        $this->reservation->update(['status' => 'CANCELLED', 'refunded_amount' => 80]);
        Reservation::factory()->paid()->create(['total_price' => 50, 'space_id' => $this->reservation->space_id])
            ->update(['status' => 'CANCELLED']);
        Reservation::factory()->pending()->create(['total_price' => 999, 'space_id' => $this->reservation->space_id]);

        $this->actingAs($this->userWithRole('admin'));
        Livewire::test(StatsOverview::class)->assertSee('50,00 €');
    }

    private function cancel(): TestResponse
    {
        return $this->post("/reservations/{$this->reservation->id}/cancel");
    }

    private function fakeRefund(string $status = Refund::STATUS_SUCCEEDED): MockInterface
    {
        return $this->partialMock(StripeGateway::class, fn (MockInterface $mock) => $mock
            ->expects('refund')->once()->andReturn(Refund::constructFrom($this->refund('re_1', $status))));
    }

    private function refund(string $id, string $status): array
    {
        return ['id' => $id, 'object' => 'refund', 'status' => $status, 'payment_intent' => 'pi_1'];
    }

    private function intent(): array
    {
        return ['id' => 'pi_1', 'object' => 'payment_intent', 'status' => 'succeeded', 'amount_received' => 8000, 'currency' => 'eur'];
    }
}
