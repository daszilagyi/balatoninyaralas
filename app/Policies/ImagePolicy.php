<?php

namespace App\Policies;

use App\Models\Image;
use App\Models\User;

/**
 * Médiatár: szerkesztő és adminisztrátor tölt fel és szerkeszt; törölni csak
 * adminisztrátor tud, és csak olyan képet, amelyet egyik landing sem használ.
 */
class ImagePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Image $image): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Image $image): bool
    {
        return true;
    }

    public function delete(User $user, Image $image): bool
    {
        return $user->isAdmin() && $image->landings()->isEmpty();
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
