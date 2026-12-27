@php
    $seller = $invoice->details['seller'];
    $customer = $invoice->details['customer'];
    $money = fn (float $amount): string => number_format($amount, 2, ',', ' ').' €';
    $starts = $invoice->details['starts_at'] ? Illuminate\Support\Carbon::parse($invoice->details['starts_at']) : null;
    $ends = $invoice->details['ends_at'] ? Illuminate\Support\Carbon::parse($invoice->details['ends_at']) : null;
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>{{ $invoice->label() }} {{ $invoice->number }}</title>
    <style>
        @page { margin: 18mm 16mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 9.5pt; line-height: 1.45; color: #1f2937; }
        h1 { margin: 0 0 2mm; font-size: 18pt; line-height: 1; color: #4338ca; }
        h2 { margin: 0 0 1mm; font-size: 8.5pt; color: #6b7280; font-weight: normal; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; text-align: left; padding: 0; }
        .half { width: 50%; }
        .right { text-align: right; white-space: nowrap; }
        .lines { margin-top: 12mm; }
        .lines th { padding: 2.5mm; background: #eef2ff; font-size: 8.5pt; }
        .lines td { padding: 3.5mm 2.5mm; border-bottom: 1px solid #e5e7eb; }
        .totals { width: 45%; margin: 6mm 0 0 55%; }
        .totals td { padding: 1.2mm 2.5mm; }
        .totals .due td { padding-top: 2.5mm; border-top: 1.5px solid #4338ca; font-size: 11pt; font-weight: bold; }
        .notes { margin-top: 14mm; font-size: 8.5pt; color: #4b5563; }
        .demo { margin-bottom: 8mm; padding: 2.5mm; border: 1px solid #f59e0b; color: #92400e; text-align: center; }
    </style>
</head>
<body>
    @if (config('demo.enabled'))
        <div class="demo">Document de démonstration, sans valeur : la société, le client et le paiement sont fictifs.</div>
    @endif

    <table>
        <tr>
            <td class="half">
                <strong>{{ $seller['name'] ?? config('app.name') }}</strong><br>
                @isset($seller['legal']){{ $seller['legal'] }}<br>@endisset
                @isset($seller['address']){{ $seller['address'] }}<br>@endisset
                @isset($seller['siret'])SIRET : {{ $seller['siret'] }}<br>@endisset
                @isset($seller['vat_number'])N° TVA : {{ $seller['vat_number'] }}<br>@endisset
                @isset($seller['email']){{ $seller['email'] }}@endisset
            </td>
            <td class="half">
                <h1>{{ $invoice->label() }}</h1>
                N° {{ $invoice->number }}<br>
                Date d'émission : {{ $invoice->created_at->format('d/m/Y') }}
                @isset($invoice->details['invoice_number'])
                    <br>Annule la facture n° {{ $invoice->details['invoice_number'] }}
                    du {{ Illuminate\Support\Carbon::parse($invoice->details['invoice_date'])->format('d/m/Y') }}
                @endisset
            </td>
        </tr>
        <tr>
            <td></td>
            <td style="padding-top: 10mm">
                <h2>Client</h2>
                <strong>{{ $customer['name'] }}</strong><br>
                {{ $customer['email'] }}
            </td>
        </tr>
    </table>

    <table class="lines">
        <tr>
            <th>Désignation</th>
            <th class="right">Montant HT</th>
            <th class="right">TVA</th>
            <th class="right">Montant TTC</th>
        </tr>
        <tr>
            <td>
                Réservation n° {{ $invoice->reservation_id ?? '-' }}{{ $invoice->details['space'] ? ' : '.$invoice->details['space'] : '' }}
                @if ($starts && $ends)
                    <br>Le {{ $starts->format('d/m/Y') }} de {{ $starts->format('H:i') }} à {{ $ends->format('H:i') }},
                    {{ $invoice->details['people'] }} personne{{ $invoice->details['people'] > 1 ? 's' : '' }}
                @endif
            </td>
            <td class="right">{{ $money($invoice->amountWithoutVat()) }}</td>
            <td class="right">{{ Illuminate\Support\Number::format($invoice->vat_rate, maxPrecision: 2, locale: 'fr') }} %</td>
            <td class="right">{{ $money($invoice->amount) }}</td>
        </tr>
    </table>

    <table class="totals">
        <tr><td>Total HT</td><td class="right">{{ $money($invoice->amountWithoutVat()) }}</td></tr>
        <tr><td>TVA</td><td class="right">{{ $money($invoice->vatAmount()) }}</td></tr>
        <tr class="due"><td>Total TTC</td><td class="right">{{ $money($invoice->amount) }}</td></tr>
    </table>

    <div class="notes">
        @if ($invoice->type === App\Models\Invoice::CREDIT_NOTE)
            Montant remboursé sur la carte bancaire du client.
        @elseif ($invoice->details['paid_at'])
            Facture acquittée par carte bancaire le {{ Illuminate\Support\Carbon::parse($invoice->details['paid_at'])->format('d/m/Y') }}.
        @endif
        @if ((float) $invoice->vat_rate === 0.0)
            <br>TVA non applicable, article 293 B du CGI.
        @endif
    </div>
</body>
</html>
