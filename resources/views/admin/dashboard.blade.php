@extends('layouts.panel')

@section('title', 'Dashboard Admin')
@section('page-title', 'Dashboard Admin')

@section('content')
    @php
        $admin = auth()->user();
        $hour = (int) now()->format('H');
        $greeting = $hour < 11 ? 'Selamat pagi' : ($hour < 15 ? 'Selamat siang' : ($hour < 19 ? 'Selamat sore' : 'Selamat malam'));
        $quickActions = [
            ['route' => route('admin.courses.create'), 'icon' => 'collection', 'label' => 'Buat Kursus'],
            ['route' => route('admin.materials.create'), 'icon' => 'play-btn', 'label' => 'Tambah Materi'],
            ['route' => route('admin.quizzes.create'), 'icon' => 'patch-question', 'label' => 'Buat Kuis'],
            ['route' => route('admin.events.create'), 'icon' => 'calendar-plus', 'label' => 'Buat Kegiatan'],
        ];
    @endphp

    <section class="dash-welcome mb-4" dusk="dashboard-welcome">
        <div class="row align-items-center g-3">
            <div class="col-12 col-lg-6">
                <p class="dash-welcome-date mb-1">
                    <i class="bi bi-calendar3 me-1" aria-hidden="true"></i>{{ now()->locale('id')->translatedFormat('l, d F Y') }}
                </p>
                <h2 class="h4 fw-bold text-white mb-1">{{ $greeting }}, {{ $admin?->name }} 👋</h2>
                <p class="dash-welcome-text mb-0">Kelola kursus, materi, kuis, dan kegiatanmu dari satu tempat.</p>
            </div>
            <div class="col-12 col-lg-6">
                <div class="d-flex flex-wrap justify-content-lg-end gap-2">
                    @foreach ($quickActions as $action)
                        <a href="{{ $action['route'] }}" class="btn dash-quick-action">
                            <i class="bi bi-{{ $action['icon'] }} me-1" aria-hidden="true"></i>{{ $action['label'] }}
                        </a>
                    @endforeach
                </div>
            </div>
        </div>
    </section>

    @if ($profileIncomplete)
        <div class="alert alert-warning d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-4" role="status" dusk="incomplete-profile-alert">
            <div class="d-flex align-items-start gap-2">
                <i class="bi bi-exclamation-circle-fill mt-1 flex-shrink-0" aria-hidden="true"></i>
                <div>
                    <div class="fw-semibold">Profil pengelola belum lengkap</div>
                    <div class="small">Lengkapi No. HP dan nama organisasi/komunitas agar identitas pengelola kontenmu jelas bagi pengguna.</div>
                </div>
            </div>
            <a href="{{ route('admin.profile.edit') }}" class="btn btn-outline-secondary btn-panel flex-shrink-0 align-self-start align-self-sm-center" dusk="complete-profile-link">
                Lengkapi Profil
            </a>
        </div>
    @endif

    <section class="mb-4" aria-labelledby="platform-summary-heading">
        <div class="mb-3">
            <h2 class="h5 fw-bold mb-1" id="platform-summary-heading">Ringkasan Platform</h2>
            <p class="panel-muted small mb-0">
                Gambaran umum jumlah akun dan konten yang tersedia di platform AbisLulus.
            </p>
        </div>

        @include('partials.dashboard-stats', ['stats' => $stats, 'detailed' => false])
    </section>

    @php
        $ownCards = [
            [
                'key' => 'courses',
                'icon' => 'collection',
                'color' => 'primary',
                'label' => 'Kursus Saya',
                'value' => $ownStats['courses'],
                'route' => route('admin.courses.index'),
                'link_label' => 'Kelola Kursus',
            ],
            [
                'key' => 'materials',
                'icon' => 'play-btn',
                'color' => 'info',
                'label' => 'Materi E-Learning',
                'value' => $ownStats['materials'],
                'route' => route('admin.materials.index'),
                'link_label' => 'Kelola Materi',
            ],
            [
                'key' => 'quizzes',
                'icon' => 'patch-question',
                'color' => 'warning',
                'label' => 'Kuis',
                'value' => $ownStats['quizzes'],
                'route' => route('admin.quizzes.index'),
                'link_label' => 'Kelola Kuis',
            ],
            [
                'key' => 'events',
                'icon' => 'calendar-event',
                'color' => 'success',
                'label' => 'Kegiatan',
                'value' => $ownStats['events'],
                'route' => route('admin.events.index'),
                'link_label' => 'Kelola Kegiatan',
            ],
        ];
    @endphp

    <section class="mb-4" aria-labelledby="own-content-heading" dusk="own-content-section">
        <div class="mb-3">
            <h2 class="h5 fw-bold mb-1" id="own-content-heading">Konten Saya</h2>
            <p class="panel-muted small mb-0">
                Ringkasan kursus, materi, kuis, dan kegiatan yang kamu kelola.
            </p>
        </div>

        <div class="row g-3">
            @foreach ($ownCards as $card)
                <div class="col-12 col-sm-6 col-xl-3">
                    <div class="panel-card dash-stat dash-stat-{{ $card['color'] }} p-3 p-md-4 h-100 d-flex flex-column" dusk="own-stat-{{ $card['key'] }}">
                        <div class="d-flex align-items-center gap-3 mb-3">
                            <span class="history-stat-icon dash-stat-icon bg-{{ $card['color'] }}-subtle text-{{ $card['color'] }}-emphasis" aria-hidden="true">
                                <i class="bi bi-{{ $card['icon'] }}"></i>
                            </span>
                            <div style="min-width: 0;">
                                <div class="small panel-muted fw-medium">{{ $card['label'] }}</div>
                                <div class="h3 fw-bold mb-0" dusk="own-stat-{{ $card['key'] }}-total">{{ $card['value'] }}</div>
                            </div>
                        </div>

                        <div class="mt-auto pt-3 border-top">
                            <a
                                href="{{ $card['route'] }}"
                                class="link-primary small fw-semibold text-decoration-none d-inline-flex align-items-center gap-1 py-2"
                                dusk="own-stat-{{ $card['key'] }}-link"
                            >
                                <span>{{ $card['link_label'] }}</span>
                                <i class="bi bi-arrow-right" aria-hidden="true"></i>
                            </a>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        @unless ($hasOwnContent)
            <div class="panel-card p-4 mt-3 d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3" dusk="create-first-course-cta">
                <div>
                    <h3 class="h6 fw-bold mb-1">Belum ada konten yang kamu buat</h3>
                    <p class="panel-muted small mb-0">
                        Mulai berbagi materi belajar dengan membuat kursus pertamamu sekarang.
                    </p>
                </div>
                <a href="{{ route('admin.courses.create') }}" class="btn btn-primary btn-panel flex-shrink-0 align-self-start align-self-sm-center" dusk="create-first-course-button">
                    <span>Buat kursus pertama</span>
                </a>
            </div>
        @endunless
    </section>

    <section aria-labelledby="own-upcoming-events-heading">
        <div class="panel-card overflow-hidden" dusk="own-upcoming-events-card">
            <div class="p-3 p-md-4 border-bottom d-flex align-items-center justify-content-between gap-2">
                <div class="d-flex align-items-center gap-3">
                    <span class="history-stat-icon dash-stat-icon bg-success-subtle text-success-emphasis d-none d-sm-inline-flex" aria-hidden="true"><i class="bi bi-calendar-week"></i></span>
                    <div>
                    <h2 class="panel-section-title mb-1" id="own-upcoming-events-heading">Kegiatan Saya Mendatang</h2>
                    <p class="panel-muted small mb-0">Maksimal 5 kegiatan terdekat milikmu yang sudah dipublikasikan.</p>
                    </div>
                </div>
                <a href="{{ route('admin.events.index') }}" class="btn btn-outline-primary btn-sm btn-panel flex-shrink-0" dusk="own-upcoming-events-all-link">
                    Lihat Semua<i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
                </a>
            </div>

            @if ($upcomingOwnEvents->isEmpty())
                <div class="p-4 p-md-5 text-center panel-muted small" dusk="own-upcoming-events-empty">
                    <span class="history-stat-icon dash-stat-icon bg-light text-secondary mx-auto mb-2" aria-hidden="true"><i class="bi bi-calendar-x"></i></span>
                    <div>Belum ada kegiatan mendatang yang kamu jadwalkan.</div>
                </div>
            @else
                <div class="list-group list-group-flush" dusk="own-upcoming-events-list">
                    @foreach ($upcomingOwnEvents as $event)
                        <div class="list-group-item dash-event px-3 px-md-4 py-3 d-flex align-items-center gap-3" dusk="own-upcoming-event-row-{{ $event->id }}">
                            <div class="dash-event-date {{ $event->startsToday() ? 'is-today' : '' }}" aria-hidden="true">
                                <span class="dash-event-day">{{ $event->start_at?->format('d') }}</span>
                                <span class="dash-event-month">{{ $event->start_at?->locale('id')->translatedFormat('M') }}</span>
                            </div>
                            <div class="flex-grow-1" style="min-width: 0;">
                                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                    <span class="fw-semibold text-truncate">{{ $event->title }}</span>
                                    @if ($event->startsToday())
                                        <span class="badge rounded-pill bg-danger-subtle text-danger-emphasis border border-danger-subtle">Hari ini</span>
                                    @elseif ($event->startsTomorrow())
                                        <span class="badge rounded-pill bg-warning-subtle text-warning-emphasis border border-warning-subtle">Besok</span>
                                    @endif
                                </div>
                                <div class="small panel-muted d-flex flex-wrap gap-3">
                                    <span><i class="bi bi-clock me-1" aria-hidden="true"></i>{{ $event->start_at?->format('d M Y, H:i') ?? '-' }}</span>
                                    @if ($event->platform)
                                        <span><i class="bi bi-camera-video me-1" aria-hidden="true"></i>{{ $event->platform->label() }}</span>
                                    @endif
                                    <span><i class="bi bi-people me-1" aria-hidden="true"></i><span dusk="own-upcoming-event-registrants-{{ $event->id }}">{{ $event->active_registrations_count }} pendaftar</span></span>
                                </div>
                            </div>
                            <a
                                href="{{ route('admin.events.show', $event) }}"
                                class="btn btn-outline-primary btn-sm btn-panel flex-shrink-0"
                                dusk="own-upcoming-event-{{ $event->id }}"
                            >
                                Detail
                            </a>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </section>
@endsection
