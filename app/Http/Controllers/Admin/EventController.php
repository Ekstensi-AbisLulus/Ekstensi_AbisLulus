<?php

namespace App\Http\Controllers\Admin;

use App\Enums\EventCategory;
use App\Enums\EventStatus;
use App\Enums\RegistrationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreEventRequest;
use App\Http\Requests\Admin\UpdateEventRequest;
use App\Models\CareerEvent;
use App\Models\EventRegistration;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;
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
        Gate::authorize('update', $event);

        $activeCount = $event->activeRegistrations()->count();

        return view('admin.events.edit', compact('event', 'activeCount'));
    }

    public function update(UpdateEventRequest $request, CareerEvent $event): RedirectResponse
    {
        $newThumbnailPath = $request->hasFile('thumbnail')
            ? $request->file('thumbnail')->store('events', 'public')
            : null;

        $thumbnailUrl = $event->thumbnail_url;
        if ($newThumbnailPath !== null) {
            $thumbnailUrl = $newThumbnailPath;
        } elseif ($request->filled('thumbnail_url') && $request->validated('thumbnail_url') !== $event->thumbnail_url) {
            $thumbnailUrl = $request->validated('thumbnail_url');
        }

        $status = EventStatus::from($request->validated('status'));
        $capacity = $request->validated('capacity');

        try {
            DB::transaction(function () use ($request, $event, $status, $capacity, $thumbnailUrl): void {
                // Kunci baris kegiatan agar pendaftaran yang masuk bersamaan menunggu,
                // lalu hitung ulang pendaftar aktif sebelum menyimpan.
                $locked = CareerEvent::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
                $active = $locked->activeRegistrations()->count();

                $errors = [];
                if ($capacity !== null && (int) $capacity < $active) {
                    $errors['capacity'] = UpdateEventRequest::capacityMessage($active);
                }
                if ($status === EventStatus::Draft && $locked->status !== EventStatus::Draft && $active > 0) {
                    $errors['status'] = UpdateEventRequest::draftMessage($active);
                }
                if ($errors !== []) {
                    throw ValidationException::withMessages($errors);
                }

                // admin_id tidak ikut diperbarui.
                $locked->update([
                    'title' => $request->validated('title'),
                    'description' => $request->validated('description'),
                    'category' => $request->validated('category'),
                    'thumbnail_url' => $thumbnailUrl,
                    'start_at' => $request->validated('start_at'),
                    'end_at' => $request->validated('end_at'),
                    'registration_closes_at' => $request->validated('registration_closes_at'),
                    'platform' => $request->validated('platform'),
                    'meeting_url' => $request->validated('meeting_url'),
                    'capacity' => $capacity,
                    'status' => $status,
                ]);
            });
        } catch (Throwable $exception) {
            // Update gagal: buang file baru, sampul lama tetap dipakai.
            if ($newThumbnailPath !== null) {
                Storage::disk('public')->delete($newThumbnailPath);
            }

            throw $exception;
        }

        // Hapus file sampul lama hanya setelah perubahan tersimpan. $event masih memegang path lama.
        if ($thumbnailUrl !== $event->thumbnail_url) {
            $event->deleteStoredThumbnail();
        }

        return redirect()
            ->route('admin.events.show', $event)
            ->with('success', 'Kegiatan berhasil diperbarui.');
    }

    public function destroy(CareerEvent $event): RedirectResponse
    {
        Gate::authorize('delete', $event);

        // Kunci baris kegiatan agar pendaftaran yang masuk bersamaan tidak lolos dari pengecekan.
        $blockedBy = DB::transaction(function () use ($event): ?int {
            $locked = CareerEvent::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
            $active = $locked->activeRegistrations()->count();

            if (! $locked->isDeletable($active)) {
                return $active;
            }

            // Soft delete: pendaftaran dan file sampul tetap ada untuk riwayat peserta.
            $locked->delete();

            return null;
        });

        if ($blockedBy !== null) {
            return redirect()
                ->back()
                ->with('error', "Kegiatan masih memiliki {$blockedBy} pendaftar. Ubah statusnya menjadi Dibatalkan terlebih dahulu.");
        }

        return redirect()
            ->route('admin.events.index')
            ->with('success', 'Kegiatan berhasil dihapus.');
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
