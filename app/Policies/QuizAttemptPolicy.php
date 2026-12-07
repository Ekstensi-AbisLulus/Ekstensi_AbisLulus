<?php

namespace App\Policies;

use App\Models\QuizAttempt;
use App\Models\User;

/**
 * Hasil kuis hanya bisa dilihat oleh pengguna yang mengerjakannya.
 */
class QuizAttemptPolicy
{
    public function view(User $user, QuizAttempt $attempt): bool
    {
        return $attempt->user_id === $user->id;
    }
}
