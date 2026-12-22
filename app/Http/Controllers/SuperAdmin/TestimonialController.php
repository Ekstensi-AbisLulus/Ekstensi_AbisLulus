<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SuperAdmin\UpdateTestimonialQuestionRequest;
use App\Models\Testimonial;
use App\Models\TestimonialQuestion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class TestimonialController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Testimonial::class);

        $testimonialQuestion = TestimonialQuestion::activeConfig()->load('updatedBy');
        $search = trim((string) ($request->input('search') ?? $request->input('q')));
        $visibility = (string) $request->input('visibility', 'all');

        $testimonials = Testimonial::query()
            ->with(['user.profile', 'question'])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';

                $query->where(fn (Builder $inner) => $inner
                    ->where('content', 'like', $like)
                    ->orWhereHas('user', fn (Builder $user) => $user->where('name', 'like', $like)));
            })
            ->when($visibility === 'visible', fn (Builder $query) => $query->where('is_visible', true))
            ->when($visibility === 'hidden', fn (Builder $query) => $query->where('is_visible', false))
            ->orderByDesc('is_visible')
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        $totalCount = Testimonial::count();
        $visibleCount = Testimonial::visible()->count();
        $maxVisible = Testimonial::MAX_LANDING_VISIBLE;

        return view('super-admin.testimonials.index', compact(
            'testimonialQuestion',
            'testimonials',
            'search',
            'visibility',
            'totalCount',
            'visibleCount',
            'maxVisible',
        ));
    }

    public function updateQuestion(UpdateTestimonialQuestionRequest $request): RedirectResponse
    {
        $question = TestimonialQuestion::activeConfig();
        Gate::authorize('update', $question);

        $question->update([
            'question_text' => $request->validated('question_text'),
            'updated_by' => $request->user()->id,
        ]);

        return redirect()
            ->route('super-admin.testimonials.index')
            ->with('success', 'Pertanyaan master testimoni berhasil diperbarui.');
    }

    public function toggle(Testimonial $testimonial): RedirectResponse
    {
        Gate::authorize('toggle', $testimonial);

        $maxVisible = Testimonial::MAX_LANDING_VISIBLE;

        $toggledToVisible = DB::transaction(function () use ($testimonial, $maxVisible): ?bool {
            $fresh = Testimonial::query()->whereKey($testimonial->id)->lockForUpdate()->firstOrFail();

            if (! $fresh->is_visible) {
                $visibleCount = Testimonial::query()->where('is_visible', true)->count();

                if ($visibleCount >= $maxVisible) {
                    return null;
                }
            }

            $nextState = ! $fresh->is_visible;
            $fresh->update(['is_visible' => $nextState]);

            return $nextState;
        });

        if ($toggledToVisible === null) {
            return redirect()
                ->back()
                ->with('error', "Maksimal {$maxVisible} testimoni yang dapat ditampilkan di Landing Page. Sembunyikan salah satu testimoni terlebih dahulu.");
        }

        $message = $toggledToVisible
            ? 'Testimoni berhasil dipilih untuk tampil di Landing Page.'
            : 'Testimoni disembunyikan dari Landing Page.';

        return redirect()
            ->back()
            ->with('success', $message);
    }
}
