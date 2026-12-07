@extends('layouts.app')

@section('title', $quiz->title)

@section('content')
    @php($backUrl = $quiz->material ? route('materials.show', $quiz->material) : route('materials.index'))

    <section class="py-4 py-lg-5 bg-body-tertiary">
        <div class="container" style="max-width: 860px;">
            <div class="card border-0 shadow-sm mb-4 overflow-hidden">
                <div class="card-body p-3 p-md-4">
                    @if ($quiz->material)
                        <span class="badge rounded-pill text-bg-light border mb-2">
                            <i class="bi bi-play-circle me-1" aria-hidden="true"></i>Materi: {{ $quiz->material->title }}
                        </span>
                    @endif
                    <h1 class="h4 fw-bold mb-2" dusk="quiz-title">{{ $quiz->title }}</h1>
                    @if (filled($quiz->description))
                        <p class="text-secondary mb-3" style="white-space: pre-line;">{{ $quiz->description }}</p>
                    @endif
                    <div class="d-flex flex-wrap gap-3 small text-secondary">
                        <span><i class="bi bi-list-ol me-1" aria-hidden="true"></i>{{ $quiz->questions->count() }} soal</span>
                        <span><i class="bi bi-info-circle me-1" aria-hidden="true"></i>Pilih satu jawaban untuk setiap soal. Soal yang tidak dijawab dihitung salah.</span>
                    </div>
                </div>
                <div class="card-footer bg-white border-top-0 px-3 px-md-4 pb-3 pt-0">
                    <div class="d-flex justify-content-between small mb-1">
                        <span class="text-secondary">Progres pengerjaan</span>
                        <span class="fw-semibold" dusk="quiz-progress-label"><span data-answered-count>0</span> dari {{ $quiz->questions->count() }} soal terjawab</span>
                    </div>
                    <div class="progress" role="progressbar" aria-label="Progres pengerjaan kuis" style="height: 6px;">
                        <div class="progress-bar" data-progress-bar style="width: 0%;"></div>
                    </div>
                </div>
            </div>

            @error('answers')
                <div class="alert alert-danger" role="alert" dusk="answers-error">{{ $message }}</div>
            @enderror

            <form method="POST" action="{{ route('quizzes.submit', $quiz) }}" id="quizAttemptForm" dusk="quiz-attempt-form">
                @csrf

                @foreach ($quiz->questions as $question)
                    @php($number = $loop->iteration)
                    <div class="card border-0 shadow-sm mb-3 quiz-question" data-question dusk="question-{{ $number }}">
                        <div class="card-header bg-white d-flex align-items-center justify-content-between gap-2 px-3 px-md-4 py-3">
                            <h2 class="h6 fw-bold mb-0" id="question-{{ $question->id }}-label">
                                <span class="badge rounded-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle me-2">{{ $number }}</span>Soal {{ $number }}
                            </h2>
                            <span class="badge rounded-pill text-bg-light border text-secondary" data-question-status>Belum dijawab</span>
                        </div>
                        <div class="card-body px-3 px-md-4">
                            <p class="mb-3 fw-medium" style="white-space: pre-line;">{{ $question->question_text }}</p>

                            <div role="radiogroup" aria-labelledby="question-{{ $question->id }}-label" class="d-grid gap-2">
                                @foreach ($question->options as $option)
                                    @php($letter = chr(64 + $loop->iteration))
                                    <label class="quiz-option d-flex align-items-center gap-3 border rounded-3 px-3 py-2 mb-0" for="answer-{{ $option->id }}">
                                        <input
                                            class="form-check-input visually-hidden"
                                            type="radio"
                                            name="answers[{{ $question->id }}]"
                                            id="answer-{{ $option->id }}"
                                            value="{{ $option->id }}"
                                            dusk="answer-{{ $number }}-{{ strtolower($letter) }}"
                                            @checked((string) old('answers.'.$question->id) === (string) $option->id)
                                        >
                                        <span class="quiz-option-letter" aria-hidden="true">{{ $letter }}</span>
                                        <span class="flex-grow-1">{{ $option->option_text }}</span>
                                        <i class="bi bi-check-circle-fill quiz-option-check" aria-hidden="true"></i>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    </div>
                @endforeach

                <div class="card border-0 shadow-sm mt-4">
                    <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <a href="{{ $backUrl }}" class="btn btn-outline-secondary" dusk="back-to-material">
                            <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Kembali ke Materi
                        </a>
                        <button type="submit" class="btn btn-primary px-4" dusk="quiz-submit">
                            <i class="bi bi-send me-1" aria-hidden="true"></i>Submit Quiz
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </section>
@endsection

@push('scripts')
    <style>
        .quiz-option { cursor: pointer; transition: background-color .15s, border-color .15s, box-shadow .15s; }
        .quiz-option:hover { background-color: var(--bs-tertiary-bg); }
        .quiz-option-letter {
            display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0;
            width: 2rem; height: 2rem; border-radius: 50%;
            border: 1px solid var(--bs-border-color); font-weight: 600; color: var(--bs-secondary-color);
        }
        .quiz-option-check { color: var(--bs-primary); visibility: hidden; }
        .quiz-option:has(input:checked) { border-color: var(--bs-primary) !important; background-color: var(--bs-primary-bg-subtle); }
        .quiz-option:has(input:checked) .quiz-option-letter { background-color: var(--bs-primary); border-color: var(--bs-primary); color: #fff; }
        .quiz-option:has(input:checked) .quiz-option-check { visibility: visible; }
        .quiz-option:has(input:focus-visible) { box-shadow: 0 0 0 .25rem rgba(var(--bs-primary-rgb), .25); }
    </style>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const form = document.getElementById('quizAttemptForm');
            if (!form) {
                return;
            }

            const questions = Array.from(form.querySelectorAll('[data-question]'));
            const countLabel = document.querySelector('[data-answered-count]');
            const progressBar = document.querySelector('[data-progress-bar]');

            function refreshProgress() {
                let answered = 0;
                questions.forEach(function (question) {
                    const isAnswered = !!question.querySelector('input[type="radio"]:checked');
                    const status = question.querySelector('[data-question-status]');
                    answered += isAnswered ? 1 : 0;
                    status.textContent = isAnswered ? 'Sudah dijawab' : 'Belum dijawab';
                    status.className = isAnswered
                        ? 'badge rounded-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle'
                        : 'badge rounded-pill text-bg-light border text-secondary';
                });
                if (countLabel) {
                    countLabel.textContent = answered;
                }
                if (progressBar) {
                    progressBar.style.width = (questions.length ? answered / questions.length * 100 : 0) + '%';
                }
            }

            form.addEventListener('change', refreshProgress);
            refreshProgress();

            form.addEventListener('submit', function (event) {
                const unanswered = Array.from(form.querySelectorAll('[data-question]'))
                    .filter(function (question) {
                        return !question.querySelector('input[type="radio"]:checked');
                    }).length;

                if (unanswered > 0 && !window.confirm('Masih ada ' + unanswered + ' soal belum dijawab dan akan dihitung salah. Kirim sekarang?')) {
                    event.preventDefault();
                }
            });
        });
    </script>
@endpush
