<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EnsureMandatoryRatingCompleted;
use App\Models\Course;
use App\Models\LearningMaterial;
use App\Models\MaterialProgress;
use App\Models\RatingQuestion;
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
            'reviews' => fn ($query) => $query->with(['user', 'ratingOption'])->latest('id'),
        ]);

        ['previous' => $previous, 'next' => $next] = $material->courseNeighbors();

        // Status tombol kuis & progres video untuk pengguna (role user): terkunci sampai video selesai + nilai terakhir.
        $quiz = $material->quizzes->first();
        $user = $request->user();
        $quizLocked = false;
        $lastAttempt = null;
        $materialProgress = null;

        if ($user?->isUser()) {
            $materialProgress = MaterialProgress::query()
                ->where('user_id', $user->id)
                ->where('material_id', $material->id)
                ->first();

            if ($materialProgress !== null) {
                $materialProgress->setRelation('material', $material);
            }

            // Catat waktu mulai sesi tonton untuk validasi anti-skip di sisi server (A1).
            $watchStartedKey = MaterialProgressController::watchStartedSessionKey($material->id);
            if (! $materialProgress?->isCompleted()) {
                $request->session()->put($watchStartedKey, now()->timestamp);
            }

            if ($quiz) {
                $quizLocked = ! ($materialProgress?->isCompleted() ?? false);
                $lastAttempt = $quiz->attempts()
                    ->where('user_id', $user->id)
                    ->whereNotNull('completed_at')
                    ->latest('completed_at')
                    ->latest('id')
                    ->first();
            }
        }

        $ratingQuestion = RatingQuestion::activeConfig();
        $userReview = $user?->isUser()
            ? $material->reviews->firstWhere('user_id', $user->id)
            : null;
        $ratingEligibility = $user?->isUser()
            ? $user->ratingEligibility($material, $ratingQuestion)
            : null;

        if ($user?->isUser() && ($ratingEligibility['eligible'] ?? false) && $userReview === null) {
            $existingPending = $request->session()->get(EnsureMandatoryRatingCompleted::SESSION_KEY);
            $attemptId = is_array($existingPending) && (int) ($existingPending['material_id'] ?? 0) === $material->id
                ? ($existingPending['attempt_id'] ?? null)
                : null;

            $request->session()->put(EnsureMandatoryRatingCompleted::SESSION_KEY, [
                'material_id' => $material->id,
                'attempt_id' => $attemptId,
            ]);
        }

        return view('materials.show', compact(
            'material',
            'previous',
            'next',
            'quiz',
            'quizLocked',
            'lastAttempt',
            'materialProgress',
            'ratingQuestion',
            'userReview',
            'ratingEligibility',
        ));
    }
}
