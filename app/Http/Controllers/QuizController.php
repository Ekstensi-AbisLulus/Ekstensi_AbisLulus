<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EnsureMandatoryRatingCompleted;
use App\Http\Requests\SubmitQuizRequest;
use App\Models\LearningReview;
use App\Models\Quiz;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Models\RatingQuestion;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Pengguna mengerjakan kuis (PRD §7 F5 sisi user, §10.3 F1).
 */
class QuizController extends Controller
{
    public function show(Request $request, Quiz $quiz): View|RedirectResponse
    {
        $this->ensureAvailable($quiz);

        if ($this->isLocked($request->user(), $quiz)) {
            return $this->redirectLocked($quiz);
        }

        $request->session()->put($this->startedKey($quiz), now()->toIso8601String());

        $quiz->load(['material', 'questions.options']);

        return view('quizzes.show', compact('quiz'));
    }

    public function submit(SubmitQuizRequest $request, Quiz $quiz): RedirectResponse
    {
        $this->ensureAvailable($quiz);

        $user = $request->user();

        if ($this->isLocked($user, $quiz)) {
            return $this->redirectLocked($quiz);
        }

        $answers = $request->answers();
        $startedAt = $request->session()->pull($this->startedKey($quiz));

        $attempt = DB::transaction(function () use ($quiz, $user, $answers, $startedAt) {
            $attempt = QuizAttempt::create([
                'user_id' => $user->id,
                'quiz_id' => $quiz->id,
                'score' => 0,
                'correct_count' => 0,
                'incorrect_count' => 0,
                'started_at' => $startedAt ? Carbon::parse($startedAt) : now(),
            ]);

            // Satu baris jawaban untuk setiap soal; soal yang tidak dijawab disimpan dengan opsi NULL.
            foreach ($quiz->questions()->with('options')->get() as $question) {
                $optionId = $answers[$question->id] ?? null;
                $option = $optionId ? $question->options->firstWhere('id', $optionId) : null;

                QuizAnswer::create([
                    'attempt_id' => $attempt->id,
                    'question_id' => $question->id,
                    'selected_option_id' => $option?->id,
                    'is_correct' => (bool) $option?->is_correct,
                    'answered_at' => now(),
                ]);
            }

            return $attempt->calculateScore();
        });

        return redirect()
            ->route('quizzes.result', $attempt)
            ->with('success', 'Jawaban berhasil dikirim.');
    }

    public function result(Request $request, QuizAttempt $attempt): View
    {
        Gate::authorize('view', $attempt);

        $attempt->load(['user', 'quiz.material.course', 'answers.question.options', 'answers.selectedOption']);

        $answers = $attempt->answers
            ->sortBy(fn (QuizAnswer $answer) => [$answer->question?->sort_order ?? PHP_INT_MAX, $answer->question_id])
            ->values();

        $material = $attempt->quiz?->material;
        $ratingQuestion = null;
        $userReview = null;
        $ratingEligibility = null;

        if ($material && ! $material->trashed() && $material->isVisible()) {
            $ratingQuestion = RatingQuestion::activeConfig();
            $ratingEligibility = $attempt->user->ratingEligibility($material, $ratingQuestion);
            $userReview = LearningReview::query()
                ->where('user_id', $attempt->user_id)
                ->where('material_id', $material->id)
                ->first();

            if ($ratingEligibility['eligible'] && $userReview === null) {
                $request->session()->put(EnsureMandatoryRatingCompleted::SESSION_KEY, [
                    'material_id' => $material->id,
                    'attempt_id' => $attempt->id,
                ]);
            }
        }

        return view('quizzes.result', compact(
            'attempt',
            'answers',
            'ratingQuestion',
            'userReview',
            'ratingEligibility',
        ));
    }

    /**
     * Kuis hanya bisa dikerjakan bila materinya tampil ke publik dan kuis punya soal.
     */
    private function ensureAvailable(Quiz $quiz): void
    {
        if ($quiz->material_id !== null) {
            $material = $quiz->material;

            abort_unless($material && ! $material->trashed() && $material->isVisible(), 404);
        }

        abort_unless($quiz->questions()->exists(), 404);
    }

    /**
     * Terkunci sampai video materi selesai ditonton. Kuis lama tanpa materi tidak dikunci.
     */
    private function isLocked(User $user, Quiz $quiz): bool
    {
        return $quiz->material !== null && ! $user->hasCompletedMaterial($quiz->material);
    }

    private function redirectLocked(Quiz $quiz): RedirectResponse
    {
        return redirect()
            ->route('materials.show', $quiz->material)
            ->with('error', 'Tonton video sampai selesai untuk membuka kuis.');
    }

    private function startedKey(Quiz $quiz): string
    {
        return "quiz_started.{$quiz->id}";
    }
}
