<?php

namespace App\Policies;

use App\Models\Space;
use App\Models\User;

class SpacePolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->can('view_spaces') || $user->hasRole('owner');
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Space $space): bool
    {
        if ($user->can('view_spaces')) {
            return true;
        }

        // Space owner can only view their own spaces
        return $user->hasRole('owner') && $space->owner_id === $user->id;
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->can('create_spaces');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Space $space): bool
    {
        if ($user->can('edit_spaces')) {
            return true;
        }

        // Space owner can edit their own spaces
        return $user->hasRole('owner') && $space->owner_id === $user->id;
    }

    /**
     * Determine whether the user can delete the model.
     * Records still referenced elsewhere are kept (foreign keys would reject the deletion).
     */
    public function delete(User $user, Space $space): bool
    {
        return $user->can('delete_spaces') && $space->reservations()->doesntExist();
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Space $space): bool
    {
        return $user->can('delete_spaces');
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Space $space): bool
    {
        return $user->can('delete_spaces');
    }

    /**
     * Determine whether the user can use bulk deletion. Filament allows any
     * ability missing from a policy, so bulk abilities must be declared.
     */
    public function deleteAny(User $user): bool
    {
        return $user->can('delete_spaces');
    }

    /**
     * Determine whether the user can restore models in bulk.
     */
    public function restoreAny(User $user): bool
    {
        return $user->can('delete_spaces');
    }

    /**
     * Determine whether the user can permanently delete models in bulk.
     */
    public function forceDeleteAny(User $user): bool
    {
        return $user->can('delete_spaces');
    }
}
