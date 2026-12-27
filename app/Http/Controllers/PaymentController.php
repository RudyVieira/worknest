<?php

namespace App\Http\Controllers;

use App\Demo\DemoSandbox;
use App\Models\Reservation;
use App\Services\ReservationPayment;
use App\Services\ReservationRefund;
use App\Services\StripeGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Stripe\Event;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\SignatureVerificationException;
use Stripe\PaymentIntent;
use Stripe\Refund;
use Stripe\Webhook;
use UnexpectedValueException;

class PaymentController extends Controller
{
    public function __construct(
        private readonly StripeGateway $stripe,
        private readonly ReservationPayment $payment,
        private readonly ReservationRefund $refund,
    ) {}

    /**
     * Show the payment page of a reservation.
     */
    public function show(Reservation $reservation): View|RedirectResponse
    {
        $this->ensureOwnedByCurrentUser($reservation);

        if ($reservation->status !== 'PENDING') {
            return $this->toReservation($reservation, 'error', 'Cette réservation a déjà été traitée.');
        }

        if ($reservation->hasStarted()) {
            return $this->toReservation($reservation, 'error', 'Ce créneau est passé : la réservation ne peut plus être payée.');
        }

        if ($reservation->isExpired()) {
            return $this->toReservation($reservation, 'error', 'Le délai de paiement est dépassé : les places ont été libérées. Vous pouvez faire une nouvelle réservation.');
        }

        if (! $this->stripe->isConfigured()) {
            return $this->toReservation($reservation, 'error', 'Le paiement est momentanément indisponible.');
        }

        try {
            $intent = $this->usableIntent($reservation);
        } catch (ApiErrorException $e) {
            // Stripe's message may contain technical details: log it, do not show it
            report($e);

            return $this->toReservation($reservation, 'error', 'Le paiement est momentanément indisponible. Veuillez réessayer plus tard.');
        }

        if ($intent->status === PaymentIntent::STATUS_SUCCEEDED) {
            return redirect()->route('payment.success', $reservation);
        }

        return view('payment.checkout', [
            'reservation' => $reservation->load('space'),
            'clientSecret' => $intent->client_secret,
            'stripeKey' => config('services.stripe.key'),
        ]);
    }

    /**
     * Check the payment with Stripe once the browser reports a success.
     */
    public function success(Reservation $reservation): RedirectResponse
    {
        $this->ensureOwnedByCurrentUser($reservation);

        if ($reservation->status === 'PAID') {
            return $this->toReservation($reservation, 'success', 'Votre réservation est confirmée.');
        }

        if (! $reservation->stripe_payment_intent_id || ! $this->stripe->isConfigured()) {
            return $this->toReservation($reservation, 'error', 'Aucun paiement n\'a été trouvé pour cette réservation.');
        }

        try {
            $intent = $this->stripe->retrieveIntent($reservation->stripe_payment_intent_id);
            $confirmed = $this->payment->confirm($reservation, $intent);
        } catch (ApiErrorException $e) {
            report($e);

            return $this->toReservation($reservation, 'error', 'Le paiement n\'a pas pu être vérifié. Sa confirmation peut prendre quelques minutes.');
        }

        if ($reservation->refresh()->refund_status) {
            return $this->toReservation($reservation, 'error', 'Votre paiement est arrivé trop tard : les places ne sont plus disponibles. Il vous est intégralement remboursé.');
        }

        return $confirmed
            ? $this->toReservation($reservation, 'success', 'Paiement réussi ! Votre réservation est confirmée.')
            : $this->toReservation($reservation, 'error', 'Le paiement n\'a pas été confirmé. Veuillez réessayer.');
    }

    /**
     * Handle payment cancellation.
     */
    public function cancel(Reservation $reservation): RedirectResponse
    {
        $this->ensureOwnedByCurrentUser($reservation);

        return $this->toReservation($reservation, 'info', 'Paiement annulé. Vous pouvez réessayer quand vous voulez.');
    }

    /**
     * Handle Stripe webhook.
     */
    public function webhook(Request $request, DemoSandbox $demo): JsonResponse
    {
        $secret = config('services.stripe.webhook.secret');

        // Without a secret, anyone could forge a payment confirmation
        abort_if(blank($secret), 503, 'Webhook not configured');

        try {
            $event = Webhook::constructEvent(
                $request->getContent(),
                (string) $request->header('Stripe-Signature'),
                $secret,
                (int) config('services.stripe.webhook.tolerance'),
            );
        } catch (UnexpectedValueException|SignatureVerificationException) {
            return response()->json(['error' => 'Invalid webhook'], 400);
        }

        /** @var PaymentIntent|Refund $object */
        $object = $event->data->object;

        // In demo mode, the reservation is in the visitor's own database (which may have expired)
        if ($demo->enabled() && ! $demo->open($object->metadata['demo_sandbox'] ?? null)) {
            return response()->json(['status' => 'ignored']);
        }

        // An exception answers with an error 500: Stripe sends the event again later
        if ($event->type === Event::PAYMENT_INTENT_SUCCEEDED) {
            $reservation = Reservation::firstWhere('stripe_payment_intent_id', $object->id);

            if ($reservation) {
                $this->payment->confirm($reservation, $object);
            }
        } elseif (in_array($event->type, [Event::REFUND_UPDATED, Event::REFUND_FAILED], true)) {
            $this->refund->record($object);
        }

        return response()->json(['status' => 'success']);
    }

    /**
     * Reuse the current payment intent, or create one if it can no longer be paid.
     *
     * @throws ApiErrorException
     */
    private function usableIntent(Reservation $reservation): PaymentIntent
    {
        if ($reservation->stripe_payment_intent_id) {
            $intent = $this->stripe->retrieveIntent($reservation->stripe_payment_intent_id);

            if ($intent->status !== PaymentIntent::STATUS_CANCELED) {
                return $intent;
            }
        }

        $intent = $this->stripe->createIntent($reservation);
        $reservation->update(['stripe_payment_intent_id' => $intent->id]);

        return $intent;
    }

    private function ensureOwnedByCurrentUser(Reservation $reservation): void
    {
        abort_unless($reservation->user_id === auth()->id(), 403, 'Non autorisé');
    }

    private function toReservation(Reservation $reservation, string $level, string $message): RedirectResponse
    {
        return redirect()->route('reservations.show', $reservation)->with($level, $message);
    }
}
