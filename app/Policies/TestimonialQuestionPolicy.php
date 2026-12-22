<?php

namespace App\Policies;

use App\Models\TestimonialQuestion;
use App\Models\User;

class TestimonialQuestionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function update(User $user, TestimonialQuestion $question): bool
    {
        return $user->isSuperAdmin();
    }
}
