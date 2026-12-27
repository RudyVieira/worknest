<?php

namespace App\Services;

use App\Demo\DemoSandbox;
use App\Models\Reservation;
use Stripe\PaymentIntent;
use Stripe\Refund;
use Stripe\StripeClient;

/**
 * The only place that talks to Stripe.
 */
class StripeGateway
{
    public const string CURRENCY = 'eur';

    public function isConfigured(): bool
    {
        return filled(config('services.stripe.key')) && filled(config('services.stripe.secret'));
    }

    public function createIntent(Reservation $reservation): PaymentIntent
    {
        return $this->client()->paymentIntents->create([
            'amount' => $reservation->amountInCents(),
            'currency' => self::CURRENCY,
            'metadata' => array_filter([
                'reservation_id' => $reservation->id,
                'user_id' => $reservation->user_id,
                'space_id' => $reservation->space_id,
                'number_of_people' => $reservation->number_of_people,
                // Lets the webhook find the visitor's database in demo mode
                'demo_sandbox' => app(DemoSandbox::class)->current(),
            ]),
            'description' => "Réservation de {$reservation->space->name} pour le {$reservation->start_datetime->format('d/m/Y')} - {$reservation->number_of_people} personne(s)",
            'automatic_payment_methods' => ['enabled' => true, 'allow_redirects' => 'never'],
        ]);
    }

    public function retrieveIntent(string $id): PaymentIntent
    {
        return $this->client()->paymentIntents->retrieve($id);
    }

    public function cancelIntent(string $id): PaymentIntent
    {
        return $this->client()->paymentIntents->cancel($id);
    }

    public function refund(Reservation $reservation): Refund
    {
        return $this->client()->refunds->create([
            'payment_intent' => $reservation->stripe_payment_intent_id,
            'metadata' => array_filter([
                'reservation_id' => $reservation->id,
                'demo_sandbox' => app(DemoSandbox::class)->current(),
            ]),
        ], [
            // Repeating the request (double click, network failure) returns the same refund
            'idempotency_key' => "refund-{$reservation->stripe_payment_intent_id}",
        ]);
    }

    private function client(): StripeClient
    {
        return app(StripeClient::class);
    }
}
