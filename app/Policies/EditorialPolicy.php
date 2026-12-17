<?php

namespace App\Policies;

use App\Models\User;

final class EditorialPolicy
{
    public function permits(User $user, string $role): bool
    {
        return $user->active && $user->two_factor_confirmed_at !== null
            && $user->two_factor_secret !== null && in_array($role, $user->roles, true);
    }
}
