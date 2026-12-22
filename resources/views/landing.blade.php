@extends('layouts.app')

@section('title', 'Beranda')

@section('content')
    @php
        $heroSections = $heroSections ?? collect();
        $latestArticles = $latestArticles ?? collect();
        $recommendedMaterials = $recommendedMaterials ?? collect();
        $topRecommendationLabel = $topRecommendationLabel ?? 'Sangat Merekomendasikan';
        $testimonials = $testimonials ?? collect();
    @endphp

    @if ($heroSections->count() > 1)
        <section aria-label="Sorotan Program AbisLulus">
            <div id="heroCarousel" dusk="hero-carousel" class="carousel slide hero-carousel">
                <div class="carousel-indicators">
                    @foreach ($heroSections as $index => $hero)
                        <button
                            type="button"
                            data-bs-target="#heroCarousel"
                            data-bs-slide-to="{{ $index }}"
                            @if ($loop->first) class="active" aria-current="true" @endif
                            aria-label="Slide {{ $index + 1 }}: {{ $hero->title }}"
                        ></button>
                    @endforeach
                </div>

                <div class="carousel-inner">
                    @foreach ($heroSections as $hero)
                        <div class="carousel-item @if ($loop->first) active @endif">
                            <div class="hero-banner py-5">
                                <img
                                    src="{{ $hero->imageSrc() }}"
                                    alt="{{ $hero->title }}"
                                    width="1200"
                                    height="600"
                                    @if ($loop->first) fetchpriority="high" @else loading="lazy" @endif
                                    class="hero-banner-img"
                                >
                                <div class="hero-banner-overlay"></div>
                                <div class="container py-lg-5">
                                    <div class="hero-banner-content">
                                        @if ($loop->first)
                                            <h1 class="display-5 fw-bold text-white mb-3">{{ $hero->title }}</h1>
                                        @else
                                            <h2 class="display-5 fw-bold text-white mb-3">{{ $hero->title }}</h2>
                                        @endif

                                        @if ($hero->subtitle)
                                            <p class="hero-banner-subtitle mb-4">{{ $hero->subtitle }}</p>
                                        @endif

                                        @if ($hero->target_url)
                                            <a href="{{ $hero->target_url }}" class="btn btn-primary btn-lg btn-panel" dusk="hero-cta">
                                                <span>Jelajahi Program</span>
                                            </a>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>

                <button class="carousel-control-prev" dusk="hero-prev" type="button" data-bs-target="#heroCarousel" data-bs-slide="prev" aria-label="Slide sebelumnya">
                    <span class="carousel-control-icon-box" aria-hidden="true">
                        <span class="carousel-control-prev-icon" aria-hidden="true"></span>
                    </span>
                </button>
                <button class="carousel-control-next" dusk="hero-next" type="button" data-bs-target="#heroCarousel" data-bs-slide="next" aria-label="Slide berikutnya">
                    <span class="carousel-control-icon-box" aria-hidden="true">
                        <span class="carousel-control-next-icon" aria-hidden="true"></span>
                    </span>
                </button>
            </div>
        </section>
    @elseif ($heroSections->count() === 1)
        @php
            /** @var \App\Models\HeroSection $hero */
            $hero = $heroSections->first();
        @endphp
        <section class="hero-banner py-5" dusk="hero-single">
            <img
                src="{{ $hero->imageSrc() }}"
                alt="{{ $hero->title }}"
                width="1200"
                height="600"
                fetchpriority="high"
                class="hero-banner-img"
            >
            <div class="hero-banner-overlay"></div>
            <div class="container py-lg-5">
                <div class="hero-banner-content">
                    <h1 class="display-5 fw-bold text-white mb-3">{{ $hero->title }}</h1>
                    @if ($hero->subtitle)
                        <p class="hero-banner-subtitle mb-4">{{ $hero->subtitle }}</p>
                    @endif
                    @if ($hero->target_url)
                        <a href="{{ $hero->target_url }}" class="btn btn-primary btn-lg btn-panel" dusk="hero-cta">
                            <span>Jelajahi Program</span>
                        </a>
                    @endif
                </div>
            </div>
        </section>
    @else
        {{-- Tampilan hero default bila belum ada hero aktif --}}
        <section class="hero landing-hero py-5" dusk="hero-default">
            <div class="container py-lg-5">
                <div class="row align-items-center g-5">
                    <div class="col-lg-6">
                        <span class="badge bg-primary-subtle text-primary-emphasis border border-primary-subtle rounded-pill px-3 py-2 mb-3">
                            <i class="bi bi-stars me-1" aria-hidden="true"></i>Platform karier gratis
                        </span>
                        <h1 class="display-5 fw-bold mb-3">Siap Melangkah Setelah Lulus Bersama <span class="text-primary">AbisLulus</span></h1>
                        <p class="lead panel-muted mb-4">
                            Belajar hard &amp; soft skill lewat E-Learning, uji pemahamanmu dengan kuis,
                            dan ikuti Career Mentoring bersama praktisi secara gratis dalam satu platform.
                        </p>
                        <div class="d-flex flex-wrap gap-2">
                            <a href="{{ route('materials.index') }}" class="btn btn-primary btn-lg btn-panel" dusk="default-learn-button">Mulai Belajar</a>
                            <a href="{{ route('events.index') }}" class="btn btn-outline-primary btn-lg btn-panel" dusk="default-events-button">Lihat Kegiatan</a>
                        </div>
                    </div>
                    <div class="col-lg-6 d-none d-lg-block">
                        <div class="landing-hero-visual">
                            <div class="landing-hero-card">
                                <i class="bi bi-mortarboard text-primary" aria-hidden="true"></i>
                                <p class="panel-muted mb-0">Untuk lulusan SMA/SMK &amp; fresh graduate</p>
                            </div>
                            <span class="landing-chip landing-chip-1"><i class="bi bi-play-btn-fill text-primary" aria-hidden="true"></i>Video pembelajaran</span>
                            <span class="landing-chip landing-chip-2"><i class="bi bi-patch-check-fill text-success" aria-hidden="true"></i>Kuis latihan</span>
                            <span class="landing-chip landing-chip-3"><i class="bi bi-people-fill text-warning" aria-hidden="true"></i>Career mentoring</span>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    @endif

    {{-- Highlight layanan --}}
    <section class="section bg-white">
        <div class="container">
            <div class="text-center mb-5">
                <span class="landing-eyebrow">Layanan</span>
                <h2 class="section-title">Layanan Kami</h2>
                <p class="panel-muted mb-0">Dua layanan utama untuk mempersiapkan kariermu.</p>
            </div>
            <div class="row g-4">
                @foreach ([
                    [
                        'icon' => 'play-btn', 'color' => 'primary', 'title' => 'E-Learning',
                        'text' => 'Materi video pilihan dilengkapi kuis untuk mengukur pemahaman, plus rating & ulasan dari pengguna lain.',
                        'points' => ['Kursus video berurutan', 'Kuis untuk menguji pemahaman', 'Pantau progres belajarmu'],
                        'url' => route('materials.index'), 'link' => 'Jelajahi materi',
                    ],
                    [
                        'icon' => 'people', 'color' => 'success', 'title' => 'Career Mentoring',
                        'text' => 'Ikuti webinar dan sesi mentoring daring via Zoom/Google Meet bersama praktisi dan komunitas.',
                        'points' => ['Webinar bersama praktisi', 'Sesi daring yang fleksibel', 'Riwayat kehadiran tercatat'],
                        'url' => route('events.index'), 'link' => 'Lihat kegiatan',
                    ],
                ] as $service)
                    <div class="col-md-6">
                        <div class="card landing-service h-100 p-4 p-lg-5">
                            <div class="icon-box bg-{{ $service['color'] }}-subtle text-{{ $service['color'] }} mb-3"><i class="bi bi-{{ $service['icon'] }}" aria-hidden="true"></i></div>
                            <h3 class="h5 fw-bold">{{ $service['title'] }}</h3>
                            <p class="panel-muted">{{ $service['text'] }}</p>
                            <ul class="list-unstyled small mb-4">
                                @foreach ($service['points'] as $point)
                                    <li class="mb-2"><i class="bi bi-check-circle-fill text-{{ $service['color'] }} me-2" aria-hidden="true"></i>{{ $point }}</li>
                                @endforeach
                            </ul>
                            <a href="{{ $service['url'] }}" class="link-primary fw-semibold text-decoration-none mt-auto landing-link">
                                {{ $service['link'] }}<i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
                            </a>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- Video Pembelajaran Berdasarkan Rating Rekomendasi (PBI-32 / PageController::recommendedMaterials) --}}
    <section class="section" dusk="recommended-materials">
        <div class="container">
            <div class="d-flex flex-column flex-sm-row align-items-sm-end justify-content-between gap-3 mb-4">
                <div>
                    <span class="landing-eyebrow">E-Learning</span>
                    <h2 class="section-title mb-1">Materi Paling Direkomendasikan</h2>
                    <p class="panel-muted mb-0">Video pembelajaran teratas berdasarkan rating rekomendasi dari pengguna AbisLulus.</p>
                </div>
                <a href="{{ route('materials.index') }}" class="btn btn-outline-primary btn-panel align-self-start align-self-sm-end" dusk="see-all-materials">
                    <span>Jelajahi E-Learning</span>
                </a>
            </div>

            @if ($recommendedMaterials->isEmpty())
                <div class="card landing-empty p-5 text-center panel-muted" dusk="recommended-empty">
                    <span class="icon-box bg-primary-subtle text-primary mx-auto mb-3" aria-hidden="true"><i class="bi bi-hand-thumbs-up"></i></span>
                    <p class="fw-medium text-body mb-1">Belum ada materi yang direkomendasikan.</p>
                    <p class="small mb-0">Video pembelajaran yang mendapatkan rating rekomendasi pengguna akan tampil di sini.</p>
                </div>
            @else
                <div class="row g-4">
                    @foreach ($recommendedMaterials as $material)
                        <div class="col-12 col-md-6 col-lg-4">
                            <article class="card learn-card h-100 d-flex flex-column overflow-hidden" dusk="recommended-material-card">
                                <a href="{{ route('materials.show', $material) }}" class="learn-thumb text-decoration-none" tabindex="-1" aria-hidden="true">
                                    @if ($material->thumbnailSrc())
                                        <img src="{{ $material->thumbnailSrc() }}" alt="" loading="lazy">
                                    @else
                                        <span class="learn-thumb-icon"><i class="bi bi-play-circle-fill"></i></span>
                                    @endif
                                    <span class="learn-thumb-tag landing-rank {{ $loop->iteration <= 3 ? 'landing-rank-top' : '' }}" dusk="recommended-rank">
                                        <i class="bi bi-award-fill me-1"></i>#{{ $loop->iteration }}
                                    </span>
                                </a>

                                <div class="card-body p-4 d-flex flex-column flex-grow-1">
                                    <div class="small text-primary fw-medium text-truncate mb-1">
                                        <i class="bi bi-collection-play me-1" aria-hidden="true"></i>{{ $material->course?->title ?? 'Materi mandiri' }}
                                    </div>
                                    <h3 class="card-title h6 fw-semibold mb-3">
                                        <a href="{{ route('materials.show', $material) }}" class="text-decoration-none text-body">{{ $material->title }}</a>
                                    </h3>

                                    <div class="d-flex align-items-center justify-content-between gap-2 small text-secondary mt-auto mb-3">
                                        <span dusk="recommended-top-count">
                                            <i class="bi bi-hand-thumbs-up-fill text-success me-1" aria-hidden="true"></i>{{ $material->top_recommendations_count }} {{ mb_strtolower($topRecommendationLabel) }}
                                        </span>
                                        <span class="flex-shrink-0">
                                            <i class="bi bi-star-fill text-warning me-1" aria-hidden="true"></i><strong class="text-body">{{ number_format((float) $material->average_rating, 1) }}</strong>
                                            <span>({{ $material->reviews_count }})</span>
                                        </span>
                                    </div>

                                    <a href="{{ route('materials.show', $material) }}" class="btn btn-primary w-100">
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

    {{-- Kegiatan Mendatang: maks. 3 kegiatan published yang mulai dalam 14 hari (PageController::upcomingEvents) --}}
    @if ($upcomingEvents->isNotEmpty())
        <section class="section bg-white" dusk="upcoming-events">
            <div class="container">
                <div class="d-flex flex-column flex-sm-row align-items-sm-end justify-content-between gap-3 mb-4">
                    <div>
                        <span class="landing-eyebrow">Career Mentoring</span>
                        <h2 class="section-title mb-1">Kegiatan Mendatang</h2>
                        <p class="panel-muted mb-0">Webinar dan mentoring karier dalam dua minggu ke depan.</p>
                    </div>
                    <a href="{{ route('events.index') }}" class="btn btn-outline-primary btn-panel align-self-start align-self-sm-end" dusk="see-all-events">
                        <span>Lihat Semua</span>
                    </a>
                </div>
                <div class="row g-4">
                    @foreach ($upcomingEvents as $event)
                        <div class="col-12 col-md-6 col-lg-4">
                            @include('events._card', ['event' => $event])
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    {{-- Section Artikel Terbaru (PBI-23) --}}
    <section class="section" dusk="latest-articles">
        <div class="container">
            <div class="d-flex flex-column flex-sm-row align-items-sm-end justify-content-between gap-3 mb-4">
                <div>
                    <span class="landing-eyebrow">Wawasan</span>
                    <h2 class="section-title mb-1">Artikel Terbaru</h2>
                    <p class="panel-muted mb-0">Panduan dan wawasan karier terbaru untuk lulusan SMA/SMK dan fresh graduate.</p>
                </div>
                <a href="{{ route('articles.index') }}" class="btn btn-outline-primary btn-panel align-self-start align-self-sm-end" dusk="see-all-articles">
                    <span>Lihat Semua</span>
                </a>
            </div>

            @if ($latestArticles->isEmpty())
                <div class="card landing-empty p-5 text-center panel-muted">
                    <span class="icon-box bg-primary-subtle text-primary mx-auto mb-3" aria-hidden="true"><i class="bi bi-newspaper"></i></span>
                    <p class="fw-medium mb-1">Belum ada artikel yang dipublikasikan.</p>
                    <p class="small mb-0">Artikel terbaru seputar persiapan karier akan tampil di bagian ini.</p>
                </div>
            @else
                <div class="row g-4">
                    @foreach ($latestArticles as $article)
                        <div class="col-12 col-md-6 col-lg-4">
                            <article dusk="latest-article-card" class="card article-card h-100 d-flex flex-column">
                                <a href="{{ route('articles.show', $article) }}" class="text-decoration-none" tabindex="-1" aria-hidden="true">
                                    <img
                                        src="{{ $article->coverImageSrc() ?? asset('images/placeholders/article-cover.svg') }}"
                                        alt=""
                                        width="800"
                                        height="450"
                                        loading="lazy"
                                        class="article-card-cover"
                                    >
                                </a>
                                <div class="card-body p-4 d-flex flex-column flex-grow-1">
                                    <div class="small panel-muted mb-2">
                                        <i class="bi bi-calendar3 me-1" aria-hidden="true"></i>
                                        <span>{{ ($article->published_at ?? $article->created_at)?->format('d M Y') }}</span>
                                    </div>
                                    <h3 class="h5 fw-semibold mb-2">
                                        <a href="{{ route('articles.show', $article) }}" class="text-decoration-none text-body">
                                            {{ $article->title }}
                                        </a>
                                    </h3>
                                    <p class="panel-muted small mb-3 flex-grow-1">
                                        {{ $article->excerpt ?: \Illuminate\Support\Str::limit(strip_tags($article->content), 120) }}
                                    </p>
                                    <a href="{{ route('articles.show', $article) }}" class="link-primary fw-medium text-decoration-none mt-auto">
                                        Baca Artikel
                                    </a>
                                </div>
                            </article>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </section>

    {{-- Section Testimoni Pengguna (Slider Multi-Kartu, maks. 10 pilihan Super Admin) --}}
    <section class="section bg-white" dusk="landing-testimonials">
        <div class="container">
            <div class="text-center mb-5">
                <span class="landing-eyebrow">Cerita Pengguna</span>
                <h2 class="section-title mb-2">Testimoni</h2>
                <p class="panel-muted mb-0">Pengalaman lulusan dan peserta dalam mempersiapkan karier bersama AbisLulus.</p>
            </div>

            @if ($testimonials->isEmpty())
                <div class="card landing-empty p-5 text-center panel-muted" dusk="testimonials-empty">
                    <span class="icon-box bg-warning-subtle text-warning-emphasis mx-auto mb-3" aria-hidden="true"><i class="bi bi-chat-quote"></i></span>
                    <p class="fw-medium text-body mb-1">Belum ada testimoni pengguna.</p>
                    <p class="small mb-0">Cerita dan pengalaman pengguna AbisLulus akan tampil di bagian ini.</p>
                </div>
            @else
                @php
                    $testimonialSlides = $testimonials->chunk(3);
                @endphp

                <div id="testimonialCarousel" class="carousel slide" data-bs-ride="carousel" data-bs-interval="7000" dusk="testimonial-carousel">
                    <div class="carousel-inner">
                        @foreach ($testimonialSlides as $slideIndex => $slideItems)
                            <div class="carousel-item @if ($loop->first) active @endif" dusk="testimonial-slide-{{ $slideIndex }}">
                                <div class="row g-4 justify-content-center">
                                    @foreach ($slideItems as $testimonial)
                                        @php
                                            $profile = $testimonial->user?->profile;
                                            $subtitleParts = array_filter([
                                                $profile?->education_level?->label(),
                                                $profile?->institution,
                                            ]);
                                            $authorSubtitle = $subtitleParts !== []
                                                ? implode(' · ', $subtitleParts)
                                                : 'Pengguna AbisLulus';
                                        @endphp
                                        <div class="col-12 col-md-6 col-lg-4">
                                            <article class="card h-100 border-0 shadow-sm p-4 d-flex flex-column" dusk="landing-testimonial-card">
                                                <div class="text-primary opacity-25 mb-2" style="line-height: 1;">
                                                    <i class="bi bi-quote fs-1" aria-hidden="true"></i>
                                                </div>
                                                <p class="text-body text-break mb-4 flex-grow-1" style="white-space: pre-line;">
                                                    &ldquo;{{ $testimonial->content }}&rdquo;
                                                </p>
                                                <div class="d-flex align-items-center gap-3 pt-3 border-top mt-auto">
                                                    @include('partials.avatar', ['user' => $testimonial->user, 'class' => 'flex-shrink-0'])
                                                    <div class="overflow-hidden">
                                                        <div class="fw-semibold text-truncate">{{ $testimonial->user?->name ?? 'Pengguna AbisLulus' }}</div>
                                                        <div class="small panel-muted text-truncate">{{ $authorSubtitle }}</div>
                                                    </div>
                                                </div>
                                            </article>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>

                    @if ($testimonialSlides->count() > 1)
                        <div class="d-flex align-items-center justify-content-center gap-3 mt-4" dusk="testimonial-carousel-controls">
                            <button
                                class="btn btn-outline-primary btn-sm rounded-circle d-inline-flex align-items-center justify-content-center"
                                style="width: 38px; height: 38px;"
                                type="button"
                                data-bs-target="#testimonialCarousel"
                                data-bs-slide="prev"
                                aria-label="Testimoni sebelumnya"
                                dusk="testimonial-prev"
                            >
                                <i class="bi bi-chevron-left" aria-hidden="true"></i>
                            </button>

                            <div class="d-flex align-items-center gap-2">
                                @foreach ($testimonialSlides as $slideIndex => $unused)
                                    <button
                                        type="button"
                                        data-bs-target="#testimonialCarousel"
                                        data-bs-slide-to="{{ $slideIndex }}"
                                        class="btn p-0 border-0 rounded-pill {{ $loop->first ? 'bg-primary' : 'bg-secondary bg-opacity-25' }}"
                                        style="width: 24px; height: 6px;"
                                        @if ($loop->first) aria-current="true" @endif
                                        aria-label="Slide testimoni {{ $slideIndex + 1 }}"
                                    ></button>
                                @endforeach
                            </div>

                            <button
                                class="btn btn-outline-primary btn-sm rounded-circle d-inline-flex align-items-center justify-content-center"
                                style="width: 38px; height: 38px;"
                                type="button"
                                data-bs-target="#testimonialCarousel"
                                data-bs-slide="next"
                                aria-label="Testimoni berikutnya"
                                dusk="testimonial-next"
                            >
                                <i class="bi bi-chevron-right" aria-hidden="true"></i>
                            </button>
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </section>
@endsection
