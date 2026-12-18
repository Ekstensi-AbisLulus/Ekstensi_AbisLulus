<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\CareerEvent;
use App\Models\Testimonial;
use App\Models\User;
use App\Support\PlatformStats;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', User::class);

        $stats = PlatformStats::summary();

        $recentUsers = User::query()
            ->where('role', UserRole::User)
            ->with('profile')
            ->latest('created_at')
            ->latest('id')
            ->limit(5)
            ->get(['id', 'name', 'email', 'created_at']);

        $upcomingEvents = CareerEvent::query()
            ->published()
            ->upcoming()
            ->orderBy('start_at')
            ->orderBy('id')
            ->limit(5)
            ->get(['id', 'title', 'start_at', 'platform']);

        $pendingTestimonialsCount = Schema::hasColumn('testimonials', 'status')
            ? Testimonial::query()->where('status', 'pending')->count()
            : null;

        return view('super-admin.dashboard', [
            'stats' => $stats,
            'recentUsers' => $recentUsers,
            'upcomingEvents' => $upcomingEvents,
            'pendingTestimonialsCount' => $pendingTestimonialsCount,
        ]);
    }
}
