@extends('layouts.app')

@section('title', 'Hasil Kuis · '.$attempt->quiz->title)

@section('content')
    @php
        $quiz = $attempt->quiz;
        $material = $quiz->material;
        $backUrl = $material && ! $material->trashed() ? route('materials.show', $material) : route('materials.index');
        $score = rtrim(rtrim(number_format((float) $attempt->score, 2, ',', '.'), '0'), ',');
        $canRetry = ! $quiz->trashed() && (! $material || $material->isVisible());
    @endphp

    <section class="py-4 py-lg-5">
        <div class="container" style="max-width: 860px;">
            <div class="card p-3 p-md-4 mb-4 text-center">
                <div class="small text-secondary mb-1">Hasil Kuis</div>
                <h1 class="h4 fw-bold mb-3">{{ $quiz->title }}</h1>

                <div class="display-4 fw-bold text-primary" dusk="result-score">{{ $score }}</div>
                <div class="text-secondary small mb-3">Skor dari 100</div>

                <div class="d-flex justify-content-center gap-4 mb-2">
                    <div>
                        <i class="bi bi-check-circle-fill text-success me-1" aria-hidden="true"></i>
                        Benar: <strong dusk="result-correct">{{ $attempt->correct_count }}</strong>
                    </div>
                    <div>
                        <i class="bi bi-x-circle-fill text-danger me-1" aria-hidden="true"></i>
                        Salah: <strong dusk="result-incorrect">{{ $attempt->incorrect_count }}</strong>
                    </div>
                </div>
                @if ($attempt->completed_at)
                    <div class="small text-secondary">Selesai {{ $attempt->completed_at->format('d M Y, H:i') }}</div>
                @endif
            </div>

            <h2 class="h5 fw-bold mb-3">Ringkasan Jawaban</h2>

            @if ($answers->isEmpty())
                <div class="card p-4 text-center text-secondary small mb-4">
                    Rincian jawaban tidak tersedia untuk percobaan ini.
                </div>
            @else
                @foreach ($answers as $answer)
                    @php($correctOption = $answer->question?->options->firstWhere('is_correct', true))
                    <div class="card p-3 p-md-4 mb-3" dusk="result-question-{{ $loop->iteration }}">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                            <span class="fw-semibold">Soal {{ $loop->iteration }}</span>
                            @if ($answer->is_correct)
                                <span class="badge text-bg-success"><i class="bi bi-check-lg me-1" aria-hidden="true"></i>Benar</span>
                            @else
                                <span class="badge text-bg-danger"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Salah</span>
                            @endif
                        </div>
                        <p class="mb-3" style="white-space: pre-line;">{{ $answer->question?->question_text }}</p>
                        <dl class="row small mb-0">
                            <dt class="col-sm-4 text-secondary fw-normal">Jawabanmu</dt>
                            <dd class="col-sm-8">
                                @if ($answer->selectedOption)
                                    {{ $answer->selectedOption->option_text }}
                                @else
                                    <em class="text-secondary">Tidak dijawab</em>
                                @endif
                            </dd>
                            <dt class="col-sm-4 text-secondary fw-normal mb-0">Jawaban benar</dt>
                            <dd class="col-sm-8 mb-0">{{ $correctOption?->option_text ?? '—' }}</dd>
                        </dl>
                    </div>
                @endforeach
            @endif

            <div class="d-flex flex-wrap justify-content-between gap-2 mt-4">
                <a href="{{ $backUrl }}" class="btn btn-outline-secondary" dusk="back-to-material">
                    <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Kembali ke Materi
                </a>
                @if ($canRetry)
                    <a href="{{ route('quizzes.show', $quiz) }}" class="btn btn-primary" dusk="retry-quiz">
                        <i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>Ulangi Kuis
                    </a>
                @endif
            </div>
        </div>
    </section>
@endsection
