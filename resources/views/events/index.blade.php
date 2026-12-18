@extends('layouts.app')

@section('title', 'Kegiatan')

@section('content')
    <section class="hero learn-hero py-5">
        <div class="container">
            <div class="row align-items-center g-4">
                <div class="col-12 col-lg-6">
                    <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle fw-semibold px-3 py-2 rounded-pill mb-3">
                        <i class="bi bi-calendar-event-fill me-1" aria-hidden="true"></i>Career Mentoring
                    </span>
                    <h1 class="display-6 fw-bold mb-2">Kegiatan Karir Webinar</h1>
                    <p class="text-secondary mb-0">
                        Ikuti webinar dan mentoring karier bersama praktisi dan komunitas. Pilih kegiatan yang sesuai minatmu.
                    </p>
                </div>
                <div class="col-12 col-lg-6">
                    <form method="GET" action="{{ route('events.index') }}" class="card learn-search p-3 p-md-4" dusk="event-filter-form">
                        <label for="search-event" class="form-label small fw-semibold text-secondary">Cari kegiatan</label>
                        <div class="input-group mb-3">
                            <span class="input-group-text bg-white border-end-0">
                                <i class="bi bi-search text-secondary" aria-hidden="true"></i>
                            </span>
                            <input
                                type="search"
                                id="search-event" dusk="event-search-input"
                                name="search"
                                value="{{ $search }}"
                                placeholder="Cari judul kegiatan..."
                                class="form-control border-start-0"
                            >
                        </div>
                        <div class="row g-2">
                            <div class="col-6">
                                <label for="category" class="form-label small fw-semibold text-secondary">Kategori</label>
                                <select id="category" name="category" class="form-select" dusk="event-category-filter">
                                    <option value="">Semua kategori</option>
                                    @foreach (App\Enums\EventCategory::cases() as $option)
                                        <option value="{{ $option->value }}" @selected($category === $option)>{{ $option->label() }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-6">
                                <label for="time" class="form-label small fw-semibold text-secondary">Waktu</label>
                                <select id="time" name="time" class="form-select" dusk="event-time-filter">
                                    <option value="">Semua mendatang</option>
                                    @foreach ($timeFilters as $value => $label)
                                        <option value="{{ $value }}" @selected($time === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="d-flex gap-2 mt-3">
                            <button type="submit" class="btn btn-primary flex-grow-1" dusk="event-filter-submit">Cari</button>
                            @if ($isFiltered)
                                <a href="{{ route('events.index') }}" class="btn btn-outline-secondary" dusk="event-filter-reset">Reset</a>
                            @endif
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </section>

    <section class="section pt-4">
        <div class="container">
            @if ($events->isEmpty())
                <div class="card learn-card p-5 text-center text-secondary" dusk="event-empty-state">
                    <span class="icon-box bg-success-subtle text-success mx-auto mb-3" aria-hidden="true"><i class="bi bi-calendar-event"></i></span>
                    @if ($isFiltered)
                        <h2 class="h5 fw-semibold text-body mb-1">Kegiatan tidak ditemukan</h2>
                        <p class="small mb-3">Tidak ada kegiatan yang cocok dengan pencarian atau filter yang dipilih.</p>
                        <div>
                            <a href="{{ route('events.index') }}" class="btn btn-outline-secondary">Tampilkan Semua Kegiatan</a>
                        </div>
                    @else
                        <h2 class="h5 fw-semibold text-body mb-1">Belum ada kegiatan mendatang</h2>
                        <p class="small mb-0">Jadwal webinar dan mentoring berikutnya akan tampil di halaman ini.</p>
                    @endif
                </div>
            @else
                <div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-4">
                    <div>
                        <h2 class="h4 fw-bold mb-1">Kegiatan Mendatang</h2>
                        <p class="text-secondary small mb-0">Diurutkan dari jadwal paling dekat. Semua waktu dalam WIB.</p>
                    </div>
                    <span class="badge rounded-pill bg-light text-secondary border fw-normal px-3 py-2">{{ $events->total() }} kegiatan</span>
                </div>
                <div class="row g-4" dusk="event-list">
                    @foreach ($events as $event)
                        <div class="col-12 col-md-6 col-lg-4">
                            @include('events._card', ['event' => $event, 'registered' => in_array($event->id, $registeredEventIds, true)])
                        </div>
                    @endforeach
                </div>

                @if ($events->hasPages())
                    <div class="mt-5 d-flex justify-content-center">
                        {{ $events->links() }}
                    </div>
                @endif
            @endif
        </div>
    </section>
@endsection
