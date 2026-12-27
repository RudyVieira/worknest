<?php

namespace App\Filament\Resources\Users\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class UserInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('firstname')
                    ->label('Prénom'),
                TextEntry::make('lastname')
                    ->label('Nom'),
                TextEntry::make('email')
                    ->label('E-mail'),
                TextEntry::make('email_verified_at')
                    ->label('E-mail vérifié le')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('-'),
                TextEntry::make('status')
                    ->label('Statut')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'ACTIVE' => 'Actif',
                        'SUSPENDED' => 'Suspendu',
                        default => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'ACTIVE' => 'success',
                        'SUSPENDED' => 'danger',
                        default => 'gray',
                    }),
                TextEntry::make('created_at')
                    ->label('Créé le')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('-'),
                TextEntry::make('updated_at')
                    ->label('Modifié le')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('-'),
            ]);
    }
}
