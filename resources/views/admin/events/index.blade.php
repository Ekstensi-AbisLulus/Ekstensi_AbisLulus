@extends('layouts.panel')

@section('title', 'Manajemen Kegiatan')
@section('page-title', 'Manajemen Kegiatan')

@section('content')
    @php($isSuperAdmin = auth()->user()->isSuperAdmin())

    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
        <div>
            <h2 class="h5 fw-bold mb-1">Daftar Kegiatan</h2>
            <p class="text-secondary small mb-0">
                Kelola kegiatan karir webinar yang dapat diikuti pengguna.
            </p>
        </div>
        @can('create', App\Models\CareerEvent::class)
            <a href="{{ route('admin.events.create') }}" class="btn btn-primary align-self-start align-self-md-center" dusk="event-create-button">
                <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Tambah Kegiatan
            </a>
        @endcan
    </div>

    <div class="card p-3 p-md-4 mb-4">
        <form method="GET" action="{{ route('admin.events.index') }}" class="row g-2 align-items-end" dusk="event-filter-form">
            <div class="col-12 col-lg-5">
                <label for="search" class="form-label fw-medium mb-1">Cari Judul Kegiatan</label>
                <div class="input-group">
                    <span class="input-group-text bg-white"><i class="bi bi-search text-secondary" aria-hidden="true"></i></span>
                    <input type="search" id="search" name="search" value="{{ $search }}" placeholder="Ketik judul kegiatan..." class="form-control" dusk="event-search-input">
                </div>
            </div>
            <div class="col-6 col-lg-2">
                <label for="category" class="form-label fw-medium mb-1">Kategori</label>
                <select id="category" name="category" class="form-select" dusk="event-category-filter">
                    <option value="">Semua</option>
                    @foreach (App\Enums\EventCategory::cases() as $option)
                        <option value="{{ $option->value }}" @selected($category === $option)>{{ $option->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-lg-2">
                <label for="status" class="form-label fw-medium mb-1">Status</label>
                <select id="status" name="status" class="form-select" dusk="event-status-filter">
                    <option value="">Semua</option>
                    @foreach (App\Enums\EventStatus::cases() as $option)
                        <option value="{{ $option->value }}" @selected($status === $option)>{{ $option->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-lg-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary flex-grow-1" dusk="event-filter-submit">Cari</button>
                @if ($isFiltered)
                    <a href="{{ route('admin.events.index') }}" class="btn btn-outline-secondary" dusk="event-filter-reset">Reset</a>
                @endif
            </div>
        </form>
    </div>

    <div class="card overflow-hidden">
        @if ($events->isEmpty())
            <div class="p-5 text-center text-secondary" dusk="event-empty-state">
                <i class="bi bi-calendar-event fs-1 d-block mb-2" aria-hidden="true"></i>
                @if ($isFiltered)
                    <h3 class="h6 fw-semibold text-body mb-1">Kegiatan tidak ditemukan</h3>
                    <p class="small mb-0">Tidak ada kegiatan yang cocok dengan pencarian atau filter yang dipilih.</p>
                @else
                    <h3 class="h6 fw-semibold text-body mb-1">Belum ada kegiatan</h3>
                    <p class="small mb-3">Buat kegiatan karir webinar pertama agar pengguna dapat mendaftar.</p>
                    @can('create', App\Models\CareerEvent::class)
                        <a href="{{ route('admin.events.create') }}" class="btn btn-primary">
                            <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Tambah Kegiatan
                        </a>
                    @endcan
                @endif
            </div>
        @else
            <div class="table-responsive">
                <table class="table align-middle mb-0" dusk="events-table">
                    <thead class="table-light">
                        <tr>
                            <th scope="col" class="ps-4" style="width: 112px;">Sampul</th>
                            <th scope="col">Judul</th>
                            <th scope="col">Kategori</th>
                            <th scope="col">Jadwal</th>
                            <th scope="col">Status</th>
                            <th scope="col">Peserta</th>
                            @if ($isSuperAdmin)
                                <th scope="col">Pembuat</th>
                            @endif
                            <th scope="col" class="text-end pe-4">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($events as $event)
                            <tr dusk="event-row-{{ $event->id }}">
                                <td class="ps-4">
                                    @if ($event->thumbnailSrc())
                                        <img src="{{ $event->thumbnailSrc() }}" alt="Sampul {{ $event->title }}" width="88" height="50" class="rounded object-fit-cover border">
                                    @else
                                        <div class="rounded bg-light border d-flex align-items-center justify-content-center text-secondary" style="width: 88px; height: 50px;">
                                            <i class="bi bi-calendar-event fs-5" aria-hidden="true"></i>
                                        </div>
                                    @endif
                                </td>
                                <td class="fw-semibold">
                                    <a href="{{ route('admin.events.show', $event) }}" class="text-decoration-none text-body">{{ $event->title }}</a>
                                </td>
                                <td>{{ $event->category?->label() ?? '-' }}</td>
                                <td class="small text-nowrap">@include('partials.event-schedule', ['event' => $event])</td>
                                <td>
                                    <span class="badge {{ $event->status->badgeClass() }}">{{ $event->status->label() }}</span>
                                    @if ($event->hasEnded())
                                        <span class="badge text-bg-dark mt-1" dusk="event-ended-badge-{{ $event->id }}">Sudah berakhir</span>
                                    @endif
                                </td>
                                <td class="text-nowrap" dusk="event-participants-count-{{ $event->id }}">
                                    @if ($event->capacity === null)
                                        {{ $event->active_registrations_count }} / tanpa batas
                                    @else
                                        {{ $event->active_registrations_count }}/{{ $event->capacity }}
                                    @endif
                                </td>
                                @if ($isSuperAdmin)
                                    <td>{{ $event->admin?->name ?? 'Admin' }}</td>
                                @endif
                                <td class="text-end pe-4">
                                    <div class="d-inline-flex align-items-center gap-1">
                                        <a href="{{ route('admin.events.show', $event) }}" class="btn-icon btn-icon-view" title="Lihat Detail" aria-label="Lihat {{ $event->title }}" dusk="event-view-{{ $event->id }}">
                                            <i class="bi bi-eye" aria-hidden="true"></i>
                                        </a>
                                        @can('update', $event)
                                            <a href="{{ route('admin.events.edit', $event) }}" class="btn-icon btn-icon-edit" title="Ubah Kegiatan" aria-label="Ubah {{ $event->title }}" dusk="event-edit-{{ $event->id }}">
                                                <i class="bi bi-pencil" aria-hidden="true"></i>
                                            </a>
                                        @endcan
                                        @can('delete', $event)
                                            <button
                                                type="button"
                                                class="btn-icon btn-icon-delete" dusk="event-delete-{{ $event->id }}"
                                                title="Hapus Kegiatan"
                                                aria-label="Hapus {{ $event->title }}"
                                                data-bs-toggle="modal"
                                                data-bs-target="#deleteEventModal-{{ $event->id }}"
                                            >
                                                <i class="bi bi-trash" aria-hidden="true"></i>
                                            </button>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @foreach ($events as $event)
                @can('delete', $event)
                    @include('admin.events._delete-modal', ['event' => $event, 'modalId' => 'deleteEventModal-'.$event->id])
                @endcan
            @endforeach

            @if ($events->hasPages())
                <div class="p-3 border-top">
                    {{ $events->links() }}
                </div>
            @endif
        @endif
    </div>
@endsection
