@extends('layouts.app')

@section('title', $material->title)

@section('content')
    <section class="py-4 py-lg-5">
        <div class="container">
            <div class="mb-4 d-flex flex-wrap align-items-center gap-2">
                @if ($material->course)
                    <a href="{{ route('courses.show', $material->course) }}" class="btn btn-outline-secondary btn-sm" dusk="back-to-course">
                        <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Kembali ke Kursus
                    </a>
                    <span class="small text-secondary">
                        Kursus: <a href="{{ route('courses.show', $material->course) }}" class="text-decoration-none">{{ $material->course->title }}</a>
                    </span>
                @else
                    <a href="{{ route('materials.index') }}" class="btn btn-outline-secondary btn-sm">
                        <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Kembali ke Daftar Materi
                    </a>
                @endif
            </div>

            <div class="row g-4">
                <div class="col-12 col-lg-8">
                    <div class="card p-3 p-md-4 mb-4">
                        @if ($material->videoEmbedUrl())
                            <div class="ratio ratio-16x9 rounded overflow-hidden bg-dark mb-3">
                                <iframe dusk="video-embed"
                                    src="{{ $material->videoEmbedUrl() }}"
                                    title="Video {{ $material->title }}"
                                    allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                                    allowfullscreen
                                ></iframe>
                            </div>
                        @endif

                        @if ($previous || $next)
                            <nav class="d-flex justify-content-between gap-2 mb-3" aria-label="Navigasi video kursus" dusk="video-nav">
                                @if ($previous)
                                    <a href="{{ route('materials.show', $previous) }}" class="btn btn-outline-primary btn-sm text-truncate" style="max-width: 48%;" dusk="previous-video" title="{{ $previous->title }}">
                                        <i class="bi bi-chevron-left me-1" aria-hidden="true"></i>Video sebelumnya
                                    </a>
                                @else
                                    <span></span>
                                @endif
                                @if ($next)
                                    <a href="{{ route('materials.show', $next) }}" class="btn btn-primary btn-sm text-truncate" style="max-width: 48%;" dusk="next-video" title="{{ $next->title }}">
                                        Video berikutnya<i class="bi bi-chevron-right ms-1" aria-hidden="true"></i>
                                    </a>
                                @endif
                            </nav>
                        @endif

                        <div class="d-flex flex-column flex-md-row align-items-md-start justify-content-between gap-3 mb-3">
                            <div>
                                <h1 class="h3 fw-bold mb-2" dusk="title">{{ $material->title }}</h1>
                                <div class="d-flex flex-wrap align-items-center gap-3 small text-secondary" dusk="meta">
                                    <span dusk="uploader">
                                        <i class="bi bi-person-circle me-1" aria-hidden="true"></i>{{ $material->admin?->displayUploaderName() ?? 'Tim AbisLulus' }}
                                    </span>
                                    @if ($material->durationLabel())
                                        <span>
                                            <i class="bi bi-clock me-1" aria-hidden="true"></i>{{ $material->durationLabel() }}
                                        </span>
                                    @endif
                                    <span>
                                        <i class="bi bi-calendar3 me-1" aria-hidden="true"></i>{{ $material->created_at?->format('d M Y') }}
                                    </span>
                                    <span>
                                        @if ($material->average_rating !== null)
                                            <i class="bi bi-star-fill text-warning me-1" aria-hidden="true"></i>
                                            <strong class="text-body">{{ number_format($material->average_rating, 1) }}</strong>
                                            <span>({{ $material->reviews_count }} ulasan)</span>
                                        @else
                                            <i class="bi bi-star text-secondary me-1" aria-hidden="true"></i>Belum ada ulasan
                                        @endif
                                    </span>
                                </div>
                            </div>

                            {{-- Kuis hanya untuk tamu (diarahkan ke login) dan role user; admin tidak dapat mengerjakan. --}}
                            @if ($quiz && (auth()->guest() || auth()->user()->isUser()))
                                <div class="flex-shrink-0 text-md-end">
                                    @if ($quizLocked)
                                        <button type="button" class="btn btn-secondary" disabled aria-describedby="quizLockedHelp" dusk="quiz-button">
                                            <i class="bi bi-lock-fill me-1" aria-hidden="true"></i>Mulai Kuis
                                        </button>
                                        <div id="quizLockedHelp" class="small text-secondary mt-1" dusk="quiz-locked-help">
                                            Selesaikan video untuk membuka kuis.
                                        </div>
                                    @else
                                        <a href="{{ route('quizzes.show', $quiz) }}" class="btn btn-primary" dusk="quiz-button">
                                            <i class="bi bi-patch-question me-1" aria-hidden="true"></i>Mulai Kuis
                                        </a>
                                        @if ($lastAttempt)
                                            <div class="small text-secondary mt-1" dusk="quiz-last-score">
                                                Nilai terakhir: <strong class="text-body">{{ rtrim(rtrim(number_format((float) $lastAttempt->score, 2, ',', '.'), '0'), ',') }}</strong>
                                                · <a href="{{ route('quizzes.result', $lastAttempt) }}" class="text-decoration-none">Lihat hasil</a>
                                            </div>
                                        @endif
                                    @endif
                                </div>
                            @endif
                        </div>

                        <hr>

                        <h2 class="h5 fw-bold mb-3">Deskripsi Materi</h2>
                        <div class="text-body" style="white-space: pre-line;" dusk="description">{{ $material->description }}</div>

                        <div class="mt-4 pt-3 border-top small text-secondary">
                            <i class="bi bi-link-45deg me-1" aria-hidden="true"></i>Jika video tidak tampil di atas, buka langsung melalui tautan:
                            <a href="{{ $material->video_url }}" target="_blank" rel="noopener" class="text-break">{{ $material->video_url }}</a>
                        </div>
                    </div>
                </div>

                <div class="col-12 col-lg-4">
                    <div class="card p-3 p-md-4" dusk="reviews">
                        <div class="d-flex align-items-center justify-content-between mb-3">
                            <h2 class="h5 fw-bold mb-0">Rating &amp; Ulasan</h2>
                            @if ($material->average_rating !== null)
                                <span class="badge text-bg-warning">
                                    <i class="bi bi-star-fill me-1" aria-hidden="true"></i>{{ number_format($material->average_rating, 1) }} / 5.0
                                </span>
                            @endif
                        </div>

                        @if ($material->reviews->isEmpty())
                            <div class="text-center text-secondary py-4">
                                <i class="bi bi-chat-square-text fs-2 d-block mb-2" aria-hidden="true"></i>
                                <p class="small mb-0">Belum ada ulasan</p>
                            </div>
                        @else
                            <div class="d-flex flex-column gap-3">
                                @foreach ($material->reviews as $review)
                                    <div class="border-bottom pb-3">
                                        <div class="d-flex align-items-center justify-content-between mb-1">
                                            <span class="fw-semibold small">{{ $review->user?->name ?? 'Pengguna' }}</span>
                                            <span class="text-warning small">
                                                @for ($i = 1; $i <= 5; $i++)
                                                    <i class="bi bi-star{{ $i <= $review->rating ? '-fill' : '' }}" aria-hidden="true"></i>
                                                @endfor
                                            </span>
                                        </div>
                                        @if ($review->review_text)
                                            <p class="small text-secondary mb-1">{{ $review->review_text }}</p>
                                        @endif
                                        <span class="text-secondary" style="font-size: 0.75rem;">
                                            {{ $review->created_at?->format('d M Y') }}
                                        </span>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection
