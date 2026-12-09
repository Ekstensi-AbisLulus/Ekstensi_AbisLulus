<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreMaterialRequest;
use App\Http\Requests\Admin\UpdateMaterialRequest;
use App\Models\Course;
use App\Models\LearningMaterial;
use App\Models\RatingQuestion;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class MaterialController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', LearningMaterial::class);

        $search = trim((string) ($request->input('search') ?? $request->input('q')));
        $courseId = $request->integer('course') ?: null;

        $materials = LearningMaterial::with(['admin', 'course'])
            ->when($search !== '', fn (Builder $query) => $query->where('title', 'like', '%'.$search.'%'))
            ->when($courseId !== null, fn (Builder $query) => $query->where('course_id', $courseId))
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        $courseOptions = Course::orderBy('title')->get(['id', 'title']);

        return view('admin.materials.index', compact('materials', 'search', 'courseId', 'courseOptions'));
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', LearningMaterial::class);

        $courses = $this->selectableCourses($request->user());
        $selectedCourseId = $request->integer('course') ?: null;

        return view('admin.materials.create', compact('courses', 'selectedCourseId'));
    }

    public function store(StoreMaterialRequest $request): RedirectResponse
    {
        Gate::authorize('create', LearningMaterial::class);

        $thumbnailUrl = $request->validated('thumbnail_url');

        if ($request->hasFile('thumbnail')) {
            $thumbnailUrl = $request->file('thumbnail')->store('materials', 'public');
        }

        $courseId = (int) $request->validated('course_id');

        LearningMaterial::create([
            'admin_id' => $request->user()->id,
            'course_id' => $courseId,
            'sort_order' => $request->validated('sort_order') ?? $this->nextSortOrder($courseId),
            'duration_seconds' => $request->durationSeconds(),
            'title' => $request->validated('title'),
            'description' => $request->validated('description'),
            'video_url' => $request->validated('video_url'),
            'thumbnail_url' => $thumbnailUrl,
            'is_published' => $request->has('is_published') ? $request->boolean('is_published') : true,
        ]);

        return redirect()
            ->route('admin.materials.index')
            ->with('success', 'Materi pembelajaran berhasil ditambahkan.');
    }

    public function show(LearningMaterial $material): View
    {
        Gate::authorize('view', $material);

        $ratingQuestion = RatingQuestion::activeConfig();
        $topOption = $ratingQuestion->topRecommendationOption();
        $topScore = $topOption?->score ?? 5;

        $material->load([
            'admin',
            'quizzes',
            'course',
            'reviews' => fn ($query) => $query->with(['user', 'ratingOption'])->latest('id'),
        ])
            ->loadAvg('reviews', 'rating')
            ->loadCount('reviews');

        $topRecommendationsCount = $material->reviews->filter(function ($review) use ($topScore): bool {
            if ($review->rating_option_id !== null) {
                return (bool) ($review->ratingOption?->is_top_recommendation ?? false);
            }

            return (int) $review->rating >= $topScore;
        })->count();

        $maxRatingScale = max(5, (int) ($ratingQuestion->options->max('score') ?? 5));

        return view('admin.materials.show', compact(
            'material',
            'ratingQuestion',
            'topOption',
            'topRecommendationsCount',
            'maxRatingScale',
        ));
    }

    public function edit(Request $request, LearningMaterial $material): View
    {
        Gate::authorize('update', $material);

        $courses = $this->selectableCourses($request->user());

        return view('admin.materials.edit', compact('material', 'courses'));
    }

    public function update(UpdateMaterialRequest $request, LearningMaterial $material): RedirectResponse
    {
        Gate::authorize('update', $material);

        $thumbnailUrl = $material->thumbnail_url;
        $wasExternalUrl = is_string($thumbnailUrl)
            && (str_starts_with($thumbnailUrl, 'http://') || str_starts_with($thumbnailUrl, 'https://'));

        if ($request->hasFile('thumbnail')) {
            $material->deleteStoredThumbnail();
            $thumbnailUrl = $request->file('thumbnail')->store('materials', 'public');
        } elseif ($request->filled('thumbnail_url')) {
            $newThumbnailUrl = $request->validated('thumbnail_url');
            if ($newThumbnailUrl !== $material->thumbnail_url) {
                $material->deleteStoredThumbnail();
            }
            $thumbnailUrl = $newThumbnailUrl;
        } elseif ($wasExternalUrl && $request->exists('thumbnail_url')) {
            $thumbnailUrl = null;
        }

        $courseId = (int) $request->validated('course_id');
        $sortOrder = $request->validated('sort_order')
            ?? ($courseId === $material->course_id ? $material->sort_order : $this->nextSortOrder($courseId));

        $material->update([
            'course_id' => $courseId,
            'sort_order' => $sortOrder,
            'duration_seconds' => $request->durationSeconds(),
            'title' => $request->validated('title'),
            'description' => $request->validated('description'),
            'video_url' => $request->validated('video_url'),
            'thumbnail_url' => $thumbnailUrl,
            'is_published' => $request->has('is_published')
                ? $request->boolean('is_published')
                : $material->is_published,
        ]);

        return redirect()
            ->route('admin.materials.index')
            ->with('success', 'Materi pembelajaran berhasil diperbarui.');
    }

    public function destroy(LearningMaterial $material): RedirectResponse
    {
        Gate::authorize('delete', $material);

        // Soft delete: thumbnail sengaja tidak dihapus agar riwayat (kuis, ulasan, progres) tetap utuh.
        $material->delete();

        return redirect()
            ->route('admin.materials.index')
            ->with('success', 'Materi pembelajaran berhasil dihapus.');
    }

    /**
     * Kursus yang boleh dipilih di form materi: admin hanya kursus miliknya, super admin semua.
     *
     * @return Collection<int, Course>
     */
    private function selectableCourses(User $user): Collection
    {
        return Course::query()
            ->when(! $user->isSuperAdmin(), fn (Builder $query) => $query->where('admin_id', $user->id))
            ->orderBy('title')
            ->get(['id', 'title', 'is_published']);
    }

    /**
     * Urutan berikutnya (paling akhir) di kursus, dipakai bila field Urutan dikosongkan.
     */
    private function nextSortOrder(int $courseId): int
    {
        return (int) LearningMaterial::withTrashed()->where('course_id', $courseId)->max('sort_order') + 1;
    }
}
