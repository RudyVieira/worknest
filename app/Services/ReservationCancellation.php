<?php

namespace App\Services;

use App\Exceptions\RefundUnavailable;
use App\Models\Reservation;
use Illuminate\Support\Facades\DB;
use Stripe\Exception\ApiErrorException;
use Stripe\PaymentIntent;

class ReservationCancellation
{
    public function __construct(
        private readonly StripeGateway $stripe,
        private readonly ReservationPayment $payment,
        private readonly ReservationRefund $refund,
    ) {}

    /**
     * Cancel a reservation: close its payment if it is waiting, refund it if it is
     * paid and cancelled early enough.
     *
     * Returns false when the reservation is still valid, because its payment has
     * just succeeded or is being processed.
     *
     * @throws ApiErrorException
     * @throws RefundUnavailable
     */
    public function cancel(Reservation $reservation): bool
    {
        if ($reservation->status === 'PENDING' && ! $this->closePayment($reservation)) {
            return false;
        }

        return DB::transaction(function () use ($reservation): bool {
            $locked = Reservation::lockForUpdate()->findOrFail($reservation->id);

            // The webhook may have confirmed the payment in the meantime
            if ($locked->status !== $reservation->status) {
                return false;
            }

            if ($locked->isRefundable()) {
                $this->refund->refund($locked);
            }

            $locked->update(['status' => 'CANCELLED', 'cancelled_at' => now()]);
            $locked->zapAppointment?->update(['is_available' => true]);

            return true;
        });
    }

    /**
     * @throws ApiErrorException
     */
    private function closePayment(Reservation $reservation): bool
    {
        if (! $reservation->stripe_payment_intent_id || ! $this->stripe->isConfigured()) {
            return true;
        }

        $intent = $this->stripe->retrieveIntent($reservation->stripe_payment_intent_id);

        switch ($intent->status) {
            case PaymentIntent::STATUS_SUCCEEDED:
                // False when the places were taken by someone else: it is then already cancelled
                $this->payment->confirm($reservation, $intent);

                return false;
            case PaymentIntent::STATUS_PROCESSING:
                return false;
            case PaymentIntent::STATUS_CANCELED:
                return true;
            default:
                $this->stripe->cancelIntent($intent->id);

                return true;
        }
    }
}
