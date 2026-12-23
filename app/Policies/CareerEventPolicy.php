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
        return $user->isSuperAdmin() || $this->owns($user, $event);
    }

    /**
     * Super Admin hanya dapat melihat (view-only); tambah, ubah, dan hapus khusus Admin pemilik konten.
     */
    public function create(User $user): bool
    {
        return $user->isAdmin();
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
        return $user->isAdmin() && $event->admin_id === $user->id;
    }
}
