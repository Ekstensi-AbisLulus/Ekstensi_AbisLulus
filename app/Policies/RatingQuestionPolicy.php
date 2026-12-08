<?php

namespace App\Policies;

use App\Models\RatingQuestion;
use App\Models\User;

class RatingQuestionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function update(User $user, RatingQuestion $ratingQuestion): bool
    {
        return $user->isSuperAdmin();
    }
}
