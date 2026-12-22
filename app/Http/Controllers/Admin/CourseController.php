<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreCourseRequest;
use App\Http\Requests\Admin\UpdateCourseRequest;
use App\Models\Course;
use App\Models\RatingQuestion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Manajemen Kursus: master kelas tempat materi video dikelompokkan.
 */
class CourseController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Course::class);

        $user = $request->user();
        $search = trim((string) $request->input('search'));

        $courses = Course::query()
            ->with('admin')
            ->withCount('materials')
            ->when(! $user->isSuperAdmin(), fn (Builder $query) => $query->where('admin_id', $user->id))
            ->when($search !== '', fn (Builder $query) => $query->where('title', 'like', '%'.$search.'%'))
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        return view('admin.courses.index', compact('courses', 'search'));
    }

    public function create(): View
    {
        Gate::authorize('create', Course::class);

        return view('admin.courses.create');
    }

    public function store(StoreCourseRequest $request): RedirectResponse
    {
        $thumbnailUrl = $request->hasFile('thumbnail')
            ? $request->file('thumbnail')->store('courses', 'public')
            : $request->validated('thumbnail_url');

        Course::create([
            'admin_id' => $request->user()->id,
            'title' => $request->validated('title'),
            'description' => $request->validated('description'),
            'thumbnail_url' => $thumbnailUrl,
            'is_published' => $request->has('is_published') ? $request->boolean('is_published') : true,
        ]);

        return redirect()
            ->route('admin.courses.index')
            ->with('success', 'Kursus berhasil ditambahkan.');
    }

    public function show(Course $course): View
    {
        Gate::authorize('view', $course);

        $ratingQuestion = RatingQuestion::activeConfig();
        $topOption = $ratingQuestion->topRecommendationOption();
        $topScore = $topOption?->score ?? 5;

        $course->load([
            'admin',
            'materials' => fn ($query) => $query
                ->with(['reviews' => fn ($reviews) => $reviews->with(['user', 'ratingOption'])->latest('id')])
                ->withCount('reviews')
                ->withAvg('reviews', 'rating')
                ->withTopRecommendationCount($topScore),
        ])->loadCount('materials');

        $allReviews = $course->materials->flatMap(fn ($material) => $material->reviews);
        $totalRatings = $allReviews->count();
        $totalTopRecommendations = (int) $course->materials->sum('top_recommendations_count');
        $courseAverageRating = $totalRatings > 0 ? round((float) $allReviews->avg('rating'), 1) : null;
        $maxRatingScale = max(5, (int) ($ratingQuestion->options->max('score') ?? 5));

        return view('admin.courses.show', compact(
            'course',
            'ratingQuestion',
            'topOption',
            'totalRatings',
            'totalTopRecommendations',
            'courseAverageRating',
            'maxRatingScale',
        ));
    }

    public function edit(Course $course): View
    {
        Gate::authorize('update', $course);

        return view('admin.courses.edit', compact('course'));
    }

    public function update(UpdateCourseRequest $request, Course $course): RedirectResponse
    {
        $thumbnailUrl = $course->thumbnail_url;

        if ($request->hasFile('thumbnail')) {
            $course->deleteStoredThumbnail();
            $thumbnailUrl = $request->file('thumbnail')->store('courses', 'public');
        } elseif ($request->filled('thumbnail_url') && $request->validated('thumbnail_url') !== $course->thumbnail_url) {
            $course->deleteStoredThumbnail();
            $thumbnailUrl = $request->validated('thumbnail_url');
        }

        $course->update([
            'title' => $request->validated('title'),
            'description' => $request->validated('description'),
            'thumbnail_url' => $thumbnailUrl,
            'is_published' => $request->has('is_published')
                ? $request->boolean('is_published')
                : $course->is_published,
        ]);

        return redirect()
            ->route('admin.courses.index')
            ->with('success', 'Kursus berhasil diperbarui.');
    }

    public function destroy(Course $course): RedirectResponse
    {
        Gate::authorize('delete', $course);

        // Materi yang sudah di-soft-delete tidak dihitung (relasi otomatis mengabaikannya).
        $activeMaterials = $course->materials()->count();

        if ($activeMaterials > 0) {
            return redirect()
                ->back()
                ->with('error', "Kursus tidak dapat dihapus karena masih memiliki {$activeMaterials} materi aktif. Pindahkan atau hapus materinya terlebih dahulu.");
        }

        // Soft delete: thumbnail dipertahankan.
        $course->delete();

        return redirect()
            ->route('admin.courses.index')
            ->with('success', 'Kursus berhasil dihapus.');
    }
}
