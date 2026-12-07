<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\LearningMaterial;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MaterialController extends Controller
{
    /**
     * Halaman E-Learning: daftar kursus + "Materi Lainnya" (materi lama tanpa kursus).
     */
    public function index(Request $request): View
    {
        $search = trim((string) ($request->input('search') ?? $request->input('q')));
        $like = '%'.$search.'%';

        $courses = Course::published()
            ->with('admin.profile')
            ->withCount(['materials as videos_count' => fn (Builder $query) => $query->where('is_published', true)])
            ->when($search !== '', fn (Builder $query) => $query->where('title', 'like', $like))
            ->latest('id')
            ->paginate(9)
            ->withQueryString();

        $standaloneMaterials = LearningMaterial::visible()
            ->whereNull('course_id')
            ->with('admin.profile')
            ->withAvg('reviews', 'rating')
            ->withCount('reviews')
            ->when($search !== '', fn (Builder $query) => $query->where('title', 'like', $like))
            ->latest('id')
            ->get();

        return view('materials.index', compact('courses', 'standaloneMaterials', 'search'));
    }

    public function show(Request $request, LearningMaterial $material): View
    {
        $material->load('course');

        abort_unless($material->isVisible(), 404);

        $material->load([
            'admin.profile',
            'quizzes',
            'reviews' => fn ($query) => $query->with('user')->latest('id'),
        ]);

        ['previous' => $previous, 'next' => $next] = $material->courseNeighbors();

        // Status tombol kuis untuk pengguna (role user): terkunci sampai video selesai + nilai terakhir.
        $quiz = $material->quizzes->first();
        $user = $request->user();
        $quizLocked = false;
        $lastAttempt = null;

        if ($quiz && $user?->isUser()) {
            $quizLocked = ! $user->hasCompletedMaterial($material);
            $lastAttempt = $quiz->attempts()
                ->where('user_id', $user->id)
                ->whereNotNull('completed_at')
                ->latest('completed_at')
                ->latest('id')
                ->first();
        }

        return view('materials.show', compact('material', 'previous', 'next', 'quiz', 'quizLocked', 'lastAttempt'));
    }
}
