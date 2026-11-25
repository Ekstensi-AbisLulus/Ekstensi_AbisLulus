<?php

namespace App\Http\Controllers;

use App\Models\EventRegistration;
use App\Models\QuizAttempt;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Riwayat aktivitas user (E-Learning & Kegiatan) dengan pencarian judul.
 * Data selalu dibatasi ke user yang login.
 */
class ProfileHistoryController extends Controller
{
    private const PER_PAGE = 10;

    public function learning(Request $request): View
    {
        $user = $request->user()->load('profile');
        $search = trim((string) $request->query('q', ''));
        $like = '%'.$this->escapeLike($search).'%';

        $attempts = QuizAttempt::query()
            ->with(['quiz.material'])
            ->where('user_id', $user->id)
            ->whereNotNull('completed_at')
            ->when($search !== '', fn (Builder $query) => $query->whereHas('quiz', fn (Builder $quiz) => $quiz
                ->where('title', 'like', $like)
                ->orWhereHas('material', fn (Builder $material) => $material->where('title', 'like', $like))))
            ->orderByDesc('completed_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('profile.history.learning', compact('user', 'attempts', 'search'));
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

        return view('profile.history.events', compact('user', 'registrations', 'search'));
    }

    /**
     * Agar "%" dan "_" yang diketik user dicari sebagai teks biasa.
     */
    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
