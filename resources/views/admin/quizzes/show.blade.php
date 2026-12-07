@extends('layouts.panel')

@section('title', $quiz->title)
@section('page-title', 'Manajemen Kuis · Detail Kuis')

@section('content')
    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
        <div>
            <div class="text-secondary small mb-1">
                Dibuat {{ $quiz->created_at?->format('d M Y, H:i') }}
                · Diubah {{ $quiz->updated_at?->format('d M Y, H:i') }}
                oleh <strong dusk="quiz-creator">{{ $quiz->creator?->name ?? 'Admin' }}</strong>
            </div>
            <h2 class="h4 fw-bold mb-0">{{ $quiz->title }}</h2>
        </div>

        <div class="d-flex flex-wrap gap-2 align-self-start align-self-md-center">
            @can('update', $quiz)
                <a href="{{ route('admin.quizzes.edit', $quiz) }}" class="btn btn-primary" dusk="quiz-edit-button">
                    <i class="bi bi-pencil me-1" aria-hidden="true"></i>Ubah Kuis
                </a>
            @endcan
            <a href="{{ route('admin.quizzes.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Kembali ke Daftar
            </a>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-12 col-xl-8">
            <div class="card p-3 p-md-4 mb-4">
                <h3 class="h6 fw-bold mb-3">Deskripsi Kuis</h3>
                @if (filled($quiz->description))
                    <div style="white-space: pre-line;">{{ $quiz->description }}</div>
                @else
                    <p class="text-secondary small mb-0">Tidak ada deskripsi.</p>
                @endif
            </div>

            <div class="card overflow-hidden">
                <div class="p-3 p-md-4 border-bottom">
                    <h3 class="h6 fw-bold mb-0">Daftar Soal ({{ $quiz->questions_count }})</h3>
                </div>
                @if ($quiz->questions->isEmpty())
                    <div class="p-4 text-center text-secondary small">Kuis ini belum memiliki soal.</div>
                @else
                    <ol class="list-group list-group-flush" dusk="quiz-question-list">
                        @foreach ($quiz->questions as $question)
                            <li class="list-group-item p-3 p-md-4" dusk="quiz-question-{{ $loop->iteration }}">
                                <div class="fw-semibold mb-1">Soal {{ $loop->iteration }}</div>
                                <div class="mb-3" style="white-space: pre-line;">{{ $question->question_text }}</div>
                                <ul class="list-unstyled mb-0">
                                    @foreach ($question->options as $option)
                                        <li @class([
                                                'd-flex align-items-start gap-2 rounded px-2 py-1 mb-1',
                                                'bg-success-subtle border border-success-subtle fw-medium' => $option->is_correct,
                                            ])
                                            @if ($option->is_correct) dusk="answer-key" @endif>
                                            @if ($option->is_correct)
                                                <i class="bi bi-check-circle-fill text-success mt-1" aria-hidden="true"></i>
                                            @else
                                                <i class="bi bi-circle text-secondary mt-1" aria-hidden="true"></i>
                                            @endif
                                            <span class="text-secondary">{{ chr(64 + $loop->iteration) }}.</span>
                                            <span class="flex-grow-1">{{ $option->option_text }}</span>
                                            @if ($option->is_correct)
                                                <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle">Kunci</span>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </div>
        </div>

        <div class="col-12 col-xl-4">
            <div class="card p-3 p-md-4 mb-4">
                <h3 class="h6 fw-bold mb-3">Materi Terkait</h3>
                <div class="small">@include('admin.quizzes._material-label', ['quiz' => $quiz, 'link' => true])</div>
            </div>

            <div class="card p-3 p-md-4" dusk="quiz-stats">
                <h3 class="h6 fw-bold mb-3">Ringkasan Nilai</h3>
                @if ($stats['attempts'] === 0)
                    <p class="text-secondary small mb-0">Belum ada percobaan.</p>
                @else
                    <dl class="row small mb-0">
                        <dt class="col-7 text-secondary">Jumlah Percobaan</dt>
                        <dd class="col-5 text-end fw-semibold" dusk="stat-attempts">{{ $stats['attempts'] }}</dd>

                        <dt class="col-7 text-secondary">Peserta Unik</dt>
                        <dd class="col-5 text-end fw-semibold" dusk="stat-participants">{{ $stats['participants'] }}</dd>

                        <dt class="col-7 text-secondary mb-0">Rata-rata Nilai</dt>
                        <dd class="col-5 text-end fw-semibold mb-0" dusk="stat-average">{{ number_format($stats['average'], 1, ',', '.') }}</dd>
                    </dl>
                @endif
            </div>
        </div>
    </div>
@endsection
