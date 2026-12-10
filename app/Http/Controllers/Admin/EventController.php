<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreEventRequest;
use App\Models\CareerEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class EventController extends Controller
{
    public function index(): View
    {
        // TODO: placeholder — ganti saat mengerjakan PBI-18–21
        return $this->panelPlaceholder('Manajemen Kegiatan', 'PBI-18–21');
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
        // TODO: placeholder — ganti saat mengerjakan PBI-18–21
        return $this->panelPlaceholder('Manajemen Kegiatan · Detail', 'PBI-18–21');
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

    public function participants(CareerEvent $event): View
    {
        // TODO: placeholder — ganti saat mengerjakan PBI-19
        return $this->panelPlaceholder('Peserta Kegiatan', 'PBI-19');
    }
}
