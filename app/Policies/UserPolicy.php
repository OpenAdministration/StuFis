<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    /**
     * If admin, allow all.
     */
    public function before(User $user, string $ability): ?bool
    {
        return $user->getGroups()->contains('admin') ? true : null;
    }

    public function login(User $user): bool
    {
        return $user->getGroups()->contains('login');
    }

    public function finance(User $user): bool
    {
        return $user->getGroups()->contains('ref-finanzen');
    }

    public function cashOfficer(User $user): bool
    {
        return $user->getGroups()->contains('ref-finanzen-kv');
    }

    public function budgetOfficer(User $user): bool
    {
        return $user->getGroups()->contains('ref-finanzen-hv');
    }

    public function checkReceipts(User $user): bool
    {
        return $user->getGroups()->contains('ref-finanzen-belege');
    }

    public function isOfficer(User $user): bool
    {
        if ($this->cashOfficer($user)) {
            return true;
        }

        return $this->budgetOfficer($user);
    }

    public function admin(User $user): bool
    {
        return $user->getGroups()->contains('admin');
    }

    public function seeExtendedMenu(User $user): bool
    {
        return $user->getGroups()->contains('ref-finanzen');
    }

    public function viewAppConfiguration(User $user): bool
    {
        return $user->getGroups()->contains('admin');
    }

    public function updateAppConfiguration(User $user): bool
    {
        return $user->getGroups()->contains('admin');
    }
}
