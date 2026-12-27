<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Closes an account and erases its personal data (GDPR, right to erasure).
 */
class AccountClosure
{
    /**
     * Explain why the account cannot be closed yet, or return null if it can.
     */
    public function obstacle(User $user): ?string
    {
        return match (true) {
            $user->ownedSpaces()->exists() => 'Ce compte gère des espaces. Un administrateur doit d\'abord les confier à un autre propriétaire.',
            $user->reservations()->holdingPlaces()->where('end_datetime', '>', now())->exists() => 'Ce compte a des réservations à venir. Elles doivent d\'abord être annulées.',
            $user->hasRole('admin') && User::role('admin')->where('status', 'ACTIVE')->whereKeyNot($user->id)->doesntExist() => 'Ce compte est le dernier administrateur. Nommez-en d\'abord un autre.',
            default => null,
        };
    }

    /**
     * Delete the account, or anonymize it when reservations and invoices depend on it.
     */
    public function close(User $user): void
    {
        DB::transaction(function () use ($user): void {
            Password::broker()->deleteToken($user);

            if ($user->canBeDeleted()) {
                $user->delete();
            } else {
                $this->anonymize($user);
            }
        });
    }

    /**
     * Invoices keep the name printed on them: the law requires them for ten years.
     */
    private function anonymize(User $user): void
    {
        $user->syncRoles([]);

        $user->forceFill([
            'firstname' => 'Compte',
            'lastname' => 'supprimé',
            'email' => "compte-{$user->id}@supprime.invalid",
            'email_verified_at' => null,
            'password' => Str::random(64), // also signs out the other sessions
            'remember_token' => null,
            'status' => 'SUSPENDED',
            'anonymized_at' => now(),
        ])->save();
    }
}
