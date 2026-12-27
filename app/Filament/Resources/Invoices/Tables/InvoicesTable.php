<?php

namespace App\Filament\Resources\Invoices\Tables;

use App\Filament\Resources\Invoices\Actions\DownloadInvoiceAction;
use App\Models\Invoice;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class InvoicesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('number')
                    ->label('N°')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('type')
                    ->label('Type')
                    ->badge()
                    ->formatStateUsing(fn (Invoice $record): string => $record->label())
                    ->color(fn (string $state): string => $state === Invoice::CREDIT_NOTE ? 'warning' : 'gray'),
                TextColumn::make('user.name')
                    ->label('Client')
                    ->searchable(['firstname', 'lastname']),
                TextColumn::make('reservation.space.name')
                    ->label('Espace')
                    ->description(fn (Invoice $record): string => "Réservation n° {$record->reservation_id}")
                    ->searchable(),
                TextColumn::make('amount')
                    ->label('Montant')
                    ->money('EUR')
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Créé le')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label('Type')
                    ->options([Invoice::INVOICE => 'Facture', Invoice::CREDIT_NOTE => 'Avoir']),
            ])
            ->recordActions([
                ViewAction::make(),
                DownloadInvoiceAction::make(),
            ])
            ->defaultSort('id', 'desc');
    }
}
