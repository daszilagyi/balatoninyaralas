<?php

namespace App\Policies;

use App\Models\LandingSubmission;
use App\Models\User;

/**
 * Leadek: szerkesztő és adminisztrátor is látja és státuszt állít; létrehozni és
 * szerkeszteni senki sem tud (csak a beküldés hoz létre); törölni csak adminisztrátor.
 */
class LandingSubmissionPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, LandingSubmission $submission): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return false;
    }

    /** Csak a státusz állítható (LeadsTable::statusAction). */
    public function update(User $user, LandingSubmission $submission): bool
    {
        return true;
    }

    public function delete(User $user, LandingSubmission $submission): bool
    {
        return $user->isAdmin();
    }

    public function deleteAny(User $user): bool
    {
        return $user->isAdmin();
    }
}
