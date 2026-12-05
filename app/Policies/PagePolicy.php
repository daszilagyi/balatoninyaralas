<?php

namespace App\Policies;

use App\Models\Page;
use App\Models\User;

/**
 * Szerkesztő: szerkeszt, publikál, archivál. Adminisztrátor: ugyanez + törlés.
 * (Az admin-felület kemény kapuja a User::canAccessPanel.)
 */
class PagePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Page $page): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Page $page): bool
    {
        return true;
    }

    public function publish(User $user, Page $page): bool
    {
        return true;
    }

    public function archive(User $user, Page $page): bool
    {
        return true;
    }

    public function delete(User $user, Page $page): bool
    {
        return $user->isAdmin();
    }

    public function deleteAny(User $user): bool
    {
        return $user->isAdmin();
    }
}
