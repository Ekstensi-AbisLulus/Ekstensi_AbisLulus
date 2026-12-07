@extends('layouts.app')

@section('title', 'Komunitas')

@section('content')
    <section class="py-5 bg-white border-bottom">
        <div class="container">
            <div class="row align-items-end g-4">
                <div class="col-12 col-lg-7">
                    <h1 class="h2 fw-bold mb-2">Komunitas</h1>
                    <p class="panel-muted mb-0">
                        Bergabunglah dengan komunitas pengelola materi dan kegiatan di AbisLulus untuk belajar dan bertumbuh bersama.
                    </p>
                </div>
                <div class="col-12 col-lg-5">
                    <form method="GET" action="{{ route('communities.index') }}" class="d-flex gap-2" role="search">
                        <div class="flex-grow-1">
                            <label for="search-community" class="visually-hidden">Cari nama komunitas</label>
                            <input type="search" id="search-community" name="q" value="{{ $search }}" maxlength="100"
                                placeholder="Cari nama komunitas..." class="form-control panel-form-control" dusk="community-search-input">
                        </div>
                        <button type="submit" class="btn btn-primary btn-panel" dusk="community-search-submit">
                            <i class="bi bi-search" aria-hidden="true"></i>
                            <span>Cari</span>
                        </button>
                        @if ($search !== '')
                            <a href="{{ route('communities.index') }}" class="btn btn-outline-secondary btn-panel">Reset</a>
                        @endif
                    </form>
                </div>
            </div>
        </div>
    </section>

    <section class="section">
        <div class="container">
            @if ($communities->isEmpty())
                <div class="card p-5 text-center" dusk="community-empty">
                    <i class="bi bi-people fs-1 panel-muted d-block mb-2" aria-hidden="true"></i>
                    @if ($search !== '')
                        <h2 class="h5 fw-semibold mb-1">Komunitas tidak ditemukan</h2>
                        <p class="panel-muted small mb-3">Tidak ada komunitas dengan nama yang memuat <strong>"{{ $search }}"</strong>.</p>
                        <div>
                            <a href="{{ route('communities.index') }}" class="btn btn-outline-secondary btn-panel">Tampilkan Semua Komunitas</a>
                        </div>
                    @else
                        <h2 class="h5 fw-semibold mb-1">Belum ada komunitas</h2>
                        <p class="panel-muted small mb-0">Komunitas yang bergabung dengan AbisLulus akan tampil di sini.</p>
                    @endif
                </div>
            @else
                <div class="row g-4" dusk="community-grid">
                    @foreach ($communities as $community)
                        @php($profile = $community->profile)
                        <div class="col-12 col-md-6 col-lg-4">
                            <article class="card h-100 p-4" dusk="community-card-{{ $community->id }}">
                                <div class="d-flex align-items-center gap-3 mb-3">
                                    @include('partials.avatar', ['user' => $community, 'size' => 'lg'])
                                    <div class="min-w-0">
                                        <span class="badge text-bg-primary bg-opacity-75 mb-1">{{ $profile->organization_type->label() }}</span>
                                        <h2 class="h6 fw-semibold mb-0 text-break">
                                            <a href="{{ route('communities.show', $community) }}" class="link-body-emphasis text-decoration-none">
                                                {{ $community->displayUploaderName() }}
                                            </a>
                                        </h2>
                                    </div>
                                </div>

                                <p class="small panel-muted mb-3">
                                    {{ \Illuminate\Support\Str::limit($profile->organization_description ?: 'Belum ada deskripsi.', 120) }}
                                </p>

                                <div class="d-flex flex-wrap gap-3 small text-secondary mb-3" dusk="community-stats">
                                    <span><i class="bi bi-play-btn me-1" aria-hidden="true"></i>{{ $community->materials_count }} materi</span>
                                    <span><i class="bi bi-calendar-event me-1" aria-hidden="true"></i>{{ $community->events_count }} kegiatan</span>
                                </div>

                                @include('communities._socials', ['profile' => $profile, 'class' => 'mb-3'])

                                <div class="d-flex flex-wrap gap-2 mt-auto">
                                    @if ($profile->join_url)
                                        <a href="{{ $profile->join_url }}" target="_blank" rel="noopener noreferrer" class="btn btn-primary btn-sm" dusk="join-button">
                                            <i class="bi bi-person-plus me-1" aria-hidden="true"></i>Gabung Komunitas
                                        </a>
                                    @endif
                                    <a href="{{ route('communities.show', $community) }}" class="btn btn-outline-primary btn-sm" dusk="detail-button">Lihat Detail</a>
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
