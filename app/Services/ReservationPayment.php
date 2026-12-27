<?php

namespace App\Services;

use App\Models\Reservation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Stripe\PaymentIntent;

class ReservationPayment
{
    /**
     * Mark a reservation as paid from a Stripe payment.
     *
     * Called by both the browser redirect and the webhook, possibly at the same
     * time: the row lock and the unique invoice keep the result identical.
     */
    public function confirm(Reservation $reservation, PaymentIntent $intent): bool
    {
        return DB::transaction(function () use ($reservation, $intent): bool {
            $reservation = Reservation::lockForUpdate()->findOrFail($reservation->id);

            if (! $this->matches($reservation, $intent)) {
                Log::warning('Stripe payment does not match the reservation.', [
                    'reservation_id' => $reservation->id,
                    'payment_intent_id' => $intent->id,
                    'intent_status' => $intent->status,
                ]);

                return false;
            }

            if ($reservation->status === 'PAID') {
                return true;
            }

            if ($reservation->status !== 'PENDING') {
                Log::error('Payment received for a cancelled reservation: refund needed.', [
                    'reservation_id' => $reservation->id,
                    'payment_intent_id' => $intent->id,
                ]);

                return false;
            }

            $reservation->update(['status' => 'PAID', 'paid_at' => now()]);

            $reservation->invoice()->firstOrCreate([], [
                'user_id' => $reservation->user_id,
                'amount' => $reservation->total_price,
            ]);

            $reservation->user->activityLogs()->create([
                'action' => "Paiement confirmé pour la réservation #{$reservation->id}",
            ]);

            return true;
        });
    }

    private function matches(Reservation $reservation, PaymentIntent $intent): bool
    {
        return $intent->status === PaymentIntent::STATUS_SUCCEEDED
            && $intent->id === $reservation->stripe_payment_intent_id
            && (int) $intent->amount_received === $reservation->amountInCents()
            && $intent->currency === StripeGateway::CURRENCY;
    }
}
