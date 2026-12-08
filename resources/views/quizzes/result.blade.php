@extends('layouts.app')

@section('title', 'Hasil Kuis · '.$attempt->quiz->title)

@section('content')
    @php
        $quiz = $attempt->quiz;
        $material = $quiz->material;
        $backUrl = $material && ! $material->trashed() ? route('materials.show', $material) : route('materials.index');
        $scoreValue = (float) $attempt->score;
        $score = rtrim(rtrim(number_format($scoreValue, 2, ',', '.'), '0'), ',');
        $canRetry = ! $quiz->trashed() && (! $material || $material->isVisible());
        $total = $attempt->correct_count + $attempt->incorrect_count;
        $forceImmediateOpen = $errors->has('rating_option_id') || session()->has('force_open_rating_modal');

        [$tone, $icon, $headline, $message] = match (true) {
            $scoreValue >= 80 => ['success', 'trophy-fill', 'Luar biasa!', 'Pemahamanmu terhadap materi ini sudah sangat baik.'],
            $scoreValue >= 60 => ['primary', 'hand-thumbs-up-fill', 'Bagus!', 'Sedikit lagi menuju sempurna. Pelajari soal yang masih salah.'],
            default => ['warning', 'lightbulb-fill', 'Terus belajar!', 'Tonton ulang materinya, lalu coba kerjakan kuis sekali lagi.'],
        };
    @endphp

    <section class="py-4 py-lg-5 bg-body-tertiary">
        <div class="container" style="max-width: 860px;">
            <div class="card border-0 shadow-sm mb-4 overflow-hidden">
                <div class="card-body p-4 p-md-5 text-center">
                    <div class="small text-secondary text-uppercase fw-semibold mb-1" style="letter-spacing: .05em;">Hasil Kuis</div>
                    <h1 class="h4 fw-bold mb-4">{{ $quiz->title }}</h1>

                    <div class="quiz-score-ring mx-auto mb-3" style="--score: {{ min(100, max(0, $scoreValue)) }}; --ring-color: var(--bs-{{ $tone }});"
                         role="img" aria-label="Skor {{ $score }} dari 100">
                        <div class="quiz-score-inner">
                            <div class="fs-1 fw-bold lh-1 text-{{ $tone === 'warning' ? 'body' : $tone }}" dusk="result-score">{{ $score }}</div>
                            <div class="small text-secondary">dari 100</div>
                        </div>
                    </div>

                    <div class="fw-bold fs-5 mb-1">
                        <i class="bi bi-{{ $icon }} text-{{ $tone }} me-1" aria-hidden="true"></i>{{ $headline }}
                    </div>
                    <p class="text-secondary mb-0">{{ $message }}</p>
                </div>

                <div class="card-footer bg-white p-0">
                    <div class="row g-0 text-center">
                        <div class="col-4 py-3 border-end">
                            <div class="small text-secondary"><i class="bi bi-check-circle-fill text-success me-1" aria-hidden="true"></i>Benar</div>
                            <strong class="fs-4" dusk="result-correct">{{ $attempt->correct_count }}</strong>
                        </div>
                        <div class="col-4 py-3 border-end">
                            <div class="small text-secondary"><i class="bi bi-x-circle-fill text-danger me-1" aria-hidden="true"></i>Salah</div>
                            <strong class="fs-4" dusk="result-incorrect">{{ $attempt->incorrect_count }}</strong>
                        </div>
                        <div class="col-4 py-3">
                            <div class="small text-secondary"><i class="bi bi-list-ol me-1" aria-hidden="true"></i>Total Soal</div>
                            <strong class="fs-4">{{ $total }}</strong>
                        </div>
                    </div>
                    @if ($attempt->completed_at)
                        <div class="text-center small text-secondary border-top py-2">
                            <i class="bi bi-calendar-check me-1" aria-hidden="true"></i>Selesai {{ $attempt->completed_at->format('d M Y, H:i') }}
                        </div>
                    @endif
                </div>
            </div>

            @if ($material && $ratingQuestion && $ratingEligibility)
                @if (! $ratingEligibility['eligible'])
                    <div class="card border-0 shadow-sm mb-4" dusk="quiz-result-rating-locked">
                        <div class="card-body p-3 p-md-4 d-flex align-items-start gap-2 small text-secondary">
                            <i class="bi bi-lock-fill mt-1 flex-shrink-0" aria-hidden="true"></i>
                            <div>
                                <div class="fw-semibold text-body mb-1">Rating materi belum terbuka</div>
                                <div>{{ $ratingEligibility['reason'] }}</div>
                            </div>
                        </div>
                    </div>
                @elseif ($userReview === null)
                    <div class="alert alert-info border-0 shadow-sm d-flex align-items-center gap-2 small mb-4" role="status" dusk="quiz-result-scroll-hint">
                        <i class="bi bi-arrow-down-circle-fill flex-shrink-0" aria-hidden="true"></i>
                        <span>Tinjau ringkasan hasil kuis hingga bagian akhir — pop-up rating rekomendasi wajib akan muncul otomatis setelah selesai.</span>
                    </div>
                @endif
            @endif

            <div class="d-flex align-items-center justify-content-between mb-3">
                <h2 class="h5 fw-bold mb-0">Ringkasan Jawaban</h2>
                @if ($answers->isNotEmpty())
                    <span class="small text-secondary">{{ $answers->count() }} soal</span>
                @endif
            </div>

            @if ($answers->isEmpty())
                <div class="card border-0 shadow-sm p-4 text-center text-secondary small mb-4">
                    <i class="bi bi-journal-x fs-3 d-block mb-2" aria-hidden="true"></i>
                    Rincian jawaban tidak tersedia untuk percobaan ini.
                </div>
            @else
                @foreach ($answers as $answer)
                    @php($correctOption = $answer->question?->options->firstWhere('is_correct', true))
                    <div @class([
                            'card border-0 shadow-sm mb-3 overflow-hidden quiz-result-card',
                            'is-correct' => $answer->is_correct,
                            'is-wrong' => ! $answer->is_correct,
                        ]) dusk="result-question-{{ $loop->iteration }}">
                        <div class="card-header bg-white d-flex align-items-center justify-content-between gap-2 px-3 px-md-4 py-3">
                            <h3 class="h6 fw-bold mb-0">
                                <span class="badge rounded-pill {{ $answer->is_correct ? 'bg-success-subtle text-success-emphasis border border-success-subtle' : 'bg-danger-subtle text-danger-emphasis border border-danger-subtle' }} me-2">{{ $loop->iteration }}</span>Soal {{ $loop->iteration }}
                            </h3>
                            @if ($answer->is_correct)
                                <span class="badge rounded-pill bg-success-subtle text-success-emphasis border border-success-subtle"><i class="bi bi-check-lg me-1" aria-hidden="true"></i>Benar</span>
                            @else
                                <span class="badge rounded-pill bg-danger-subtle text-danger-emphasis border border-danger-subtle"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Salah</span>
                            @endif
                        </div>
                        <div class="card-body px-3 px-md-4">
                            <p class="fw-medium mb-3" style="white-space: pre-line;">{{ $answer->question?->question_text }}</p>

                            <div class="d-grid gap-2">
                                <div @class([
                                        'd-flex align-items-start gap-2 rounded-3 border px-3 py-2',
                                        'border-success-subtle bg-success-subtle' => $answer->is_correct,
                                        'border-danger-subtle bg-danger-subtle' => ! $answer->is_correct,
                                    ])>
                                    <i @class([
                                        'bi mt-1',
                                        'bi-check-circle-fill text-success' => $answer->is_correct,
                                        'bi-x-circle-fill text-danger' => ! $answer->is_correct,
                                    ]) aria-hidden="true"></i>
                                    <div>
                                        <div class="small text-secondary">Jawabanmu</div>
                                        @if ($answer->selectedOption)
                                            <div class="fw-medium">{{ $answer->selectedOption->option_text }}</div>
                                        @else
                                            <em class="text-secondary">Tidak dijawab</em>
                                        @endif
                                    </div>
                                </div>

                                @unless ($answer->is_correct)
                                    <div class="d-flex align-items-start gap-2 rounded-3 border border-success-subtle px-3 py-2">
                                        <i class="bi bi-check-circle text-success mt-1" aria-hidden="true"></i>
                                        <div>
                                            <div class="small text-secondary">Jawaban benar</div>
                                            <div class="fw-medium">{{ $correctOption?->option_text ?? '—' }}</div>
                                        </div>
                                    </div>
                                @endunless
                            </div>
                        </div>
                    </div>
                @endforeach
            @endif

            <div id="quiz-result-end-sentinel" data-rating-scroll-sentinel="quizResultRatingModal" dusk="quiz-result-end-sentinel" aria-hidden="true"></div>

            <div class="card border-0 shadow-sm mt-4">
                <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <a href="{{ $backUrl }}" class="btn btn-outline-secondary" dusk="back-to-material">
                        <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Kembali ke Materi
                    </a>
                    <div class="d-flex flex-wrap gap-2">
                        @if ($material && $ratingQuestion && ($ratingEligibility['eligible'] ?? false))
                            <button
                                type="button"
                                class="btn btn-outline-primary"
                                data-bs-toggle="modal"
                                data-bs-target="#quizResultRatingModal"
                                dusk="open-rating-modal"
                            >
                                <i class="bi bi-star-fill text-warning me-1" aria-hidden="true"></i>{{ $userReview ? 'Ubah Rating' : 'Beri Rating Materi' }}
                            </button>
                        @endif
                        @if ($canRetry)
                            <a href="{{ route('quizzes.show', $quiz) }}" class="btn btn-primary px-4" dusk="retry-quiz">
                                <i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>Ulangi Kuis
                            </a>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </section>

    @if ($material && $ratingQuestion && ($ratingEligibility['eligible'] ?? false))
        @include('partials.material-rating-modal', [
            'modalId' => 'quizResultRatingModal',
            'material' => $material,
            'ratingQuestion' => $ratingQuestion,
            'userReview' => $userReview,
            'fromAttempt' => $attempt->id,
            'idPrefix' => 'result-rating-option',
            'autoOpen' => $forceImmediateOpen,
            'openOnScrollEnd' => $userReview === null && ! $forceImmediateOpen,
        ])
    @endif
@endsection

@push('scripts')
    <style>
        .quiz-score-ring {
            width: 168px; height: 168px; border-radius: 50%; padding: 12px;
            background: conic-gradient(var(--ring-color) calc(var(--score) * 1%), var(--bs-secondary-bg) 0);
        }
        .quiz-score-inner {
            width: 100%; height: 100%; border-radius: 50%; background: var(--bs-body-bg);
            display: flex; flex-direction: column; align-items: center; justify-content: center;
        }
        .quiz-result-card.is-correct { border-left: 4px solid var(--bs-success) !important; }
        .quiz-result-card.is-wrong { border-left: 4px solid var(--bs-danger) !important; }
    </style>
@endpush
