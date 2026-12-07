<?php

namespace App\Policies;

use App\Models\Quiz;
use App\Models\User;

/**
 * Admin hanya mengelola kuis buatannya; Super Admin boleh semua (PRD §4).
 */
class QuizPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->isSuperAdmin();
    }

    public function view(User $user, Quiz $quiz): bool
    {
        return $this->owns($user, $quiz);
    }

    public function create(User $user): bool
    {
        return $user->isAdmin() || $user->isSuperAdmin();
    }

    public function update(User $user, Quiz $quiz): bool
    {
        return $this->owns($user, $quiz);
    }

    public function delete(User $user, Quiz $quiz): bool
    {
        return $this->owns($user, $quiz);
    }

    private function owns(User $user, Quiz $quiz): bool
    {
        return $user->isSuperAdmin() || ($user->isAdmin() && $quiz->created_by === $user->id);
    }
}
