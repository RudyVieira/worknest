<?php

namespace App\Services;

use App\Models\Invoice;
use Dompdf\Dompdf;
use Illuminate\Support\Facades\File;

class InvoicePdf
{
    public function render(Invoice $invoice): string
    {
        File::ensureDirectoryExists($cache = storage_path('framework/cache/dompdf'));

        // Remote files and PHP in templates are disabled by default in Dompdf
        $pdf = new Dompdf([
            'defaultFont' => 'DejaVu Sans', // the built-in PDF fonts lack many accented letters
            'fontCache' => $cache,
            'tempDir' => $cache,
            'chroot' => $cache,
            'isFontSubsettingEnabled' => true,
        ]);
        $pdf->setPaper('A4');
        $pdf->loadHtml(view('invoices.pdf', ['invoice' => $invoice])->render(), 'UTF-8');
        $pdf->render();
        $pdf->addInfo('Title', "{$invoice->label()} {$invoice->number}");

        return $pdf->output();
    }
}
