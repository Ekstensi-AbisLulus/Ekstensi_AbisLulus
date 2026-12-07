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
            @can('delete', $quiz)
                <button type="button" class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#deleteQuizModal" dusk="quiz-delete-button">
                    <i class="bi bi-trash me-1" aria-hidden="true"></i>Hapus Kuis
                </button>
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

                        <dt class="col-7 text-secondary">Jumlah Peserta (Orang)</dt>
                        <dd class="col-5 text-end fw-semibold" dusk="stat-participants">{{ $stats['participants'] }}</dd>

                        <dt class="col-7 text-secondary mb-0">Rata-rata Nilai</dt>
                        <dd class="col-5 text-end fw-semibold mb-0" dusk="stat-average">{{ number_format($stats['average'], 1, ',', '.') }}</dd>
                    </dl>
                @endif
            </div>
        </div>
    </div>

    <div class="card overflow-hidden mt-4" id="percobaan" dusk="quiz-attempts">
        <div class="p-3 p-md-4 border-bottom d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
            <div>
                <h3 class="h6 fw-bold mb-1">Daftar Percobaan</h3>
                <p class="text-secondary small mb-0">Nilai dan jawaban setiap peserta yang sudah menyelesaikan kuis.</p>
            </div>
            <form method="GET" action="{{ route('admin.quizzes.show', $quiz) }}#percobaan" class="d-flex gap-2">
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-white"><i class="bi bi-search text-secondary" aria-hidden="true"></i></span>
                    <input type="search" name="search" value="{{ $search }}" placeholder="Cari nama peserta..." aria-label="Cari nama peserta" class="form-control" dusk="attempt-search-input">
                </div>
                <button type="submit" class="btn btn-sm btn-primary" dusk="attempt-search-button">Cari</button>
                @if ($search !== '')
                    <a href="{{ route('admin.quizzes.show', $quiz) }}#percobaan" class="btn btn-sm btn-outline-secondary">Reset</a>
                @endif
            </form>
        </div>

        @if ($attempts->isEmpty())
            <div class="p-5 text-center text-secondary" dusk="attempts-empty-state">
                <i class="bi bi-people fs-1 d-block mb-2" aria-hidden="true"></i>
                @if ($search !== '')
                    <h4 class="h6 fw-semibold text-body mb-1">Peserta tidak ditemukan</h4>
                    <p class="small mb-0">Tidak ada peserta dengan nama yang memuat <strong>"{{ $search }}"</strong>.</p>
                @else
                    <h4 class="h6 fw-semibold text-body mb-1">Belum ada percobaan</h4>
                    <p class="small mb-0">Percobaan peserta akan muncul di sini setelah kuis dikerjakan.</p>
                @endif
            </div>
        @else
            <div class="table-responsive">
                <table class="table align-middle mb-0" dusk="attempts-table">
                    <thead class="table-light">
                        <tr>
                            <th scope="col" class="ps-4">Peserta</th>
                            <th scope="col">Percobaan</th>
                            <th scope="col">Nilai</th>
                            <th scope="col">Benar / Salah</th>
                            <th scope="col">Selesai</th>
                            <th scope="col" class="text-end pe-4">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($attempts as $attempt)
                            @php
                                $scoreValue = (float) $attempt->score;
                                $tone = $scoreValue >= 80 ? 'success' : ($scoreValue >= 60 ? 'warning' : 'danger');
                            @endphp
                            <tr dusk="attempt-row-{{ $attempt->id }}">
                                <td class="ps-4 fw-semibold">{{ $attempt->user?->name ?? 'Pengguna dihapus' }}</td>
                                <td>ke-{{ $attempt->attempt_number }}</td>
                                <td>
                                    <span class="badge bg-{{ $tone }}-subtle text-{{ $tone }}-emphasis border border-{{ $tone }}-subtle">{{ rtrim(rtrim(number_format($scoreValue, 2, ',', '.'), '0'), ',') }}</span>
                                </td>
                                <td class="small">
                                    <span class="text-nowrap"><i class="bi bi-check-circle-fill text-success" aria-hidden="true"></i> {{ $attempt->correct_count }} benar</span>
                                    · <span class="text-nowrap"><i class="bi bi-x-circle-fill text-danger" aria-hidden="true"></i> {{ $attempt->incorrect_count }} salah</span>
                                </td>
                                <td class="text-secondary small">{{ $attempt->completed_at?->format('d M Y, H:i') }}</td>
                                <td class="text-end pe-4">
                                    <a href="{{ route('admin.quizzes.attempts.show', [$quiz, $attempt]) }}" class="btn btn-sm btn-outline-primary text-nowrap" dusk="attempt-view-{{ $attempt->id }}">
                                        <i class="bi bi-eye me-1" aria-hidden="true"></i>Lihat Jawaban
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($attempts->hasPages())
                <div class="p-3 border-top">
                    {{ $attempts->fragment('percobaan')->links() }}
                </div>
            @endif
        @endif
    </div>

    @can('delete', $quiz)
        @include('admin.quizzes._delete-modal', ['quiz' => $quiz, 'modalId' => 'deleteQuizModal', 'attemptsCount' => $stats['attempts']])
    @endcan
@endsection
