<?php

namespace App\Http\Controllers;

use App\Enums\EventStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Halaman publik Komunitas: admin aktif yang profilnya berjenis Komunitas.
 */
class CommunityController extends Controller
{
    private const PER_PAGE = 9;

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';

        $communities = User::query()
            ->communities()
            ->with('profile')
            ->withCount([
                'materials' => fn (Builder $query) => $query->visible(),
                'events' => fn (Builder $query) => $query->whereIn('status', [EventStatus::Published, EventStatus::Completed]),
            ])
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('name', 'like', $like)
                ->orWhereHas('profile', fn (Builder $profile) => $profile->where('organization_name', 'like', $like))))
            ->orderBy('name')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('communities.index', compact('communities', 'search'));
    }

    public function show(User $user): View
    {
        $user->load('profile');

        abort_unless($user->isCommunity(), 404);

        $courses = $user->courses()
            ->published()
            ->withCount('visibleMaterials')
            ->orderBy('title')
            ->get();

        $events = $user->events()
            ->published()
            ->upcoming()
            ->orderBy('start_at')
            ->get();

        return view('communities.show', ['community' => $user, 'courses' => $courses, 'events' => $events]);
    }
}
