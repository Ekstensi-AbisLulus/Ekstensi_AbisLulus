<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Quiz;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * PBI-41: admin melihat jawaban dan nilai satu percobaan peserta (hanya baca).
 */
class QuizAttemptController extends Controller
{
    public function show(Quiz $quiz, QuizAttempt $attempt): View
    {
        Gate::authorize('view', $quiz);

        // scopeBindings sudah memastikan attempt milik kuis ini; yang belum selesai tidak ditampilkan.
        abort_if($attempt->completed_at === null, 404);

        // Jawaban dibaca dari quiz_answers; relasi question memakai withTrashed sehingga versi soal
        // saat dikerjakan tetap tampil walau sudah diubah/dihapus admin (PBI-16).
        $attempt->load(['user:id,name', 'answers.question.options', 'answers.selectedOption']);

        $answers = $attempt->answers
            ->sortBy(fn (QuizAnswer $answer) => [$answer->question?->sort_order ?? PHP_INT_MAX, $answer->question_id])
            ->values();

        $attemptNumber = QuizAttempt::query()
            ->where('quiz_id', $attempt->quiz_id)
            ->where('user_id', $attempt->user_id)
            ->whereNotNull('completed_at')
            ->where('id', '<=', $attempt->id)
            ->count();

        return view('admin.quizzes.attempts.show', compact('quiz', 'attempt', 'answers', 'attemptNumber'));
    }
}
