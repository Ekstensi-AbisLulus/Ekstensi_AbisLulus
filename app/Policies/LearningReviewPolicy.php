<?php

namespace App\Policies;

use App\Models\LearningReview;
use App\Models\User;

class LearningReviewPolicy
{
    /**
     * Rating materi hanya boleh diisi oleh pengguna (bukan admin atau super admin).
     */
    public function create(User $user): bool
    {
        return $user->isUser();
    }

    public function update(User $user, LearningReview $review): bool
    {
        return $user->isUser() && $review->user_id === $user->id;
    }
}
