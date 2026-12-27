<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Reservation;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Creates invoices and credit notes, numbered without gaps for each year.
 *
 * Everything printed on the PDF is copied into the invoice: renaming a space or
 * closing an account must not change a document that was already issued.
 */
class InvoiceIssuer
{
    public function invoice(Reservation $reservation, ?CarbonInterface $date = null): Invoice
    {
        return $this->issue($reservation, Invoice::INVOICE, $reservation->total_price, [
            'seller' => array_filter(config('invoicing.seller')),
            'customer' => ['name' => $reservation->user->name, 'email' => $reservation->user->email],
            'space' => $reservation->space->name,
            'starts_at' => $reservation->start_datetime->toDateTimeString(),
            'ends_at' => $reservation->end_datetime->toDateTimeString(),
            'people' => $reservation->number_of_people,
            'paid_at' => $reservation->paid_at?->toDateTimeString(),
        ], config('invoicing.vat_rate'), $date);
    }

    /**
     * Cancel the invoice of a refunded reservation, if it has one.
     */
    public function creditNote(Reservation $reservation): ?Invoice
    {
        $invoice = $reservation->invoice()->first();

        return $invoice ? $this->issue($reservation, Invoice::CREDIT_NOTE, -$invoice->amount, [
            ...$invoice->details,
            'invoice_number' => $invoice->number,
            'invoice_date' => $invoice->created_at->toDateString(),
        ], $invoice->vat_rate) : null;
    }

    private function issue(Reservation $reservation, string $type, float $amount, array $details, float $vatRate, ?CarbonInterface $date = null): Invoice
    {
        return DB::transaction(function () use ($reservation, $type, $amount, $details, $vatRate, $date): Invoice {
            $existing = Invoice::where('reservation_id', $reservation->id)->firstWhere('type', $type);

            if ($existing) {
                return $existing;
            }

            $invoice = new Invoice([
                'type' => $type,
                'number' => $this->nextNumber($type, $date ?? now()),
                'user_id' => $reservation->user_id,
                'reservation_id' => $reservation->id,
                'amount' => $amount,
                'vat_rate' => $vatRate,
                'details' => $details,
            ]);
            $invoice->created_at = $date ?? now();
            $invoice->save();

            return $invoice;
        });
    }

    /**
     * The updated row stays locked until the invoice is saved. If saving fails,
     * the number is given back.
     */
    private function nextNumber(string $type, CarbonInterface $date): string
    {
        $prefix = ($type === Invoice::CREDIT_NOTE ? 'A' : 'F').'-'.$date->year;
        $sequence = DB::table('invoice_sequences')->where('prefix', $prefix);

        if (! $sequence->clone()->increment('last_number')) {
            DB::table('invoice_sequences')->insertOrIgnore(['prefix' => $prefix, 'last_number' => 0]);
            $sequence->clone()->increment('last_number');
        }

        return sprintf('%s-%06d', $prefix, $sequence->value('last_number'));
    }
}
