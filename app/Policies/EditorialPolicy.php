<?php

namespace App\Policies;

use App\Models\User;

final class EditorialPolicy
{
    public function permits(User $user, string $role): bool
    {
        return $user->active && $user->hasConfirmedSecondFactor() && in_array($role, $user->roles, true)
            && ($role !== 'identity' || $user->hasEnabledTwoFactorAuthentication());
    }

    public function previewCover(User $user): bool
    {
        return array_any(['editor', 'publisher'], fn (string $role) => $this->permits($user, $role));
    }
}
