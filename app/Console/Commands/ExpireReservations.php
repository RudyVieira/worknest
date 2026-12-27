<?php

namespace App\Console\Commands;

use App\Models\Reservation;
use App\Services\ReservationCancellation;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Stripe\Exception\ApiErrorException;

#[Signature('reservations:expire')]
#[Description('Cancel the reservations that were not paid in time')]
class ExpireReservations extends Command
{
    public function handle(ReservationCancellation $cancellation): int
    {
        $cancelled = 0;

        foreach (Reservation::expired()->lazyById(100) as $reservation) {
            try {
                $cancelled += (int) $cancellation->cancel($reservation);
            } catch (ApiErrorException $e) {
                report($e); // the next run will try again
            }
        }

        $this->components->info("Unpaid reservations cancelled: {$cancelled}.");

        return self::SUCCESS;
    }
}
