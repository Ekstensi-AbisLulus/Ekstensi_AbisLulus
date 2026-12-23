<?php

namespace App\Policies;

use App\Models\LearningMaterial;
use App\Models\User;

class LearningMaterialPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->isSuperAdmin();
    }

    /**
     * Detail materi di panel admin (termasuk rincian rating & nama penilai):
     * hanya pemilik materi atau Super Admin, sama seperti CoursePolicy::view.
     */
    public function view(User $user, LearningMaterial $material): bool
    {
        return $user->isSuperAdmin() || ($user->isAdmin() && $material->admin_id === $user->id);
    }

    /**
     * Super Admin hanya dapat melihat (view-only); tambah, ubah, dan hapus khusus Admin pemilik konten.
     */
    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, LearningMaterial $material): bool
    {
        return $user->isAdmin() && $material->admin_id === $user->id;
    }

    public function delete(User $user, LearningMaterial $material): bool
    {
        return $user->isAdmin() && $material->admin_id === $user->id;
    }
}
