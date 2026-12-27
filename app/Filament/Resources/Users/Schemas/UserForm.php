<?php

namespace App\Filament\Resources\Users\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Password;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('firstname')
                    ->label('Prénom')
                    ->maxLength(70)
                    ->required(),
                TextInput::make('lastname')
                    ->label('Nom')
                    ->maxLength(70)
                    ->required(),
                TextInput::make('email')
                    ->label('Email')
                    ->email()
                    ->maxLength(191)
                    ->unique()
                    ->required(),
                DateTimePicker::make('email_verified_at')
                    ->label('Email vérifié le')
                    ->helperText('Sans date, l\'utilisateur doit confirmer son adresse avant de réserver ou d\'ouvrir l\'administration.'),
                TextInput::make('password')
                    ->label('Mot de passe')
                    ->password()
                    ->rule(Password::default())
                    ->required(fn ($context) => $context === 'create')
                    ->dehydrated(fn ($state) => filled($state)),
                Select::make('status')
                    ->label('Statut')
                    ->options([
                        'ACTIVE' => 'Actif', 
                        'SUSPENDED' => 'Suspendu'
                    ])
                    ->default('ACTIVE')
                    ->required(),
                Select::make('roles')
                    ->label('Rôles')
                    ->relationship('roles', 'name')
                    ->multiple()
                    ->visible(fn (): bool => auth()->user()->can('manage_user_roles'))
                    ->preload()
                    ->getOptionLabelFromRecordUsing(fn ($record) => match($record->name) {
                        'admin' => 'Administrateur',
                        'owner' => 'Propriétaire',
                        'user' => 'Utilisateur',
                        default => $record->name,
                    })
                    ->helperText('Sélectionnez un ou plusieurs rôles pour cet utilisateur'),
            ]);
    }
}
