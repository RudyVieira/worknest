<?php

namespace App\Filament\Resources\Spaces\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use App\Models\EquipmentType;

class SpaceForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informations générales')
                    ->schema([
                        TextInput::make('name')
                            ->label('Nom')
                            ->maxLength(100)
                            ->required(),
                        Textarea::make('description')
                            ->label('Description')
                            ->maxLength(5000)
                            ->columnSpanFull(),
                        FileUpload::make('image')
                            ->label('Image')
                            ->image()
                            // image/* laisserait passer le SVG, qui peut contenir du JavaScript
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                            ->imageEditor()
                            ->imageEditorAspectRatios([
                                '16:9',
                                '4:3',
                                '1:1',
                            ])
                            ->disk('public')
                            ->directory('spaces')
                            ->visibility('public')
                            ->disabled(fn (): bool => (bool) config('demo.enabled'))
                            ->maxSize(5120)
                            ->columnSpanFull()
                            ->helperText(fn (): string => config('demo.enabled')
                                ? 'L\'envoi d\'images est désactivé dans la démo.'
                                : 'Formats acceptés : JPG, PNG, WebP. Taille maximale : 5 Mo'),
                        TextInput::make('address')
                            ->label('Adresse')
                            ->maxLength(255)
                            ->columnSpanFull(),
                        TextInput::make('latitude')
                            ->label('Latitude')
                            ->required()
                            ->numeric()
                            ->minValue(-90)
                            ->maxValue(90),
                        TextInput::make('longitude')
                            ->label('Longitude')
                            ->required()
                            ->numeric()
                            ->minValue(-180)
                            ->maxValue(180),
                        TextInput::make('capacity')
                            ->label('Capacité')
                            ->required()
                            ->integer()
                            ->minValue(1)
                            ->maxValue(1000),
                        TextInput::make('price_per_hour')
                            ->label('Prix par heure')
                            ->required()
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(9999.99)
                            ->prefix('€'),
                        Select::make('owner_id')
                            ->label('Propriétaire')
                            // Un champ masqué n'est pas enregistré : seul un administrateur change le propriétaire
                            ->visible(fn (): bool => auth()->user()->can('assign_space_owner'))
                            ->relationship(
                                name: 'owner',
                                titleAttribute: 'firstname',
                                modifyQueryUsing: fn ($query) => $query->orderBy('firstname')->orderBy('lastname')
                            )
                            ->getOptionLabelFromRecordUsing(fn ($record) => "{$record->firstname} {$record->lastname}")
                            ->searchable(['firstname', 'lastname', 'email'])
                            ->required(),
                        Select::make('status')
                            ->label('Statut')
                            ->options([
                                'AVAILABLE' => 'Disponible',
                                'MAINTENANCE' => 'Maintenance',
                                'DISABLED' => 'Désactivé',
                            ])
                            ->default('AVAILABLE')
                            ->required(),
                    ])
                    ->columns(2),
                
                Section::make('Équipements')
                    ->schema([
                        Repeater::make('space_equipment')
                            ->hiddenLabel()
                            ->schema([
                                Select::make('equipment_type_id')
                                    ->label('Type d\'équipement')
                                    ->options(fn () => EquipmentType::orderBy('name')->pluck('name', 'id'))
                                    ->required()
                                    ->searchable()
                                    ->distinct()
                                    ->disableOptionsWhenSelectedInSiblingRepeaterItems(),
                                TextInput::make('quantity')
                                    ->label('Quantité')
                                    ->required()
                                    ->numeric()
                                    ->default(1)
                                    ->minValue(1),
                            ])
                            ->columns(2)
                            ->defaultItems(0)
                            ->addActionLabel('Ajouter un équipement')
                            ->reorderable(false)
                            ->collapsible()
                            ->itemLabel(fn (array $state): ?string => 
                                EquipmentType::find($state['equipment_type_id'])?->name . ' (x' . ($state['quantity'] ?? 1) . ')'
                            ),
                    ])
                    ->collapsible(),
            ]);
    }
}
