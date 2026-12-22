@extends('layouts.app')

@section('title', 'Aktivitas Kegiatan')

@section('content')
    <div class="container py-4 py-lg-5">
        <div class="row g-4">
            @include('profile.partials.history-sidebar')

            <section class="col-lg-8 col-xl-9">
                <div class="card profile-card user-history border-0 shadow-sm rounded-4">
                    <div class="card-body p-4">
                        <div class="d-flex align-items-center gap-3 mb-4">
                            <span class="history-stat-icon bg-info-subtle text-info-emphasis" aria-hidden="true"><i class="bi bi-calendar-event"></i></span>
                            <div>
                                <h1 class="h5 fw-semibold mb-1">Aktivitas Kegiatan</h1>
                                <p class="text-secondary small mb-0">Riwayat pendaftaran dan kehadiran career event-mu.</p>
                            </div>
                        </div>

                        @include('profile.history._summary')

                        {{-- Pencarian berdasarkan judul kegiatan --}}
                        <form method="GET" action="{{ route('profile.history.events') }}" class="d-flex flex-wrap gap-2 mb-3" role="search">
                            <div class="input-group history-search">
                                <span class="input-group-text bg-white"><i class="bi bi-search" aria-hidden="true"></i></span>
                                <input type="search" name="q" dusk="history-search-input" value="{{ $search }}" class="form-control border-start-0"
                                    placeholder="Cari judul kegiatan…" aria-label="Cari judul kegiatan" maxlength="100">
                            </div>
                            <button type="submit" class="btn btn-primary" dusk="history-search-submit">Cari</button>
                            @if ($search !== '')
                                <a href="{{ route('profile.history.events') }}" class="btn btn-light" dusk="history-search-reset">Reset</a>
                            @endif
                        </form>

                        @if ($registrations->isEmpty())
                            <div class="text-center text-secondary py-5 history-empty" dusk="history-empty">
                                @if ($search !== '')
                                    <i class="bi bi-inbox d-block mb-2" aria-hidden="true"></i>
                                    <p class="fw-semibold text-body mb-1">Belum ada riwayat aktivitas</p>
                                    <p class="small mb-0">Tidak ada kegiatan dengan judul “{{ $search }}”.</p>
                                @else
                                    <i class="bi bi-calendar2-x d-block mb-2" aria-hidden="true"></i>
                                    <p class="fw-semibold text-body mb-1">Belum ada riwayat aktivitas</p>
                                    <p class="small mb-3">Kegiatan yang kamu daftarkan akan muncul di sini.</p>
                                    @if (Route::has('events.index'))
                                        <a href="{{ route('events.index') }}" class="btn btn-primary" dusk="explore-button">Jelajahi Kegiatan</a>
                                    @endif
                                @endif
                            </div>
                        @else
                            <div class="history-table-wrap">
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0 history-table" dusk="history-table">
                                    <thead>
                                        <tr>
                                            <th scope="col">Sampul</th>
                                            <th scope="col">Judul kegiatan</th>
                                            <th scope="col">Kategori</th>
                                            <th scope="col">Jadwal</th>
                                            <th scope="col">Pendaftaran</th>
                                            <th scope="col">Kehadiran</th>
                                            <th scope="col" class="text-center">Tautan</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($registrations as $registration)
                                            @php
                                                $event = $registration->event;
                                                $status = $registration->status;
                                                $statusClass = match ($status?->value) {
                                                    'registered' => 'text-bg-primary',
                                                    'attended' => 'text-bg-success',
                                                    'cancelled' => 'text-bg-secondary',
                                                    'absent' => 'text-bg-danger',
                                                    default => 'text-bg-light',
                                                };
                                                $attendance = $registration->attendanceStatus();
                                                $canOpenMeeting = $event
                                                    && ! $event->trashed()
                                                    && $status === \App\Enums\RegistrationStatus::Registered
                                                    && $event->end_at->isFuture()
                                                    && ! in_array($event->status, [\App\Enums\EventStatus::Completed, \App\Enums\EventStatus::Cancelled], true);
                                            @endphp
                                            <tr dusk="registration-row-{{ $registration->id }}">
                                                <td>@include('admin.history.partials.thumb', ['url' => $event?->thumbnail_url, 'alt' => $event ? 'Sampul '.$event->title : ''])</td>
                                                <td class="fw-medium" style="min-width: 200px">
                                                    @if ($event && ! $event->trashed() && $event->status !== \App\Enums\EventStatus::Draft)
                                                        <a href="{{ route('events.show', $event) }}" class="text-decoration-none text-body" dusk="event-title-link">{{ $event->title }}</a>
                                                    @else
                                                        {{ $event?->title ?? 'Kegiatan tidak tersedia' }}
                                                    @endif
                                                    @if ($event?->trashed())
                                                        @include('profile.history._deleted-badge')
                                                    @endif
                                                </td>
                                                <td>
                                                    @if ($event?->category)
                                                        <span class="badge rounded-pill bg-light text-secondary border fw-normal">{{ $event->category->label() }}</span>
                                                    @else
                                                        <span class="text-secondary">—</span>
                                                    @endif
                                                </td>
                                                <td class="text-nowrap small">
                                                    @if ($event)
                                                        {{ $event->start_at->locale('id')->translatedFormat('d F Y, H:i') }}–{{ $event->end_at->locale('id')->translatedFormat('H:i') }}
                                                    @else
                                                        <span class="text-secondary">—</span>
                                                    @endif
                                                </td>
                                                <td><span class="badge {{ $statusClass }}" dusk="registration-status">{{ $status?->label() ?? '—' }}</span></td>
                                                <td><span class="badge {{ $attendance->badgeClass() }}" dusk="attendance-status">{{ $attendance->label() }}</span></td>
                                                <td class="text-center">
                                                    @if ($canOpenMeeting)
                                                        {{-- Link meeting tidak pernah ditulis ke HTML; server memeriksa jendela waktu lalu mengalihkan. --}}
                                                        <a href="{{ route('events.join', $event) }}" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-primary text-nowrap" dusk="meeting-link"><i class="bi bi-camera-video me-1" aria-hidden="true"></i>Gabung Sesi</a>
                                                    @else
                                                        <span class="text-secondary" dusk="no-meeting-link">—</span>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                            </div>

                            @if ($registrations->hasPages())
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-4" dusk="history-pagination">
                                    <p class="small text-secondary mb-0">
                                        Menampilkan {{ $registrations->firstItem() }}–{{ $registrations->lastItem() }} dari {{ $registrations->total() }}
                                    </p>
                                    {{ $registrations->onEachSide(1)->links('partials.pagination') }}
                                </div>
                            @endif
                        @endif
                    </div>
                </div>
            </section>
        </div>
    </div>
@endsection
