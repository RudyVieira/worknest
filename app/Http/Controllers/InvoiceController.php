<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Services\InvoicePdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class InvoiceController extends Controller
{
    /**
     * Download an invoice or a credit note.
     */
    public function pdf(Request $request, Invoice $invoice, InvoicePdf $pdf): Response
    {
        abort_unless(
            $invoice->user_id === $request->user()->id || $request->user()->can('view', $invoice),
            403,
            'Non autorisé',
        );

        return response($pdf->render($invoice), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$invoice->number}.pdf\"",
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
