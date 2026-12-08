<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SuperAdmin\UpdateRatingQuestionRequest;
use App\Models\LearningReview;
use App\Models\RatingQuestion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class RatingQuestionController extends Controller
{
    public function edit(): View
    {
        Gate::authorize('viewAny', RatingQuestion::class);

        $ratingQuestion = RatingQuestion::activeConfig()->load('updatedBy');
        $reviewsCount = LearningReview::count();

        return view('super-admin.rating-config.edit', compact('ratingQuestion', 'reviewsCount'));
    }

    public function update(UpdateRatingQuestionRequest $request): RedirectResponse
    {
        $ratingQuestion = RatingQuestion::activeConfig();
        Gate::authorize('update', $ratingQuestion);

        $validated = $request->validated();
        $topIndex = (int) $validated['top_recommendation_index'];

        DB::transaction(function () use ($ratingQuestion, $validated, $topIndex, $request): void {
            $ratingQuestion->update([
                'question_text' => $validated['question_text'],
                'min_quiz_score' => (int) $validated['min_quiz_score'],
                'updated_by' => $request->user()->id,
            ]);

            $existingOptions = $ratingQuestion->options()->get()->keyBy('id');
            $keptIds = [];

            foreach (array_values($validated['options']) as $index => $optionData) {
                $payload = [
                    'score' => (int) $optionData['score'],
                    'label' => $optionData['label'],
                    'is_top_recommendation' => $index === $topIndex,
                    'sort_order' => $index + 1,
                ];

                $optionId = $optionData['id'] ?? null;

                if ($optionId !== null && $existingOptions->has((int) $optionId)) {
                    $option = $existingOptions->get((int) $optionId);
                    $option->update($payload);
                    $keptIds[] = $option->id;
                } else {
                    $created = $ratingQuestion->options()->create($payload);
                    $keptIds[] = $created->id;
                }
            }

            // Opsi yang dihapus di-soft-delete agar riwayat ulasan lama tetap terjaga.
            $ratingQuestion->options()
                ->whereNotIn('id', $keptIds)
                ->delete();
        });

        return redirect()
            ->route('super-admin.rating-config.edit')
            ->with('success', 'Konfigurasi master rating berhasil diperbarui.');
    }
}
