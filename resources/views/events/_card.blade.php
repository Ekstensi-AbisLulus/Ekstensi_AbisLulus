{{--
    Kartu kegiatan untuk pengguna (daftar /kegiatan dan landing).
    Variabel: $event (dengan active_registrations_count & admin.profile), $registered (bool, opsional).
    Jangan tampilkan meeting_url di sini.
--}}
@php
    $registered = $registered ?? false;
    $remaining = $event->capacity === null ? null : max(0, $event->capacity - (int) $event->active_registrations_count);
@endphp
<article class="card learn-card h-100 d-flex flex-column overflow-hidden" dusk="event-card-{{ $event->id }}">
    <a href="{{ route('events.show', $event) }}" class="learn-thumb text-decoration-none" tabindex="-1" aria-hidden="true">
        @include('events._cover', ['event' => $event])
        @if ($event->category)
            <span class="learn-thumb-tag" dusk="event-category"><i class="bi bi-tag me-1"></i>{{ $event->category->label() }}</span>
        @endif
    </a>

    <div class="card-body p-4 d-flex flex-column flex-grow-1">
        <div class="d-flex flex-wrap gap-1 mb-2">
            @if ($event->isOngoing())
                <span class="badge text-bg-danger" dusk="event-time-badge">Sedang berlangsung</span>
            @elseif ($event->startsToday())
                <span class="badge text-bg-warning" dusk="event-time-badge">Hari ini</span>
            @elseif ($event->startsTomorrow())
                <span class="badge text-bg-info" dusk="event-time-badge">Besok</span>
            @endif

            @if ($remaining === null)
                <span class="badge bg-light text-secondary border" dusk="event-quota-badge">Tanpa batas kuota</span>
            @elseif ($remaining === 0)
                <span class="badge text-bg-secondary" dusk="event-quota-badge">Penuh</span>
            @else
                <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle" dusk="event-quota-badge">Sisa {{ $remaining }} kursi</span>
            @endif

            @if ($registered)
                <span class="badge text-bg-primary" dusk="event-registered-badge"><i class="bi bi-check-circle-fill me-1" aria-hidden="true"></i>Terdaftar</span>
            @endif
        </div>

        <div class="small text-primary fw-medium text-truncate mb-1" dusk="event-organizer">
            <i class="bi bi-person-circle me-1" aria-hidden="true"></i>{{ $event->admin?->displayUploaderName() ?? 'Tim AbisLulus' }}
        </div>
        <h3 class="card-title h6 fw-semibold mb-3">
            <a href="{{ route('events.show', $event) }}" class="text-decoration-none text-body">{{ $event->title }}</a>
        </h3>

        <ul class="list-unstyled small text-secondary mb-3 mt-auto">
            <li class="mb-1" dusk="event-schedule"><i class="bi bi-calendar-event me-1" aria-hidden="true"></i>@include('partials.event-schedule', ['event' => $event])</li>
            <li><i class="bi bi-camera-video me-1" aria-hidden="true"></i>{{ $event->platform->label() }}</li>
        </ul>

        <a href="{{ route('events.show', $event) }}" class="btn btn-primary w-100" dusk="event-detail-button-{{ $event->id }}">
            Lihat Detail
        </a>
    </div>
</article>
