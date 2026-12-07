<?php

namespace App\Policies;

use App\Models\Landing;
use App\Models\User;

/**
 * Szerkesztő: szerkeszt, publikál, archivál. Adminisztrátor: ugyanez + törlés.
 * (Az admin-felület kemény kapuja a User::canAccessPanel.)
 */
class LandingPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Landing $landing): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Landing $landing): bool
    {
        return true;
    }

    public function publish(User $user, Landing $landing): bool
    {
        return true;
    }

    public function archive(User $user, Landing $landing): bool
    {
        return true;
    }

    public function delete(User $user, Landing $landing): bool
    {
        return $user->isAdmin();
    }

    public function deleteAny(User $user): bool
    {
        return $user->isAdmin();
    }
}
