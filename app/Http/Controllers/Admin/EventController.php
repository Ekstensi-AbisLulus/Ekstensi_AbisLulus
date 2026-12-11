<?php

namespace App\Http\Controllers\Admin;

use App\Enums\EventCategory;
use App\Enums\EventStatus;
use App\Enums\RegistrationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreEventRequest;
use App\Models\CareerEvent;
use App\Models\EventRegistration;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class EventController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', CareerEvent::class);

        $user = $request->user();
        $search = trim((string) $request->input('search'));
        // Nilai filter yang tidak dikenal diabaikan (sama seperti pencarian kosong).
        $category = EventCategory::tryFrom((string) $request->input('category'));
        $status = EventStatus::tryFrom((string) $request->input('status'));

        $events = CareerEvent::query()
            ->when($user->isSuperAdmin(), fn (Builder $query) => $query->with('admin'))
            ->withCount(['registrations as active_registrations_count' => fn (Builder $query) => $query
                ->where('status', '!=', RegistrationStatus::Cancelled)])
            ->when(! $user->isSuperAdmin(), fn (Builder $query) => $query->where('admin_id', $user->id))
            ->when($search !== '', fn (Builder $query) => $query->where('title', 'like', '%'.$search.'%'))
            ->when($category, fn (Builder $query) => $query->where('category', $category))
            ->when($status, fn (Builder $query) => $query->where('status', $status))
            ->latest('start_at')
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        $isFiltered = $search !== '' || $category !== null || $status !== null;

        return view('admin.events.index', compact('events', 'search', 'category', 'status', 'isFiltered'));
    }

    public function create(): View
    {
        Gate::authorize('create', CareerEvent::class);

        return view('admin.events.create');
    }

    public function store(StoreEventRequest $request): RedirectResponse
    {
        $thumbnailUrl = $request->hasFile('thumbnail')
            ? $request->file('thumbnail')->store('events', 'public')
            : $request->validated('thumbnail_url');

        // admin_id selalu dari pengguna login, tidak pernah dari input form.
        CareerEvent::create([
            'admin_id' => $request->user()->id,
            'title' => $request->validated('title'),
            'description' => $request->validated('description'),
            'category' => $request->validated('category'),
            'thumbnail_url' => $thumbnailUrl,
            'start_at' => $request->validated('start_at'),
            'end_at' => $request->validated('end_at'),
            'registration_closes_at' => $request->validated('registration_closes_at'),
            'platform' => $request->validated('platform'),
            'meeting_url' => $request->validated('meeting_url'),
            'capacity' => $request->validated('capacity'),
            'status' => $request->validated('status'),
        ]);

        return redirect()
            ->route('admin.events.index')
            ->with('success', 'Kegiatan berhasil ditambahkan.');
    }

    public function show(CareerEvent $event): View
    {
        Gate::authorize('view', $event);

        $event->load('admin')->loadCount(['registrations as active_registrations_count' => fn (Builder $query) => $query
            ->where('status', '!=', RegistrationStatus::Cancelled)]);

        $remainingSeats = $event->capacity === null
            ? null
            : max(0, $event->capacity - $event->active_registrations_count);

        return view('admin.events.show', compact('event', 'remainingSeats'));
    }

    public function edit(CareerEvent $event): View
    {
        // TODO: placeholder — ganti saat mengerjakan PBI-18–21
        return $this->panelPlaceholder('Manajemen Kegiatan · Ubah', 'PBI-18–21');
    }

    public function update(CareerEvent $event): RedirectResponse
    {
        // TODO: placeholder — ganti saat mengerjakan PBI-18–21
        return $this->notAvailable('PBI-18–21');
    }

    public function destroy(CareerEvent $event): RedirectResponse
    {
        // TODO: placeholder — ganti saat mengerjakan PBI-18–21
        return $this->notAvailable('PBI-18–21');
    }

    public function participants(Request $request, CareerEvent $event): View
    {
        // Data peserta hanya untuk pemilik kegiatan atau super admin.
        Gate::authorize('view', $event);

        $search = trim((string) $request->input('search'));
        $status = RegistrationStatus::tryFrom((string) $request->input('status'));

        $registrations = $event->registrations()
            ->with('user')
            ->when($search !== '', fn (Builder $query) => $query
                ->whereHas('user', fn (Builder $query) => $query->where('name', 'like', '%'.$search.'%')))
            ->when($status, fn (Builder $query) => $query->where('status', $status))
            ->latest('registered_at')
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        // attendanceStatus() membaca relasi event; isi manual agar tidak query per baris.
        $registrations->each(fn (EventRegistration $registration) => $registration->setRelation('event', $event));

        $activeCount = $event->registrations()->where('status', '!=', RegistrationStatus::Cancelled)->count();
        $remainingSeats = $event->capacity === null ? null : max(0, $event->capacity - $activeCount);
        $isFiltered = $search !== '' || $status !== null;

        return view('admin.events.participants', compact('event', 'registrations', 'search', 'status', 'activeCount', 'remainingSeats', 'isFiltered'));
    }
}
