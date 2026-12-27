<?php

namespace App\Services;

use App\Models\Reservation;
use App\Models\Space;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Stripe\Exception\ApiErrorException;
use Stripe\PaymentIntent;

class ReservationPayment
{
    public function __construct(
        private readonly SpaceAvailability $availability,
        private readonly ReservationRefund $refund,
    ) {}

    /**
     * Mark a reservation as paid from a Stripe payment.
     *
     * Called by both the browser redirect and the webhook, possibly at the same
     * time: the row lock and the unique invoice keep the result identical.
     *
     * @throws ApiErrorException when a payment that came too late cannot be refunded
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

            // Paid too late: accepted only if nobody has taken the places since
            if ($reservation->isExpired() && ! $this->stillFits($reservation)) {
                $reservation->update(['status' => 'CANCELLED', 'cancelled_at' => now()]);
            }

            if ($reservation->status !== 'PENDING') {
                // Never confirmed (paid_at is empty): this payment buys nothing, so give it back.
                // Otherwise it is a repeated notification of a payment already handled.
                if ($reservation->paid_at === null && $reservation->refund_status === null) {
                    $this->refund->refund($reservation);
                }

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

    private function stillFits(Reservation $reservation): bool
    {
        // Same lock as a new booking, so that both cannot take the last places
        $space = Space::lockForUpdate()->findOrFail($reservation->space_id);

        return $reservation->number_of_people <= $this->availability->remainingCapacity(
            $space,
            $reservation->start_datetime,
            $reservation->end_datetime,
        );
    }

    private function matches(Reservation $reservation, PaymentIntent $intent): bool
    {
        return $intent->status === PaymentIntent::STATUS_SUCCEEDED
            && $intent->id === $reservation->stripe_payment_intent_id
            && (int) $intent->amount_received === $reservation->amountInCents()
            && $intent->currency === StripeGateway::CURRENCY;
    }
}
