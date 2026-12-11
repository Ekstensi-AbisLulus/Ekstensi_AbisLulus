@extends('layouts.panel')

@section('title', $event->title)
@section('page-title', 'Manajemen Kegiatan · Detail Kegiatan')

@section('content')
    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
        <div>
            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                <span class="badge {{ $event->status->badgeClass() }}" dusk="event-status-badge">{{ $event->status->label() }}</span>
                @if ($event->hasEnded())
                    <span class="badge text-bg-dark" dusk="event-ended-badge">Sudah berakhir</span>
                @endif
                <span class="text-secondary small">
                    Dibuat {{ $event->created_at?->locale('id')->translatedFormat('d M Y, H:i') }} oleh <strong>{{ $event->admin?->name ?? 'Admin' }}</strong>
                </span>
            </div>
            <h2 class="h4 fw-bold mb-0">{{ $event->title }}</h2>
        </div>

        <div class="d-flex flex-wrap gap-2 align-self-start align-self-md-center">
            @can('update', $event)
                <a href="{{ route('admin.events.edit', $event) }}" class="btn btn-primary" dusk="event-edit-button">
                    <i class="bi bi-pencil me-1" aria-hidden="true"></i>Ubah Kegiatan
                </a>
            @endcan
            @can('delete', $event)
                <button type="button" class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#deleteEventModal" dusk="event-delete-button">
                    <i class="bi bi-trash me-1" aria-hidden="true"></i>Hapus Kegiatan
                </button>
            @endcan
            <a href="{{ route('admin.events.participants', $event) }}" class="btn btn-outline-primary" dusk="event-participants-button">
                <i class="bi bi-people me-1" aria-hidden="true"></i>Lihat Peserta
            </a>
            <a href="{{ route('admin.events.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Kembali ke Daftar
            </a>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-12 col-xl-8">
            <div class="card p-3 p-md-4 mb-4">
                <h3 class="h6 fw-bold mb-3">Deskripsi Kegiatan</h3>
                <div style="white-space: pre-line;">{{ $event->description }}</div>
            </div>

            <div class="card p-3 p-md-4">
                <h3 class="h6 fw-bold mb-3">Informasi Kegiatan</h3>
                <dl class="row mb-0" dusk="event-detail-list">
                    <dt class="col-sm-4 text-secondary fw-medium">Kategori</dt>
                    <dd class="col-sm-8">{{ $event->category?->label() ?? '-' }}</dd>

                    <dt class="col-sm-4 text-secondary fw-medium">Waktu Mulai</dt>
                    <dd class="col-sm-8">{{ $event->start_at->locale('id')->translatedFormat('l, d F Y, H:i') }} WIB</dd>

                    <dt class="col-sm-4 text-secondary fw-medium">Waktu Selesai</dt>
                    <dd class="col-sm-8">{{ $event->end_at->locale('id')->translatedFormat('l, d F Y, H:i') }} WIB</dd>

                    <dt class="col-sm-4 text-secondary fw-medium">Batas Pendaftaran</dt>
                    <dd class="col-sm-8" dusk="event-registration-closes">
                        @if ($event->registration_closes_at)
                            {{ $event->registration_closes_at->locale('id')->translatedFormat('l, d F Y, H:i') }} WIB
                        @else
                            Sampai kegiatan dimulai
                        @endif
                    </dd>

                    <dt class="col-sm-4 text-secondary fw-medium">Platform</dt>
                    <dd class="col-sm-8">{{ $event->platform->label() }}</dd>

                    <dt class="col-sm-4 text-secondary fw-medium">Link Meeting</dt>
                    <dd class="col-sm-8 text-break">
                        <a href="{{ $event->meeting_url }}" target="_blank" rel="noopener noreferrer" dusk="event-meeting-url">{{ $event->meeting_url }}</a>
                    </dd>

                    <dt class="col-sm-4 text-secondary fw-medium">Kuota</dt>
                    <dd class="col-sm-8" dusk="event-capacity">{{ $event->capacity === null ? 'Tanpa batas' : $event->capacity.' peserta' }}</dd>

                    <dt class="col-sm-4 text-secondary fw-medium">Pendaftar Aktif</dt>
                    <dd class="col-sm-8" dusk="event-active-registrations">{{ $event->active_registrations_count }} peserta</dd>

                    <dt class="col-sm-4 text-secondary fw-medium">Sisa Kursi</dt>
                    <dd class="col-sm-8 mb-0" dusk="event-remaining-seats">{{ $remainingSeats === null ? 'Tanpa batas' : $remainingSeats.' kursi' }}</dd>
                </dl>
            </div>
        </div>

        <div class="col-12 col-xl-4">
            <div class="card p-3 p-md-4">
                <h3 class="h6 fw-bold mb-3">Sampul Kegiatan</h3>
                @if ($event->thumbnailSrc())
                    <img src="{{ $event->thumbnailSrc() }}" alt="Sampul {{ $event->title }}" class="img-fluid rounded border">
                @else
                    <div class="rounded bg-light border p-4 text-center text-secondary">
                        <i class="bi bi-image fs-2 d-block mb-1" aria-hidden="true"></i>
                        <span class="small">Tidak ada sampul</span>
                    </div>
                @endif
            </div>
        </div>
    </div>

    @can('delete', $event)
        @include('admin.events._delete-modal', ['event' => $event, 'modalId' => 'deleteEventModal'])
    @endcan
@endsection
