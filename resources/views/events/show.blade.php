@extends('layouts.app')

@section('title', $event->title)

@section('content')
    @php
        use App\Enums\RegistrationState;

        $organizer = $event->admin;
        $activeCount = (int) $event->active_registrations_count;
        $fillPercent = $event->capacity ? min(100, (int) round($activeCount / $event->capacity * 100)) : 0;
        $statusNotice = match (true) {
            $event->status === App\Enums\EventStatus::Cancelled => ['danger', 'x-circle-fill', 'Kegiatan ini dibatalkan oleh penyelenggara.'],
            $event->status === App\Enums\EventStatus::Completed || $event->end_at->isPast() => ['secondary', 'check-circle-fill', 'Kegiatan ini sudah berakhir.'],
            $event->isOngoing() => ['warning', 'broadcast', 'Kegiatan ini sedang berlangsung.'],
            default => null,
        };
    @endphp

    <section class="course-hero py-4 py-lg-5">
        <div class="container">
            <nav class="mb-4" aria-label="breadcrumb">
                <ol class="breadcrumb small mb-0">
                    <li class="breadcrumb-item">
                        <a href="{{ route('events.index') }}" class="text-decoration-none">
                            <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Kembali ke Daftar Kegiatan
                        </a>
                    </li>
                    <li class="breadcrumb-item active text-truncate" aria-current="page">{{ $event->title }}</li>
                </ol>
            </nav>

            @if ($statusNotice)
                <div class="alert alert-{{ $statusNotice[0] }} d-flex align-items-center gap-2" role="alert" dusk="event-status-notice">
                    <i class="bi bi-{{ $statusNotice[1] }}" aria-hidden="true"></i>
                    <div>{{ $statusNotice[2] }}</div>
                </div>
            @endif

            <div class="row g-4">
                <div class="col-12 col-lg-8">
                    <div class="card course-info-card overflow-hidden mb-4">
                        @include('events._cover', ['event' => $event, 'class' => 'w-100 object-fit-cover', 'style' => 'aspect-ratio: 16 / 9; max-height: 380px;', 'lazy' => false])
                        <div class="p-4">
                            @if ($event->category)
                                <span class="badge rounded-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle mb-2" dusk="event-category">{{ $event->category->label() }}</span>
                            @endif
                            <h1 class="h3 fw-bold mb-2" dusk="event-title">{{ $event->title }}</h1>
                            <div class="small text-secondary mb-0" dusk="event-organizer">
                                <i class="bi bi-person-circle me-1" aria-hidden="true"></i>Diselenggarakan oleh
                                @if ($organizer?->isCommunity())
                                    <a href="{{ route('communities.show', $organizer) }}" class="fw-semibold text-decoration-none" dusk="event-organizer-link">{{ $organizer->displayUploaderName() }}</a>
                                @else
                                    <strong class="text-body">{{ $organizer?->displayUploaderName() ?? 'Tim AbisLulus' }}</strong>
                                @endif
                            </div>
                        </div>
                    </div>

                    <div class="card p-4 mb-4">
                        <h2 class="h6 fw-bold mb-3">Informasi Kegiatan</h2>
                        <dl class="row mb-0 small" dusk="event-info">
                            <dt class="col-sm-4 text-secondary fw-medium">Jadwal</dt>
                            <dd class="col-sm-8" dusk="event-schedule">
                                {{ $event->start_at->locale('id')->translatedFormat('l, d F Y') }},
                                {{ $event->start_at->format('H:i') }}–{{ $event->end_at->isSameDay($event->start_at) ? $event->end_at->format('H:i') : $event->end_at->locale('id')->translatedFormat('d F Y, H:i') }} WIB
                            </dd>

                            <dt class="col-sm-4 text-secondary fw-medium">Platform</dt>
                            <dd class="col-sm-8">{{ $event->platform->label() }} <span class="text-secondary">(link dibagikan kepada peserta terdaftar)</span></dd>

                            <dt class="col-sm-4 text-secondary fw-medium">Batas Pendaftaran</dt>
                            <dd class="col-sm-8" dusk="event-registration-closes">
                                @if ($event->registration_closes_at)
                                    {{ $event->registration_closes_at->locale('id')->translatedFormat('l, d F Y, H:i') }} WIB
                                @else
                                    Sampai kegiatan dimulai
                                @endif
                            </dd>

                            <dt class="col-sm-4 text-secondary fw-medium">Kuota</dt>
                            <dd class="col-sm-8 mb-0" dusk="event-quota">
                                @if ($event->capacity === null)
                                    Kuota tidak terbatas
                                    <span class="text-secondary">· {{ $activeCount }} pendaftar</span>
                                @else
                                    Terisi {{ $activeCount }}/{{ $event->capacity }}
                                    <div class="progress mt-2" role="progressbar" aria-label="Kuota terisi" aria-valuenow="{{ $fillPercent }}" aria-valuemin="0" aria-valuemax="100" style="height: 8px;">
                                        <div class="progress-bar {{ $fillPercent >= 100 ? 'bg-danger' : 'bg-success' }}" style="width: {{ $fillPercent }}%"></div>
                                    </div>
                                @endif
                            </dd>
                        </dl>
                    </div>

                    <div class="card p-4">
                        <h2 class="h6 fw-bold mb-3">Deskripsi</h2>
                        <div class="text-secondary" dusk="event-description">{!! nl2br(e($event->description)) !!}</div>
                    </div>
                </div>

                <div class="col-12 col-lg-4">
                    <div class="card p-4 position-sticky" style="top: 6rem;" dusk="event-action-box">
                        <h2 class="h6 fw-bold mb-3">Pendaftaran</h2>

                        @switch($state)
                            @case(RegistrationState::Guest)
                                <a href="{{ route('login') }}" class="btn btn-primary w-100" dusk="event-login-button">
                                    <i class="bi bi-box-arrow-in-right me-1" aria-hidden="true"></i>{{ $state->label() }}
                                </a>
                                @break

                            @case(RegistrationState::NotAllowed)
                                <div class="alert alert-info small mb-0" dusk="event-not-allowed">
                                    <i class="bi bi-info-circle me-1" aria-hidden="true"></i>{{ $state->label() }}.
                                </div>
                                @break

                            @case(RegistrationState::CanRegister)
                                <form method="POST" action="{{ route('events.register', $event) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-primary w-100" dusk="event-register-button">
                                        <i class="bi bi-calendar-plus me-1" aria-hidden="true"></i>{{ $state->label() }}
                                    </button>
                                </form>
                                @break

                            @case(RegistrationState::Registered)
                                <div class="d-flex align-items-center justify-content-between gap-2" dusk="event-registered">
                                    <span class="badge text-bg-success fs-6 px-3 py-2" dusk="event-registered-badge">
                                        <i class="bi bi-check-circle-fill me-1" aria-hidden="true"></i>{{ $state->label() }}
                                    </span>
                                    <form method="POST" action="{{ route('events.unregister', $event) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-danger" dusk="event-unregister-button">
                                            <i class="bi bi-x-circle me-1" aria-hidden="true"></i>Batalkan
                                        </button>
                                    </form>
                                </div>
                                @break

                            @default
                                <button type="button" class="btn btn-secondary w-100" disabled dusk="event-blocked-button">{{ $state->label() }}</button>
                        @endswitch

                        @if ($state->reason() && $state !== RegistrationState::NotAllowed)
                            <p class="small text-secondary mt-2 mb-0" dusk="event-state-reason">{{ $state->reason() }}</p>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </section>

    @if ($otherEvents->isNotEmpty())
        <section class="section pt-0" dusk="other-events">
            <div class="container">
                <h2 class="h5 fw-bold mb-3">Kegiatan lain dari penyelenggara ini</h2>
                <div class="row g-4">
                    @foreach ($otherEvents as $other)
                        <div class="col-12 col-md-6 col-lg-4">
                            @include('events._card', ['event' => $other])
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
    @endif
@endsection
