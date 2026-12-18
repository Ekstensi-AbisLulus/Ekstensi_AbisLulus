<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RegistrationStatus;
use App\Http\Controllers\Controller;
use App\Support\PlatformStats;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $user->loadMissing('profile')->loadCount(['courses', 'materials', 'quizzes', 'events']);

        $stats = PlatformStats::summary();

        $ownStats = [
            'courses' => (int) $user->courses_count,
            'materials' => (int) $user->materials_count,
            'quizzes' => (int) $user->quizzes_count,
            'events' => (int) $user->events_count,
        ];

        $hasOwnContent = array_sum($ownStats) > 0;

        $profile = $user->profile;
        $organizationName = $user->isAdmin()
            ? $profile?->organization_name
            : ($profile?->organization_name ?: $profile?->institution);
        $profileIncomplete = blank($profile?->phone) || blank($organizationName);

        $upcomingOwnEvents = $user->events()
            ->published()
            ->upcoming()
            ->withCount([
                'registrations as active_registrations_count' => fn (Builder $query) => $query
                    ->where('status', '!=', RegistrationStatus::Cancelled->value),
            ])
            ->orderBy('start_at')
            ->orderBy('id')
            ->limit(5)
            ->get(['id', 'title', 'start_at', 'platform']);

        return view('admin.dashboard', [
            'stats' => $stats,
            'ownStats' => $ownStats,
            'hasOwnContent' => $hasOwnContent,
            'profileIncomplete' => $profileIncomplete,
            'upcomingOwnEvents' => $upcomingOwnEvents,
        ]);
    }
}
