<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->can('view_users');
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, User $model): bool
    {
        return $user->can('view_users');
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->can('create_users');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, User $model): bool
    {
        return $user->can('edit_users') && ! $model->isAnonymized();
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, User $model): bool
    {
        // Prevent user from deleting themselves
        if ($user->id === $model->id) {
            return false;
        }

        return $user->can('delete_users') && $model->canBeDeleted();
    }

    /**
     * Determine whether the user can close the account and erase its personal data.
     * Admins close their own account from their profile.
     */
    public function close(User $user, User $model): bool
    {
        return $user->can('delete_users') && $user->id !== $model->id && ! $model->isAnonymized();
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, User $model): bool
    {
        return $user->can('delete_users');
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, User $model): bool
    {
        return $user->can('delete_users');
    }

    /**
     * Determine whether the user can use bulk deletion. Filament allows any
     * ability missing from a policy, so bulk abilities must be declared.
     */
    public function deleteAny(User $user): bool
    {
        return $user->can('delete_users');
    }

    /**
     * Determine whether the user can restore models in bulk.
     */
    public function restoreAny(User $user): bool
    {
        return $user->can('delete_users');
    }

    /**
     * Determine whether the user can permanently delete models in bulk.
     */
    public function forceDeleteAny(User $user): bool
    {
        return $user->can('delete_users');
    }
}
