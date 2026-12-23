<?php

namespace App\Policies;

use App\Models\Course;
use App\Models\User;

/**
 * Admin hanya mengelola kursus miliknya; Super Admin boleh semua (PRD §4).
 */
class CoursePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->isSuperAdmin();
    }

    public function view(User $user, Course $course): bool
    {
        return $user->isSuperAdmin() || $this->owns($user, $course);
    }

    /**
     * Super Admin hanya dapat melihat (view-only); tambah, ubah, dan hapus khusus Admin pemilik konten.
     */
    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, Course $course): bool
    {
        return $this->owns($user, $course);
    }

    public function delete(User $user, Course $course): bool
    {
        return $this->owns($user, $course);
    }

    private function owns(User $user, Course $course): bool
    {
        return $user->isAdmin() && $course->admin_id === $user->id;
    }
}
