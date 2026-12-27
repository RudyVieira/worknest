<?php

namespace App\Filament\Resources\Invoices\Actions;

use App\Models\Invoice;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;

class DownloadInvoiceAction
{
    public static function make(): Action
    {
        return Action::make('pdf')
            ->label('PDF')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->url(fn (Invoice $record): string => route('invoices.pdf', $record));
    }
}
