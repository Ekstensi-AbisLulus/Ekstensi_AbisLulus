@extends('layouts.panel')

@section('title', 'Jawaban Peserta · '.$quiz->title)
@section('page-title', 'Manajemen Kuis · Jawaban Peserta')

@section('content')
    @php
        $scoreValue = (float) $attempt->score;
        $score = rtrim(rtrim(number_format($scoreValue, 2, ',', '.'), '0'), ',');
        $tone = $scoreValue >= 80 ? 'success' : ($scoreValue >= 60 ? 'warning' : 'danger');
        $soft = fn (string $color) => "bg-{$color}-subtle text-{$color}-emphasis border border-{$color}-subtle";
    @endphp

    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
        <div>
            <div class="text-secondary small mb-1">Jawaban Peserta</div>
            <h2 class="h4 fw-bold mb-0">{{ $quiz->title }}</h2>
        </div>
        <a href="{{ route('admin.quizzes.show', $quiz) }}#percobaan" class="btn btn-outline-secondary align-self-start align-self-md-center" dusk="back-to-quiz">
            <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Kembali ke Detail Kuis
        </a>
    </div>

    <div class="card p-3 p-md-4 mb-4" dusk="attempt-summary">
        <div class="row g-3 align-items-center">
            <div class="col-12 col-md-5">
                <div class="small text-secondary">Peserta</div>
                <div class="fs-5 fw-bold" dusk="attempt-participant">{{ $attempt->user?->name ?? 'Pengguna dihapus' }}</div>
                <div class="small text-secondary">Percobaan ke-{{ $attemptNumber }}</div>
            </div>
            <div class="col-6 col-md-2">
                <div class="small text-secondary">Nilai</div>
                <span class="badge fs-5 {{ $soft($tone) }}" dusk="attempt-score">{{ $score }}</span>
            </div>
            <div class="col-6 col-md-2">
                <div class="small text-secondary">Benar / Salah</div>
                <div class="fw-semibold">
                    <i class="bi bi-check-circle-fill text-success" aria-hidden="true"></i> <span dusk="attempt-correct">{{ $attempt->correct_count }}</span>
                    · <i class="bi bi-x-circle-fill text-danger" aria-hidden="true"></i> <span dusk="attempt-incorrect">{{ $attempt->incorrect_count }}</span>
                </div>
            </div>
            <div class="col-12 col-md-3 small">
                <div><span class="text-secondary">Mulai:</span> {{ $attempt->started_at?->format('d M Y, H:i') ?? '—' }}</div>
                <div><span class="text-secondary">Selesai:</span> {{ $attempt->completed_at?->format('d M Y, H:i') }}</div>
            </div>
        </div>
    </div>

    <h3 class="h6 fw-bold mb-3">Rincian Jawaban</h3>

    @if ($answers->isEmpty())
        <div class="card p-4 text-center text-secondary small" dusk="attempt-no-details">
            <i class="bi bi-journal-x fs-3 d-block mb-2" aria-hidden="true"></i>
            Rincian jawaban tidak tersedia untuk percobaan ini.
        </div>
    @else
        @foreach ($answers as $answer)
            @php
                $question = $answer->question;
            @endphp
            <div class="card mb-3 overflow-hidden" dusk="attempt-question-{{ $loop->iteration }}">
                <div class="card-header bg-white d-flex flex-wrap align-items-center justify-content-between gap-2 px-3 px-md-4 py-3">
                    <h4 class="h6 fw-bold mb-0">Soal {{ $loop->iteration }}</h4>
                    <div class="d-flex flex-wrap gap-1">
                        @if ($answer->selected_option_id === null)
                            <span class="badge rounded-pill {{ $soft('secondary') }}"><i class="bi bi-dash-circle me-1" aria-hidden="true"></i>Tidak dijawab</span>
                        @endif
                        @if ($answer->is_correct)
                            <span class="badge rounded-pill {{ $soft('success') }}"><i class="bi bi-check-lg me-1" aria-hidden="true"></i>Benar</span>
                        @else
                            <span class="badge rounded-pill {{ $soft('danger') }}"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Salah</span>
                        @endif
                    </div>
                </div>
                <div class="card-body px-3 px-md-4">
                    @if ($question?->trashed())
                        <div class="small text-secondary mb-2" dusk="question-changed-note">
                            <i class="bi bi-clock-history me-1" aria-hidden="true"></i>Soal ini sudah diubah atau dihapus setelah percobaan. Yang tampil adalah versi saat dikerjakan.
                        </div>
                    @endif
                    <p class="fw-medium mb-3" style="white-space: pre-line;">{{ $question?->question_text ?? 'Soal tidak tersedia.' }}</p>

                    <ul class="list-unstyled mb-0">
                        @foreach ($question?->options ?? [] as $option)
                            @php
                                $isKey = $option->is_correct;
                                $isChosen = $option->id === $answer->selected_option_id;
                            @endphp
                            <li @class([
                                    'd-flex align-items-start gap-2 rounded px-2 py-1 mb-1',
                                    'bg-success-subtle' => $isKey,
                                    'bg-danger-subtle' => $isChosen && ! $isKey,
                                ])>
                                @if ($isKey)
                                    <i class="bi bi-check-circle-fill text-success mt-1" aria-hidden="true"></i>
                                @elseif ($isChosen)
                                    <i class="bi bi-x-circle-fill text-danger mt-1" aria-hidden="true"></i>
                                @else
                                    <i class="bi bi-circle text-secondary mt-1" aria-hidden="true"></i>
                                @endif
                                <span class="text-secondary">{{ chr(64 + $loop->iteration) }}.</span>
                                <span class="flex-grow-1">{{ $option->option_text }}</span>
                                @if ($isChosen)
                                    <span class="badge {{ $soft($isKey ? 'success' : 'danger') }}" dusk="chosen-option">Pilihan peserta</span>
                                @endif
                                @if ($isKey)
                                    <span class="badge {{ $soft('success') }}" dusk="key-option">Kunci</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        @endforeach
    @endif
@endsection
