@extends('layouts.app')

@section('title', 'Komunitas')

@section('content')
    <section class="hero learn-hero py-5">
        <div class="container">
            <div class="row align-items-center g-4">
                <div class="col-12 col-lg-7">
                    <span class="badge bg-primary-subtle text-primary-emphasis border border-primary-subtle fw-semibold px-3 py-2 rounded-pill mb-3">
                        <i class="bi bi-people-fill me-1" aria-hidden="true"></i>Tumbuh Bersama
                    </span>
                    <h1 class="display-6 fw-bold mb-2">Komunitas</h1>
                    <p class="text-secondary mb-3">
                        Bergabunglah dengan komunitas pengelola materi dan kegiatan di AbisLulus untuk belajar dan bertumbuh bersama.
                    </p>
                    <div class="d-flex flex-wrap gap-3">
                        <span class="learn-perk"><i class="bi bi-play-btn" aria-hidden="true"></i>Materi dari komunitas</span>
                        <span class="learn-perk"><i class="bi bi-calendar-event" aria-hidden="true"></i>Kegiatan bersama</span>
                        <span class="learn-perk"><i class="bi bi-person-plus" aria-hidden="true"></i>Gabung gratis</span>
                    </div>
                </div>
                <div class="col-12 col-lg-5">
                    <form method="GET" action="{{ route('communities.index') }}" class="card learn-search p-3 p-md-4" role="search">
                        <label for="search-community" class="form-label small fw-semibold text-secondary">Cari komunitas</label>
                        <div class="input-group">
                            <span class="input-group-text bg-white border-end-0">
                                <i class="bi bi-search text-secondary" aria-hidden="true"></i>
                            </span>
                            <input type="search" id="search-community" name="q" value="{{ $search }}" maxlength="100"
                                placeholder="Cari nama komunitas..." class="form-control border-start-0" dusk="community-search-input">
                            <button type="submit" class="btn btn-primary" dusk="community-search-submit">Cari</button>
                            @if ($search !== '')
                                <a href="{{ route('communities.index') }}" class="btn btn-outline-secondary">Reset</a>
                            @endif
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </section>

    <section class="section pt-4">
        <div class="container">
            @if ($communities->isEmpty())
                <div class="card learn-card p-5 text-center text-secondary" dusk="community-empty">
                    <span class="icon-box bg-primary-subtle text-primary mx-auto mb-3" aria-hidden="true"><i class="bi bi-people"></i></span>
                    @if ($search !== '')
                        <h2 class="h5 fw-semibold text-body mb-1">Komunitas tidak ditemukan</h2>
                        <p class="panel-muted small mb-3">Tidak ada komunitas dengan nama yang memuat <strong>"{{ $search }}"</strong>.</p>
                        <div>
                            <a href="{{ route('communities.index') }}" class="btn btn-outline-secondary btn-panel">Tampilkan Semua Komunitas</a>
                        </div>
                    @else
                        <h2 class="h5 fw-semibold text-body mb-1">Belum ada komunitas</h2>
                        <p class="panel-muted small mb-0">Komunitas yang bergabung dengan AbisLulus akan tampil di sini.</p>
                    @endif
                </div>
            @else
                <div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-4">
                    <div>
                        <h2 class="h4 fw-bold mb-1">Daftar Komunitas</h2>
                        <p class="text-secondary small mb-0">
                            @if ($search !== '')
                                Hasil pencarian untuk <strong class="text-body">"{{ $search }}"</strong>
                            @else
                                Pengelola materi dan kegiatan yang bisa kamu ikuti.
                            @endif
                        </p>
                    </div>
                    <span class="badge rounded-pill bg-light text-secondary border fw-normal px-3 py-2">{{ $communities->total() }} komunitas</span>
                </div>

                <div class="row g-4" dusk="community-grid">
                    @foreach ($communities as $community)
                        @php($profile = $community->profile)
                        <div class="col-12 col-md-6 col-lg-4">
                            <article class="card learn-card h-100 d-flex flex-column overflow-hidden" dusk="community-card-{{ $community->id }}">
                                <div class="community-cover">
                                    <span class="learn-thumb-tag"><i class="bi bi-people me-1" aria-hidden="true"></i>{{ $profile->organization_type->label() }}</span>
                                </div>
                                <div class="card-body p-4 pt-0 d-flex flex-column flex-grow-1">
                                    <div class="community-avatar mb-2">
                                        @include('partials.avatar', ['user' => $community, 'size' => 'lg'])
                                    </div>
                                    <h2 class="card-title h6 fw-semibold mb-2 text-break">
                                        <a href="{{ route('communities.show', $community) }}" class="text-decoration-none text-body">
                                            {{ $community->displayUploaderName() }}
                                        </a>
                                    </h2>

                                    <p class="text-secondary small mb-3 learn-desc">
                                        {{ \Illuminate\Support\Str::limit($profile->organization_description ?: 'Belum ada deskripsi.', 140) }}
                                    </p>

                                    <div class="d-flex align-items-center justify-content-between gap-2 small text-secondary mt-auto mb-3" dusk="community-stats">
                                        <span><i class="bi bi-play-btn-fill me-1" aria-hidden="true"></i>{{ $community->materials_count }} materi</span>
                                        <span><i class="bi bi-calendar-event-fill me-1" aria-hidden="true"></i>{{ $community->events_count }} kegiatan</span>
                                    </div>

                                    @include('communities._socials', ['profile' => $profile, 'class' => 'mb-3'])

                                    <div class="d-flex flex-column gap-2">
                                        @if ($profile->join_url)
                                            <a href="{{ $profile->join_url }}" target="_blank" rel="noopener noreferrer" class="btn btn-primary w-100" dusk="join-button">
                                                <i class="bi bi-person-plus me-1" aria-hidden="true"></i>Gabung Komunitas
                                            </a>
                                        @endif
                                        <a href="{{ route('communities.show', $community) }}" class="btn btn-outline-primary w-100" dusk="detail-button">Lihat Detail</a>
                                    </div>
                                </div>
                            </article>
                        </div>
                    @endforeach
                </div>

                @if ($communities->hasPages())
                    <div class="d-flex justify-content-center mt-4">
                        {{ $communities->onEachSide(1)->links('partials.pagination') }}
                    </div>
                @endif
            @endif
        </div>
    </section>
@endsection
