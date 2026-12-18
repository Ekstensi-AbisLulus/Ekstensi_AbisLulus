<?php

namespace App\Http\Controllers;

use App\Enums\EventCategory;
use App\Enums\EventStatus;
use App\Enums\RegistrationStatus;
use App\Models\CareerEvent;
use App\Models\EventRegistration;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Kegiatan karir webinar untuk pengguna (PRD §7 F6, sisi user). Link meeting tidak
 * pernah dikirim ke view ini.
 */
class EventController extends Controller
{
    public const TIME_FILTERS = [
        'week' => 'Minggu ini',
        'month' => 'Bulan ini',
    ];

    public function index(Request $request): View
    {
        $search = trim((string) $request->input('search'));
        $category = EventCategory::tryFrom((string) $request->input('category'));
        $time = array_key_exists((string) $request->input('time'), self::TIME_FILTERS)
            ? (string) $request->input('time')
            : null;

        $until = match ($time) {
            'week' => now()->endOfWeek(Carbon::SUNDAY),
            'month' => now()->endOfMonth(),
            default => null,
        };

        $events = CareerEvent::published()
            ->where('end_at', '>', now())
            ->with('admin.profile')
            ->withCount('activeRegistrations')
            ->when($search !== '', fn (Builder $query) => $query->where('title', 'like', '%'.$search.'%'))
            ->when($category, fn (Builder $query) => $query->where('category', $category))
            ->when($until, fn (Builder $query) => $query->where('start_at', '<=', $until))
            ->orderBy('start_at')
            ->orderBy('id')
            ->paginate(9)
            ->withQueryString();

        $registeredEventIds = $this->registeredEventIds($request, $events->pluck('id')->all());
        $isFiltered = $search !== '' || $category !== null || $time !== null;
        $timeFilters = self::TIME_FILTERS;

        return view('events.index', compact('events', 'search', 'category', 'time', 'timeFilters', 'isFiltered', 'registeredEventIds'));
    }

    public function show(Request $request, CareerEvent $event): View
    {
        // Draf belum boleh dilihat publik; kegiatan terhapus sudah 404 lewat route model binding.
        abort_if($event->status === EventStatus::Draft, 404);

        $event->load('admin.profile')->loadCount('activeRegistrations');

        $user = $request->user();
        $state = $event->registrationState($user);

        // Pendaftaran aktif pengguna (role user) untuk badge, tombol Batalkan, dan Gabung Sesi.
        $registration = $user?->isUser()
            ? $event->registrations()->where('user_id', $user->id)->where('status', RegistrationStatus::Registered)->first()
            : null;
        $joinBlockReason = $registration ? $event->joinBlockReason($registration) : null;

        $otherEvents = CareerEvent::published()
            ->upcoming()
            ->where('admin_id', $event->admin_id)
            ->whereKeyNot($event->id)
            ->with('admin.profile')
            ->withCount('activeRegistrations')
            ->orderBy('start_at')
            ->take(3)
            ->get();

        return view('events.show', compact('event', 'state', 'otherEvents', 'registration', 'joinBlockReason'));
    }

    /**
     * ID kegiatan di halaman ini yang sudah didaftar pengguna login (satu query).
     *
     * @param  list<int>  $eventIds
     * @return list<int>
     */
    private function registeredEventIds(Request $request, array $eventIds): array
    {
        $user = $request->user();

        if ($user === null || $eventIds === []) {
            return [];
        }

        return EventRegistration::query()
            ->where('user_id', $user->id)
            ->whereIn('event_id', $eventIds)
            ->where('status', '!=', RegistrationStatus::Cancelled)
            ->pluck('event_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }
}
