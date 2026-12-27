<?php

namespace Tests\Feature;

use App\Models\Reservation;
use App\Services\StripeGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;
use Stripe\PaymentIntent;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    use RefreshDatabase;

    private const string WEBHOOK_SECRET = 'whsec_test';

    private Reservation $reservation;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.stripe.key' => 'pk_test_x',
            'services.stripe.secret' => 'sk_test_x',
            'services.stripe.webhook.secret' => self::WEBHOOK_SECRET,
        ]);

        $this->reservation = Reservation::factory()->pending()->create([
            'total_price' => 19.99,
            'stripe_payment_intent_id' => 'pi_1',
        ]);
        $this->actingAs($this->reservation->user);
    }

    public function test_price_is_converted_to_exact_cents(): void
    {
        $this->assertSame(1999, $this->reservation->amountInCents());
    }

    public function test_successful_payment_confirms_the_reservation_once(): void
    {
        $this->fakeIntent();

        $this->get("/payment/{$this->reservation->id}/success")->assertSessionHas('success');
        $this->get("/payment/{$this->reservation->id}/success")->assertSessionHas('success');
        $this->sendWebhook($this->intent())->assertOk();

        $this->assertSame('PAID', $this->reservation->refresh()->status);
        $this->assertNotNull($this->reservation->paid_at);
        $this->assertDatabaseCount('invoices', 1);
    }

    public function test_unfinished_or_mismatched_payments_are_refused(): void
    {
        foreach ([
            ['status' => 'requires_payment_method'],
            ['amount_received' => 100],
            ['currency' => 'jpy'],
            ['id' => 'pi_from_another_reservation'],
        ] as $overrides) {
            $this->fakeIntent($overrides);
            $this->get("/payment/{$this->reservation->id}/success")->assertSessionHas('error');
        }

        $this->assertSame('PENDING', $this->reservation->refresh()->status);
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_webhook_confirms_the_reservation(): void
    {
        $this->sendWebhook($this->intent())->assertOk();

        $this->assertSame('PAID', $this->reservation->refresh()->status);
    }

    public function test_webhook_rejects_forged_requests(): void
    {
        $this->sendWebhook($this->intent(), 'whsec_wrong')->assertBadRequest();
        $this->postJson('/webhook/stripe', [])->assertBadRequest();

        config(['services.stripe.webhook.secret' => '']);
        $this->sendWebhook($this->intent())->assertServiceUnavailable();

        $this->assertSame('PENDING', $this->reservation->refresh()->status);
    }

    public function test_cancelling_a_reservation_closes_its_payment(): void
    {
        $this->mock(StripeGateway::class, function (MockInterface $mock): void {
            $mock->allows('isConfigured')->andReturnTrue();
            $mock->allows('retrieveIntent')->andReturn($this->intent(['status' => 'requires_payment_method']));
            $mock->expects('cancelIntent')->with('pi_1');
        });

        $this->post("/reservations/{$this->reservation->id}/cancel")->assertSessionHas('success');

        $this->assertSame('CANCELLED', $this->reservation->refresh()->status);
    }

    public function test_unpaid_reservations_are_cancelled_after_the_delay(): void
    {
        $waiting = Reservation::factory()->pending()->create(['expires_at' => now()->addMinute()]);
        $paid = Reservation::factory()->paid()->create();
        $this->reservation->update(['expires_at' => now()]);

        $this->mock(StripeGateway::class, function (MockInterface $mock): void {
            $mock->allows('isConfigured')->andReturnTrue();
            $mock->allows('retrieveIntent')->andReturn($this->intent(['status' => 'requires_payment_method']));
            $mock->expects('cancelIntent')->once()->with('pi_1');
        });

        $this->artisan('reservations:expire')->assertSuccessful();

        $this->assertSame('CANCELLED', $this->reservation->refresh()->status);
        $this->assertSame('PENDING', $waiting->refresh()->status);
        $this->assertSame('PAID', $paid->refresh()->status);
    }

    public function test_a_payment_found_at_the_deadline_is_kept(): void
    {
        $this->reservation->update(['expires_at' => now()]);
        $this->fakeIntent();

        $this->artisan('reservations:expire')->assertSuccessful();

        $this->assertSame('PAID', $this->reservation->refresh()->status);
    }

    public function test_a_late_payment_is_refused_when_the_places_are_taken(): void
    {
        $this->reservation->update(['expires_at' => now()]);
        Reservation::factory()->paid()->create([
            'space_id' => $this->reservation->space_id,
            'start_datetime' => $this->reservation->start_datetime,
            'number_of_people' => $this->reservation->space->capacity,
        ]);

        $this->sendWebhook($this->intent())->assertOk();

        $this->assertSame('CANCELLED', $this->reservation->refresh()->status);
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_payment_page_explains_when_stripe_is_not_configured(): void
    {
        config(['services.stripe.secret' => '']);

        $this->get("/payment/{$this->reservation->id}")
            ->assertRedirect("/reservations/{$this->reservation->id}")
            ->assertSessionHas('error');
    }

    private function intent(array $overrides = []): PaymentIntent
    {
        return PaymentIntent::constructFrom([
            'id' => 'pi_1',
            'object' => 'payment_intent',
            'status' => 'succeeded',
            'amount_received' => 1999,
            'currency' => 'eur',
            ...$overrides,
        ]);
    }

    private function fakeIntent(array $overrides = []): void
    {
        $this->partialMock(StripeGateway::class, fn (MockInterface $mock) => $mock
            ->allows('retrieveIntent')->andReturn($this->intent($overrides)));
    }

    private function sendWebhook(PaymentIntent $intent, string $secret = self::WEBHOOK_SECRET): TestResponse
    {
        $payload = json_encode([
            'id' => 'evt_1',
            'object' => 'event',
            'type' => 'payment_intent.succeeded',
            'data' => ['object' => $intent->toArray()],
        ]);
        $timestamp = time();
        $signature = hash_hmac('sha256', "{$timestamp}.{$payload}", $secret);

        return $this->call('POST', '/webhook/stripe', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        ], content: $payload);
    }
}
