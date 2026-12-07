@extends('layouts.app')

@section('title', 'E-Learning')

@section('content')
    <section class="hero learn-hero py-5">
        <div class="container">
            <div class="row align-items-center g-4">
                <div class="col-12 col-lg-7">
                    <span class="badge bg-primary-subtle text-primary-emphasis border border-primary-subtle fw-semibold px-3 py-2 rounded-pill mb-3">
                        <i class="bi bi-mortarboard-fill me-1" aria-hidden="true"></i>E-Learning Gratis
                    </span>
                    <h1 class="display-6 fw-bold mb-2">Kursus Pembelajaran Video</h1>
                    <p class="text-secondary mb-3">
                        Pilih kursus persiapan karier dan pelajari video-videonya secara berurutan, kapan saja tanpa biaya.
                    </p>
                    <div class="d-flex flex-wrap gap-3">
                        <span class="learn-perk"><i class="bi bi-check-circle-fill" aria-hidden="true"></i>Gratis</span>
                        <span class="learn-perk"><i class="bi bi-clock-history" aria-hidden="true"></i>Belajar kapan saja</span>
                        <span class="learn-perk"><i class="bi bi-patch-question-fill" aria-hidden="true"></i>Kuis latihan</span>
                    </div>
                </div>
                <div class="col-12 col-lg-5">
                    <form method="GET" action="{{ route('materials.index') }}" class="card learn-search p-3 p-md-4">
                        <label for="search-material" class="form-label small fw-semibold text-secondary">Cari kursus atau materi</label>
                        <div class="input-group">
                            <span class="input-group-text bg-white border-end-0">
                                <i class="bi bi-search text-secondary" aria-hidden="true"></i>
                            </span>
                            <input
                                type="search"
                                id="search-material" dusk="search-input"
                                name="search"
                                value="{{ $search }}"
                                placeholder="Cari judul kursus..."
                                class="form-control border-start-0"
                            >
                            <button type="submit" class="btn btn-primary" dusk="search-submit">Cari</button>
                            @if ($search !== '')
                                <a href="{{ route('materials.index') }}" class="btn btn-outline-secondary">Reset</a>
                            @endif
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </section>

    <section class="section pt-4">
        <div class="container">
            @if ($courses->isEmpty() && $standaloneMaterials->isEmpty())
                <div class="card learn-card p-5 text-center text-secondary" dusk="empty-state">
                    <span class="icon-box bg-primary-subtle text-primary mx-auto mb-3" aria-hidden="true"><i class="bi bi-collection-play"></i></span>
                    @if ($search !== '')
                        <h2 class="h5 fw-semibold text-body mb-1">Kursus tidak ditemukan</h2>
                        <p class="small mb-3">
                            Tidak ada kursus atau materi dengan judul yang memuat <strong>"{{ $search }}"</strong>.
                        </p>
                        <div>
                            <a href="{{ route('materials.index') }}" class="btn btn-outline-secondary">
                                Tampilkan Semua Kursus
                            </a>
                        </div>
                    @else
                        <h2 class="h5 fw-semibold text-body mb-1">Belum ada kursus</h2>
                        <p class="small mb-0">Kursus pembelajaran video akan segera tersedia di halaman ini.</p>
                    @endif
                </div>
            @endif

            @if ($courses->isNotEmpty())
                <div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-4">
                    <div>
                        <h2 class="h4 fw-bold mb-1">Daftar Kursus</h2>
                        <p class="text-secondary small mb-0">
                            @if ($search !== '')
                                Hasil pencarian untuk <strong class="text-body">"{{ $search }}"</strong>
                            @else
                                Rangkaian video yang disusun berurutan dari dasar.
                            @endif
                        </p>
                    </div>
                    <span class="badge rounded-pill bg-light text-secondary border fw-normal px-3 py-2">{{ $courses->total() }} kursus</span>
                </div>
                <div class="row g-4">
                    @foreach ($courses as $course)
                        <div class="col-12 col-md-6 col-lg-4">
                            <article dusk="course-card" class="card learn-card h-100 d-flex flex-column overflow-hidden">
                                <a href="{{ route('courses.show', $course) }}" class="learn-thumb text-decoration-none" tabindex="-1" aria-hidden="true">
                                    @if ($course->thumbnailSrc())
                                        <img src="{{ $course->thumbnailSrc() }}" alt="Thumbnail {{ $course->title }}" loading="lazy">
                                    @else
                                        <span class="learn-thumb-icon"><i class="bi bi-collection-play-fill"></i></span>
                                    @endif
                                    <span class="learn-thumb-tag"><i class="bi bi-collection-play me-1"></i>Kursus</span>
                                </a>

                                <div class="card-body p-4 d-flex flex-column flex-grow-1">
                                    <div class="small text-primary fw-medium text-truncate mb-1" dusk="course-uploader">
                                        <i class="bi bi-person-circle me-1" aria-hidden="true"></i>{{ $course->admin?->displayUploaderName() ?? 'Tim AbisLulus' }}
                                    </div>
                                    <h3 class="card-title h6 fw-semibold mb-2">
                                        <a href="{{ route('courses.show', $course) }}" class="text-decoration-none text-body">{{ $course->title }}</a>
                                    </h3>
                                    <p class="text-secondary small mb-3 learn-desc">
                                        {{ \Illuminate\Support\Str::limit($course->description, 140) }}
                                    </p>

                                    <div class="d-flex align-items-center justify-content-between gap-2 small text-secondary mt-auto mb-3">
                                        <span dusk="course-video-count">
                                            <i class="bi bi-play-btn-fill me-1" aria-hidden="true"></i>{{ $course->videos_count }} video
                                        </span>
                                    </div>

                                    <a href="{{ route('courses.show', $course) }}" class="btn btn-primary w-100" dusk="course-button-{{ $course->id }}">
                                        <i class="bi bi-collection-play me-1" aria-hidden="true"></i>Lihat Kursus
                                    </a>
                                </div>
                            </article>
                        </div>
                    @endforeach
                </div>

                @if ($courses->hasPages())
                    <div class="mt-5 d-flex justify-content-center">
                        {{ $courses->links() }}
                    </div>
                @endif
            @endif

            @if ($standaloneMaterials->isNotEmpty())
                <div class="mb-4 {{ $courses->isNotEmpty() ? 'mt-5 pt-4 border-top' : '' }}">
                    <h2 class="h4 fw-bold mb-1" dusk="standalone-heading">Materi Lainnya</h2>
                    <p class="text-secondary small mb-0">Video tunggal yang bisa langsung kamu tonton.</p>
                </div>
                <div class="row g-4">
                    @foreach ($standaloneMaterials as $material)
                        <div class="col-12 col-md-6 col-lg-4">
                            <article dusk="material-card" class="card learn-card h-100 d-flex flex-column overflow-hidden">
                                <a href="{{ route('materials.show', $material) }}" class="learn-thumb text-decoration-none" tabindex="-1" aria-hidden="true">
                                    @if ($material->thumbnailSrc())
                                        <img src="{{ $material->thumbnailSrc() }}" alt="Thumbnail {{ $material->title }}" loading="lazy">
                                    @else
                                        <span class="learn-thumb-icon"><i class="bi bi-play-circle-fill"></i></span>
                                    @endif
                                    <span class="learn-thumb-tag"><i class="bi bi-play-btn me-1"></i>Video</span>
                                </a>

                                <div class="card-body p-4 d-flex flex-column flex-grow-1">
                                    <div class="small text-primary fw-medium text-truncate mb-1">
                                        <i class="bi bi-person-circle me-1" aria-hidden="true"></i>{{ $material->admin?->displayUploaderName() ?? 'Tim AbisLulus' }}
                                    </div>
                                    <h3 class="card-title h6 fw-semibold mb-2">
                                        <a href="{{ route('materials.show', $material) }}" class="text-decoration-none text-body">{{ $material->title }}</a>
                                    </h3>
                                    <p class="text-secondary small mb-3 learn-desc">
                                        {{ \Illuminate\Support\Str::limit($material->description, 140) }}
                                    </p>

                                    <div class="d-flex align-items-center justify-content-between gap-2 small text-secondary mt-auto mb-3">
                                        <span>
                                            @if ($material->durationLabel())
                                                <i class="bi bi-clock me-1" aria-hidden="true"></i>{{ $material->durationLabel() }}
                                            @endif
                                        </span>
                                        <span class="flex-shrink-0">
                                            @if ($material->average_rating !== null)
                                                <i class="bi bi-star-fill text-warning me-1" aria-hidden="true"></i><strong class="text-body">{{ number_format($material->average_rating, 1) }}</strong>
                                                <span>({{ $material->reviews_count }})</span>
                                            @else
                                                <i class="bi bi-star text-secondary me-1" aria-hidden="true"></i>Belum ada ulasan
                                            @endif
                                        </span>
                                    </div>

                                    <a href="{{ route('materials.show', $material) }}" class="btn btn-primary w-100" dusk="start-button-{{ $material->id }}">
                                        <i class="bi bi-play-fill me-1" aria-hidden="true"></i>Mulai Belajar
                                    </a>
                                </div>
                            </article>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </section>
@endsection
