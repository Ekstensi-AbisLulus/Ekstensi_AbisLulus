@extends('layouts.panel')

@section('title', 'Dashboard Super Admin')
@section('page-title', 'Dashboard Super Admin')

@section('content')
    <div class="mb-4">
        <h2 class="h5 fw-bold mb-1">Ringkasan Platform AbisLulus</h2>
        <p class="panel-muted small mb-0">
            Pantau jumlah pengguna, admin, materi E-Learning, serta jadwal kegiatan karir webinar secara menyeluruh.
        </p>
    </div>

    @include('partials.dashboard-stats', ['stats' => $stats, 'showAdminLink' => true])

    @if ($pendingTestimonialsCount !== null)
        <div class="panel-card p-3 p-md-4 mb-4 d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3" dusk="pending-testimonials-card">
            <div class="d-flex align-items-center gap-3">
                <span class="history-stat-icon bg-primary-subtle text-primary-emphasis" aria-hidden="true">
                    <i class="bi bi-chat-quote"></i>
                </span>
                <div>
                    <div class="fw-semibold">Testimoni Menunggu Kurasi</div>
                    <div class="small panel-muted">
                        Terdapat <strong dusk="pending-testimonials-count">{{ $pendingTestimonialsCount }}</strong> testimoni yang perlu ditinjau.
                    </div>
                </div>
            </div>
            <a href="{{ route('super-admin.testimonials.index') }}" class="btn btn-outline-primary btn-panel align-self-start align-self-sm-center" dusk="pending-testimonials-link">
                Kelola Testimoni
            </a>
        </div>
    @endif

    <div class="row g-4">
        <div class="col-12 col-lg-6">
            <div class="panel-card overflow-hidden h-100" dusk="recent-users-card">
                <div class="p-3 p-md-4 border-bottom">
                    <h3 class="panel-section-title mb-1">5 Pengguna Terbaru</h3>
                    <p class="panel-muted small mb-0">Akun pengguna baru yang terakhir mendaftar di platform.</p>
                </div>

                @if ($recentUsers->isEmpty())
                    <div class="p-4 text-center panel-muted small" dusk="recent-users-empty">
                        Belum ada pengguna yang terdaftar.
                    </div>
                @else
                    <div class="list-group list-group-flush" dusk="recent-users-list">
                        @foreach ($recentUsers as $recentUser)
                            <div class="list-group-item px-3 px-md-4 py-3 d-flex align-items-center justify-content-between gap-3">
                                <div class="d-flex align-items-center gap-3" style="min-width: 0;">
                                    @include('partials.avatar', ['user' => $recentUser, 'class' => 'flex-shrink-0'])
                                    <div class="fw-medium text-truncate">{{ $recentUser->name }}</div>
                                </div>
                                <div class="small panel-muted text-nowrap">
                                    {{ $recentUser->created_at?->format('d M Y') ?? '-' }}
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        <div class="col-12 col-lg-6">
            <div class="panel-card overflow-hidden h-100" dusk="upcoming-events-card">
                <div class="p-3 p-md-4 border-bottom d-flex align-items-center justify-content-between gap-2">
                    <div>
                        <h3 class="panel-section-title mb-1">5 Kegiatan Mendatang Terdekat</h3>
                        <p class="panel-muted small mb-0">Jadwal webinar dan mentoring yang akan segera berlangsung.</p>
                    </div>
                    <a href="{{ route('admin.events.index') }}" class="btn btn-outline-secondary btn-sm btn-panel flex-shrink-0" dusk="upcoming-events-all-link">
                        Lihat Semua
                    </a>
                </div>

                @if ($upcomingEvents->isEmpty())
                    <div class="p-4 text-center panel-muted small" dusk="upcoming-events-empty">
                        Belum ada kegiatan mendatang yang dijadwalkan.
                    </div>
                @else
                    <div class="list-group list-group-flush" dusk="upcoming-events-list">
                        @foreach ($upcomingEvents as $event)
                            <div class="list-group-item px-3 px-md-4 py-3 d-flex align-items-center justify-content-between gap-3">
                                <div style="min-width: 0;">
                                    <div class="fw-medium text-truncate">{{ $event->title }}</div>
                                    <div class="small panel-muted">
                                        {{ $event->start_at?->format('d M Y, H:i') ?? '-' }}
                                        @if ($event->platform)
                                            &middot; {{ $event->platform->label() }}
                                        @endif
                                    </div>
                                </div>
                                <a
                                    href="{{ route('admin.events.show', $event) }}"
                                    class="btn btn-outline-secondary btn-sm btn-panel flex-shrink-0"
                                    dusk="upcoming-event-{{ $event->id }}"
                                >
                                    Detail
                                </a>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>
@endsection
