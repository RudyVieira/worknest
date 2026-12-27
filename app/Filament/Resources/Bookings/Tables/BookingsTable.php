<?php

namespace App\Filament\Resources\Bookings\Tables;

use App\Models\Reservation;
use App\Models\User;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class BookingsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->label('ID')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('user.name')
                    ->label('Client')
                    ->searchable(['firstname', 'lastname'])
                    ->sortable(['firstname', 'lastname']),
                TextColumn::make('space.name')
                    ->label('Espace')
                    ->searchable()
                    ->sortable()
                    ->description(fn ($record) => $record->space->owner ? 'Propriétaire: ' . $record->space->owner->name : null),
                TextColumn::make('start_datetime')
                    ->label('Début')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                TextColumn::make('end_datetime')
                    ->label('Fin')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                TextColumn::make('total_price')
                    ->label('Prix total')
                    ->money('EUR')
                    ->sortable(),
                TextColumn::make('status')
                    ->label('Statut')
                    ->badge()
                    ->state(fn (Reservation $record): string => $record->isExpired() ? 'EXPIRED' : $record->status)
                    ->color(fn (string $state): string => match ($state) {
                        'PENDING' => 'warning',
                        'CANCELLED' => 'danger',
                        'PAID' => 'success',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'PENDING' => 'En attente',
                        'EXPIRED' => 'Non payée à temps',
                        'CANCELLED' => 'Annulé',
                        'PAID' => 'Payé',
                        default => $state,
                    })
                    ->sortable(),
                TextColumn::make('refund_status')
                    ->label('Remboursement')
                    ->badge()
                    ->placeholder('-')
                    ->formatStateUsing(fn (Reservation $record): ?string => $record->refundLabel())
                    ->color(fn (string $state): string => match ($state) {
                        'succeeded' => 'success',
                        'failed', 'canceled' => 'danger',
                        default => 'warning',
                    }),
                TextColumn::make('paid_at')
                    ->label('Payé le')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('Non payé')
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('stripe_payment_intent_id')
                    ->label('Paiement Stripe')
                    ->placeholder('N/A')
                    ->limit(20)
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->label('Créé le')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Statut')
                    ->options([
                        'PENDING' => 'En attente',
                        'CANCELLED' => 'Annulé',
                        'PAID' => 'Payé',
                    ]),
                SelectFilter::make('space_id')
                    ->label('Espace')
                    ->relationship('space', 'name', fn (Builder $query) => $query->visibleInPanelTo(auth()->user()))
                    ->searchable()
                    ->preload(),
                SelectFilter::make('user_id')
                    ->label('Client')
                    ->relationship('user', 'firstname', fn (Builder $query) => $query->whereHas(
                        'reservations',
                        fn (Builder $query) => $query->visibleInPanelTo(auth()->user()),
                    ))
                    ->getOptionLabelFromRecordUsing(fn (User $record): string => $record->name)
                    ->searchable()
                    ->preload(),
            ])
            ->recordActions([
                //
            ])
            ->toolbarActions([
                //
            ])
            ->defaultSort('start_datetime', 'desc');
    }
}
