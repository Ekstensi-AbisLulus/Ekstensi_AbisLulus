<?php

namespace App\Policies;

use App\Models\Testimonial;
use App\Models\User;

class TestimonialPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    /**
     * Testimoni hanya boleh diisi oleh akun Pengguna (bukan Admin atau Super Admin).
     */
    public function create(User $user): bool
    {
        return $user->isUser();
    }

    public function toggle(User $user, Testimonial $testimonial): bool
    {
        return $user->isSuperAdmin();
    }
}
