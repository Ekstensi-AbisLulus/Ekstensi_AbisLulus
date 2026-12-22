<?php

namespace App\Policies;

use App\Models\CareerEvent;
use App\Models\User;

/**
 * Admin hanya mengelola kegiatan miliknya; Super Admin boleh semua (PRD §4).
 */
class CareerEventPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->isSuperAdmin();
    }

    public function view(User $user, CareerEvent $event): bool
    {
        return $this->owns($user, $event);
    }

    public function create(User $user): bool
    {
        return $user->isAdmin() || $user->isSuperAdmin();
    }

    public function update(User $user, CareerEvent $event): bool
    {
        return $this->owns($user, $event);
    }

    public function delete(User $user, CareerEvent $event): bool
    {
        return $this->owns($user, $event);
    }

    private function owns(User $user, CareerEvent $event): bool
    {
        return $user->isSuperAdmin() || ($user->isAdmin() && $event->admin_id === $user->id);
    }
}
