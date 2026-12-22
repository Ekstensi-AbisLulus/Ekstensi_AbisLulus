<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EnsureMandatoryRatingCompleted;
use App\Http\Requests\StoreLearningReviewRequest;
use App\Models\LearningMaterial;
use App\Models\LearningReview;
use App\Models\QuizAttempt;
use App\Models\RatingOption;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class ReviewController extends Controller
{
    public function store(StoreLearningReviewRequest $request, LearningMaterial $material): RedirectResponse
    {
        Gate::authorize('create', LearningReview::class);

        $material->load('course');
        abort_unless($material->isVisible(), 404);

        $eligibility = $request->user()->ratingEligibility($material);

        if (! $eligibility['eligible']) {
            return redirect()
                ->route('materials.show', $material)
                ->with('error', $eligibility['reason']);
        }

        $option = RatingOption::query()->findOrFail($request->validated('rating_option_id'));

        $review = LearningReview::updateOrCreate(
            [
                'user_id' => $request->user()->id,
                'material_id' => $material->id,
            ],
            [
                'rating_option_id' => $option->id,
                'rating' => $option->score,
            ],
        );

        $request->session()->forget(EnsureMandatoryRatingCompleted::SESSION_KEY);

        $message = $review->wasRecentlyCreated
            ? 'Rating materi berhasil disimpan.'
            : 'Rating materi berhasil diperbarui.';

        return $this->redirectAfterSave($request, $material, $message);
    }

    public function update(StoreLearningReviewRequest $request, LearningMaterial $material): RedirectResponse
    {
        $material->load('course');
        abort_unless($material->isVisible(), 404);

        $eligibility = $request->user()->ratingEligibility($material);

        if (! $eligibility['eligible']) {
            return redirect()
                ->route('materials.show', $material)
                ->with('error', $eligibility['reason']);
        }

        $review = LearningReview::query()
            ->where('user_id', $request->user()->id)
            ->where('material_id', $material->id)
            ->firstOrFail();

        Gate::authorize('update', $review);

        $option = RatingOption::query()->findOrFail($request->validated('rating_option_id'));

        $review->update([
            'rating_option_id' => $option->id,
            'rating' => $option->score,
        ]);

        $request->session()->forget(EnsureMandatoryRatingCompleted::SESSION_KEY);

        return $this->redirectAfterSave($request, $material, 'Rating materi berhasil diperbarui.');
    }

    private function redirectAfterSave(
        StoreLearningReviewRequest $request,
        LearningMaterial $material,
        string $message,
    ): RedirectResponse {
        $attemptId = $request->integer('from_attempt');

        if ($attemptId > 0) {
            $attempt = QuizAttempt::query()
                ->whereKey($attemptId)
                ->where('user_id', $request->user()->id)
                ->whereHas('quiz', fn ($query) => $query->withTrashed()->where('material_id', $material->id))
                ->first();

            if ($attempt !== null) {
                return redirect()
                    ->route('quizzes.result', $attempt)
                    ->with('success', $message);
            }
        }

        return redirect()
            ->route('materials.show', $material)
            ->with('success', $message);
    }
}
