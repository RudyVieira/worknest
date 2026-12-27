<?php

namespace App\Services;

use App\Demo\DemoSandbox;
use App\Exceptions\RefundUnavailable;
use App\Models\Reservation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Stripe\Exception\ApiErrorException;
use Stripe\Refund;

class ReservationRefund
{
    public function __construct(
        private readonly StripeGateway $stripe,
        private readonly DemoSandbox $demo,
        private readonly InvoiceIssuer $invoices,
    ) {}

    /**
     * Refund the whole payment and cancel its invoice with a credit note. The caller must hold a lock on the reservation.
     *
     * @throws ApiErrorException
     * @throws RefundUnavailable
     */
    public function refund(Reservation $reservation): void
    {
        [$id, $status] = $this->send($reservation);

        $reservation->update([
            'stripe_refund_id' => $id,
            'refund_status' => $status,
            'refunded_amount' => $reservation->total_price,
        ]);

        $this->invoices->creditNote($reservation);
    }

    /**
     * Record what Stripe reports later: a bank can take days to accept or reject a refund.
     */
    public function record(Refund $refund): void
    {
        DB::transaction(function () use ($refund): void {
            // The lock waits for the cancellation, which may still be saving the refund
            $reservation = Reservation::where('stripe_payment_intent_id', $refund->payment_intent)->lockForUpdate()->first();

            // Notifications can arrive out of order: "pending" never replaces a result
            if ($reservation?->stripe_refund_id !== $refund->id || $refund->status === Refund::STATUS_PENDING) {
                return;
            }

            $reservation->update(['refund_status' => $refund->status]);

            if (in_array($refund->status, [Refund::STATUS_FAILED, Refund::STATUS_CANCELED], true)) {
                $reservation->update(['refunded_amount' => 0]);

                Log::error('A Stripe refund failed: the customer must be refunded another way.', [
                    'reservation_id' => $reservation->id,
                    'refund_id' => $refund->id,
                ]);
            }
        });
    }

    /**
     * @return array{?string, string}
     *
     * @throws ApiErrorException
     */
    private function send(Reservation $reservation): array
    {
        if (! $reservation->stripe_payment_intent_id && $this->demo->enabled()) {
            return [null, Refund::STATUS_SUCCEEDED]; // sample reservation: there is no payment to refund
        }

        if (! $reservation->stripe_payment_intent_id || ! $this->stripe->isConfigured()) {
            throw new RefundUnavailable("Reservation {$reservation->id} has no Stripe payment to refund.");
        }

        try {
            $refund = $this->stripe->refund($reservation);
        } catch (ApiErrorException $e) {
            if ($e->getStripeCode() === 'charge_already_refunded') {
                return [null, Refund::STATUS_SUCCEEDED]; // refunded from the Stripe dashboard
            }

            throw $e;
        }

        return [$refund->id, $refund->status];
    }
}
