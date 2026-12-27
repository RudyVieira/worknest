<?php

namespace App\Filament\Resources\Invoices\Schemas;

use App\Models\Invoice;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class InvoiceInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('number')
                    ->label(fn (Invoice $record): string => $record->label().' n°'),
                TextEntry::make('details.customer.name')
                    ->label('Client'),
                TextEntry::make('reservation_id')
                    ->label('Réservation n°')
                    ->placeholder('-'),
                TextEntry::make('amount')
                    ->label('Montant TTC')
                    ->money('EUR'),
                TextEntry::make('vat')
                    ->label('Dont TVA')
                    ->state(fn (Invoice $record): float => $record->vatAmount())
                    ->money('EUR'),
                TextEntry::make('created_at')
                    ->label('Créé le')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('-'),
            ]);
    }
}
