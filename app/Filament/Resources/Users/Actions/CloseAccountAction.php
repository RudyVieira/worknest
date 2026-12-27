<?php

namespace App\Filament\Resources\Users\Actions;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use App\Services\AccountClosure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * Answers an erasure request received by an admin.
 */
class CloseAccountAction
{
    public static function make(): Action
    {
        return Action::make('closeAccount')
            ->label('Effacer les données')
            ->icon(Heroicon::OutlinedUserMinus)
            ->color('danger')
            ->authorize('close')
            ->requiresConfirmation()
            ->modalHeading('Effacer les données personnelles')
            ->modalDescription('Le compte est fermé, et le nom et l\'adresse e-mail sont effacés définitivement. Les réservations passées restent, sans nom. Les factures gardent le leur, comme la loi l\'exige.')
            ->modalSubmitActionLabel('Effacer définitivement')
            ->action(function (User $record, AccountClosure $closure): void {
                if ($obstacle = $closure->obstacle($record)) {
                    Notification::make()->danger()->title('Les données n\'ont pas été effacées')->body($obstacle)->send();

                    return;
                }

                $closure->close($record);
                Notification::make()->success()->title('Données personnelles effacées')->send();
                redirect(UserResource::getUrl());
            });
    }
}
