<?php

namespace App\Http\Controllers;

use App\Models\EventRegistration;
use App\Models\MaterialProgress;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Riwayat aktivitas user (E-Learning & Kegiatan) dengan pencarian judul.
 * Data selalu dibatasi ke user yang login. Konten yang sudah di-soft-delete admin
 * tetap tampil (relasi withTrashed) dengan label "Konten sudah dihapus".
 */
class ProfileHistoryController extends Controller
{
    private const PER_PAGE = 10;

    public function learning(Request $request): View
    {
        $user = $request->user()->load('profile');
        $search = trim((string) $request->query('q', ''));
        $like = '%'.$this->escapeLike($search).'%';

        // Satu baris per materi yang pernah ditonton (material_progress), terbaru dibuka di atas.
        $progress = MaterialProgress::query()
            ->with([
                'material.courseWithTrashed',
                'material.quizzesWithTrashed' => fn ($query) => $query->select(['id', 'material_id', 'title', 'deleted_at']),
            ])
            ->where('user_id', $user->id)
            ->when($search !== '', fn (Builder $query) => $query->whereHas('material', fn (Builder $material) => $material
                ->where('title', 'like', $like)
                ->orWhereHas('courseWithTrashed', fn (Builder $course) => $course->where('title', 'like', $like))
                ->orWhereHas('quizzesWithTrashed', fn (Builder $quiz) => $quiz->where('title', 'like', $like))))
            ->orderByDesc('last_seen_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $latestAttempts = $this->latestAttemptsPerMaterial($user, $progress->getCollection());

        // Kelompokkan per kursus (urutan grup mengikuti materi yang paling baru dibuka).
        $groups = $progress->getCollection()->groupBy(fn (MaterialProgress $item) => (string) ($item->material?->course_id ?? 'none'));

        $summary = $this->summary($user);

        return view('profile.history.learning', compact('user', 'progress', 'groups', 'latestAttempts', 'search', 'summary'));
    }

    public function events(Request $request): View
    {
        $user = $request->user()->load('profile');
        $search = trim((string) $request->query('q', ''));

        $registrations = EventRegistration::query()
            ->with('event')
            ->where('user_id', $user->id)
            ->when($search !== '', fn (Builder $query) => $query->whereHas('event', fn (Builder $event) => $event
                ->where('title', 'like', '%'.$this->escapeLike($search).'%')))
            ->orderByDesc('registered_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $summary = $this->summary($user);

        return view('profile.history.events', compact('user', 'registrations', 'search', 'summary'));
    }

    /**
     * Attempt kuis selesai terakhir per materi untuk baris di halaman ini — satu query.
     *
     * @param  Collection<int, MaterialProgress>  $items
     * @return array<int, QuizAttempt> material_id => attempt terakhir
     */
    private function latestAttemptsPerMaterial(User $user, Collection $items): array
    {
        $quizToMaterial = $items
            ->flatMap(fn (MaterialProgress $item) => $item->material?->quizzesWithTrashed ?? [])
            ->mapWithKeys(fn ($quiz) => [$quiz->id => $quiz->material_id]);

        if ($quizToMaterial->isEmpty()) {
            return [];
        }

        $latest = [];

        QuizAttempt::query()
            ->where('user_id', $user->id)
            ->whereIn('quiz_id', $quizToMaterial->keys())
            ->whereNotNull('completed_at')
            ->orderByDesc('completed_at')
            ->orderByDesc('id')
            ->get(['id', 'quiz_id', 'score', 'completed_at'])
            ->each(function (QuizAttempt $attempt) use ($quizToMaterial, &$latest): void {
                $latest[$quizToMaterial[$attempt->quiz_id]] ??= $attempt;
            });

        return $latest;
    }

    /**
     * Ringkasan di atas halaman riwayat (4 query agregat, termasuk konten yang sudah dihapus).
     *
     * @return array{materials_completed: int, quizzes_done: int, average_score: ?float, events_attended: int}
     */
    private function summary(User $user): array
    {
        $attempts = QuizAttempt::query()->where('user_id', $user->id)->whereNotNull('completed_at');
        $average = (clone $attempts)->avg('score');

        return [
            'materials_completed' => MaterialProgress::where('user_id', $user->id)->whereNotNull('completed_at')->count(),
            'quizzes_done' => (clone $attempts)->distinct()->count('quiz_id'),
            'average_score' => $average === null ? null : round((float) $average, 1),
            'events_attended' => EventRegistration::where('user_id', $user->id)->attendedFully()->count(),
        ];
    }

    /**
     * Agar "%" dan "_" yang diketik user dicari sebagai teks biasa.
     */
    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
