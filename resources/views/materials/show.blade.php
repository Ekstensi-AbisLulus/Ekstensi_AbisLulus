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
                    @php
                        $embedBaseUrl = $material->videoEmbedUrl();
                        $tracksVideoProgress = auth()->check() && auth()->user()->isUser() && $embedBaseUrl !== null;
                        $isYoutubeVideo = $material->youtubeVideoId() !== null;
                        $embedSrc = $embedBaseUrl;

                        if ($tracksVideoProgress && $isYoutubeVideo) {
                            $embedSrc = $embedBaseUrl.'?enablejsapi=1&rel=0&playsinline=1&origin='.urlencode(request()->getSchemeAndHttpHost());
                        }

                        $initialWatched = (int) ($materialProgress?->max_watched_seconds ?? 0);
                        $progressDuration = (int) ($materialProgress?->duration_seconds ?? $material->duration_seconds ?? 0);
                        $videoCompleted = (bool) ($materialProgress?->isCompleted() ?? false);
                        $progressPercent = $materialProgress?->percent() ?? 0;
                    @endphp

                    <div class="card p-3 p-md-4 mb-4">
                        @if ($embedSrc)
                            <div class="ratio ratio-16x9 rounded overflow-hidden bg-dark mb-3">
                                <iframe
                                    id="material-video-player"
                                    dusk="video-embed"
                                    src="{{ $embedSrc }}"
                                    title="Video {{ $material->title }}"
                                    allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                                    allowfullscreen
                                ></iframe>
                            </div>
                        @endif

                        @if ($tracksVideoProgress)
                            <div
                                class="border rounded-3 p-3 bg-body-tertiary mb-3"
                                data-video-progress-tracker
                                data-progress-url="{{ route('materials.progress.update', $material) }}"
                                data-is-youtube="{{ $isYoutubeVideo ? 'true' : 'false' }}"
                                data-iframe-id="material-video-player"
                                data-initial-watched="{{ $initialWatched }}"
                                data-duration="{{ $progressDuration }}"
                                data-completed="{{ $videoCompleted ? 'true' : 'false' }}"
                                data-has-quiz="{{ $quiz ? 'true' : 'false' }}"
                                data-quiz-url="{{ $quiz ? route('quizzes.show', $quiz) : '' }}"
                                dusk="video-progress-panel"
                            >
                                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                                    <div class="d-flex align-items-center gap-2 small">
                                        <span class="fw-semibold">Progres Menonton</span>
                                        <span
                                            class="badge {{ $videoCompleted ? 'bg-success-subtle text-success-emphasis border border-success-subtle' : 'bg-primary-subtle text-primary-emphasis border border-primary-subtle' }}"
                                            data-progress-badge
                                            dusk="video-progress-badge"
                                        >
                                            @if ($videoCompleted)
                                                <i class="bi bi-check-circle-fill me-1" aria-hidden="true"></i>Selesai ditonton
                                            @else
                                                <i class="bi bi-play-circle me-1" aria-hidden="true"></i>Sedang ditonton
                                            @endif
                                        </span>
                                    </div>
                                    <div class="small text-secondary d-flex align-items-center gap-2">
                                        @if ($progressDuration > 0)
                                            <span data-progress-time>
                                                {{ \App\Models\LearningMaterial::formatDuration($videoCompleted ? $progressDuration : min($initialWatched, $progressDuration)) }}
                                                / {{ \App\Models\LearningMaterial::formatDuration($progressDuration) }}
                                            </span>
                                        @endif
                                        <strong class="text-body" data-progress-percent dusk="video-progress-percent">{{ $progressPercent }}%</strong>
                                    </div>
                                </div>

                                <div class="progress" style="height: 8px;" role="progressbar" aria-label="Progres menonton video">
                                    <div
                                        class="progress-bar {{ $videoCompleted ? 'bg-success' : 'bg-primary' }}"
                                        style="width: {{ $progressPercent }}%;"
                                        aria-valuenow="{{ $progressPercent }}"
                                        aria-valuemin="0"
                                        aria-valuemax="100"
                                        data-progress-bar
                                    ></div>
                                </div>

                                @if ($isYoutubeVideo)
                                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-2">
                                        <div class="d-flex flex-wrap gap-2">
                                            <button
                                                type="button"
                                                class="btn btn-outline-secondary btn-sm py-0 px-2"
                                                data-rewind-btn
                                                dusk="video-rewind-button"
                                                disabled
                                            >
                                                <i class="bi bi-skip-backward-fill me-1" aria-hidden="true"></i>Mundur 10 detik
                                            </button>
                                            <button
                                                type="button"
                                                class="btn btn-outline-secondary btn-sm py-0 px-2"
                                                data-restart-btn
                                                dusk="video-restart-button"
                                                disabled
                                            >
                                                <i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>Ulang dari awal
                                            </button>
                                        </div>
                                        <span class="small text-secondary">
                                            <i class="bi bi-shield-lock me-1" aria-hidden="true"></i>Kecepatan maks. 1x · bebas mundur untuk review ulang
                                        </span>
                                    </div>
                                @elseif (! $videoCompleted)
                                    <div class="small text-secondary mt-2">
                                        <i class="bi bi-shield-lock me-1" aria-hidden="true"></i>
                                        Tonton video hingga selesai untuk membuka kuis dan rating materi.
                                    </div>
                                @endif

                                <div class="alert alert-warning py-2 px-3 small mt-2 mb-0 d-none" role="alert" data-skip-warning dusk="video-skip-warning">
                                    <i class="bi bi-exclamation-triangle-fill me-1" aria-hidden="true"></i>
                                    <span data-skip-warning-text>Video tidak dapat dipercepat atau dilewati maju. Anda tetap dapat memundurkan video untuk menyimak atau review ulang.</span>
                                </div>

                                <div class="alert alert-success py-2 px-3 small mt-2 mb-0 d-none" role="status" data-completed-notice dusk="video-completed-notice"></div>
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
                                            <span>({{ $material->reviews_count }} rating)</span>
                                        @else
                                            <i class="bi bi-star text-secondary me-1" aria-hidden="true"></i>Belum ada rating
                                        @endif
                                    </span>
                                </div>
                            </div>

                            {{-- Kuis hanya untuk tamu (diarahkan ke login) dan role user; admin tidak dapat mengerjakan. --}}
                            @if ($quiz && (auth()->guest() || auth()->user()->isUser()))
                                <div class="flex-shrink-0 text-md-end" data-quiz-action-wrapper>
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
                    @php
                        $maxRatingScale = max(5, (int) ($ratingQuestion->options->max('score') ?? 5));
                        $canRateMaterial = auth()->check() && auth()->user()->isUser() && ($ratingEligibility['eligible'] ?? false);
                    @endphp

                    <div class="card p-3 p-md-4" dusk="reviews">
                        <div class="d-flex align-items-center justify-content-between mb-3">
                            <h2 class="h5 fw-bold mb-0">Rating Pengguna</h2>
                            @if ($material->average_rating !== null)
                                <span class="badge text-bg-warning">
                                    <i class="bi bi-star-fill me-1" aria-hidden="true"></i>{{ number_format($material->average_rating, 1) }} / {{ number_format($maxRatingScale, 1) }}
                                </span>
                            @endif
                        </div>

                        <div class="mb-3 pb-3 border-bottom" dusk="rating-action-area">
                            @if ($canRateMaterial)
                                <button
                                    type="button"
                                    class="btn btn-primary btn-sm w-100"
                                    data-bs-toggle="modal"
                                    data-bs-target="#materialRatingModal"
                                    dusk="open-rating-modal"
                                >
                                    <i class="bi bi-star me-1" aria-hidden="true"></i>{{ $userReview ? 'Ubah Rating Saya' : 'Beri Rating Materi' }}
                                </button>
                            @elseif (auth()->check() && auth()->user()->isUser())
                                <div class="alert alert-light border small text-secondary mb-2" role="status" dusk="rating-locked">
                                    <i class="bi bi-lock-fill me-1 text-secondary" aria-hidden="true"></i>
                                    {{ $ratingEligibility['reason'] ?? 'Selesaikan materi untuk membuka form rating.' }}
                                </div>

                                <ul class="list-unstyled small mb-0 d-flex flex-column gap-1" dusk="rating-requirements">
                                    <li class="d-flex align-items-center gap-2">
                                        <i class="bi {{ ($ratingEligibility['video_completed'] ?? false) ? 'bi-check-circle-fill text-success' : 'bi-circle text-secondary' }}" aria-hidden="true"></i>
                                        <span class="{{ ($ratingEligibility['video_completed'] ?? false) ? 'text-body' : 'text-secondary' }}">
                                            Tonton video hingga bagian akhir
                                        </span>
                                    </li>
                                    @if ($ratingEligibility['has_quiz'] ?? false)
                                        <li class="d-flex align-items-center gap-2">
                                            <i class="bi {{ ($ratingEligibility['quiz_passed'] ?? false) ? 'bi-check-circle-fill text-success' : 'bi-circle text-secondary' }}" aria-hidden="true"></i>
                                            <span class="{{ ($ratingEligibility['quiz_passed'] ?? false) ? 'text-body' : 'text-secondary' }}">
                                                Selesaikan kuis dengan skor minimal {{ $ratingEligibility['min_quiz_score'] }}
                                            </span>
                                        </li>
                                    @endif
                                </ul>
                            @elseif (auth()->check())
                                <div class="alert alert-light border small text-secondary mb-0" role="status" dusk="rating-role-restricted">
                                    <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
                                    Rating materi hanya dapat diisi oleh akun <strong>Pengguna</strong>.
                                </div>
                            @else
                                <a href="{{ route('login') }}" class="btn btn-outline-primary btn-sm w-100" dusk="rating-login-prompt">
                                    <i class="bi bi-box-arrow-in-right me-1" aria-hidden="true"></i>Masuk sebagai Pengguna untuk Memberi Rating
                                </a>
                            @endif
                        </div>

                        @if ($material->reviews->isEmpty())
                            <div class="text-center text-secondary py-4">
                                <i class="bi bi-star fs-2 d-block mb-2" aria-hidden="true"></i>
                                <p class="small mb-0">Belum ada rating</p>
                            </div>
                        @else
                            <div class="d-flex flex-column gap-3">
                                @foreach ($material->reviews as $review)
                                    <div class="border-bottom pb-3">
                                        <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
                                            <span class="fw-semibold small">{{ $review->user?->name ?? 'Pengguna' }}</span>
                                            <span class="text-warning small text-nowrap">
                                                @if ($review->rating <= 5)
                                                    @for ($i = 1; $i <= 5; $i++)
                                                        <i class="bi bi-star{{ $i <= $review->rating ? '-fill' : '' }}" aria-hidden="true"></i>
                                                    @endfor
                                                @else
                                                    <i class="bi bi-star-fill" aria-hidden="true"></i>
                                                    <strong class="text-body">{{ $review->rating }}</strong>
                                                @endif
                                            </span>
                                        </div>
                                        @if ($review->ratingOption)
                                            <div class="mb-1">
                                                <span class="badge bg-primary-subtle text-primary-emphasis border border-primary-subtle fw-normal">
                                                    {{ $review->ratingOption->score }} · {{ $review->ratingOption->label }}
                                                </span>
                                            </div>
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

    @if ($canRateMaterial)
        @include('partials.material-rating-modal', [
            'modalId' => 'materialRatingModal',
            'material' => $material,
            'ratingQuestion' => $ratingQuestion,
            'userReview' => $userReview,
            'autoOpen' => $userReview === null || $errors->has('rating_option_id'),
        ])
    @endif
@endsection
