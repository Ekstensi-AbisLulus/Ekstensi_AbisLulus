<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function view(User $user, User $target): bool
    {
        return $user->isSuperAdmin() && $target->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function update(User $user, User $target): bool
    {
        return $user->isSuperAdmin() && $target->isAdmin() && ! $user->is($target);
    }

    public function delete(User $user, User $target): bool
    {
        return $user->isSuperAdmin() && $target->isAdmin() && ! $user->is($target);
    }
}
