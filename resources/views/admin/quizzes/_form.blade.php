{{--
    Field bersama form tambah/ubah kuis.
    Variabel: $materials (Collection of ['id', 'label']), $selectedMaterialId (int|null), $quiz (Quiz|null).
    Soal diisi dari old() → data kuis → default 1 soal dengan 4 opsi kosong.
--}}
@php
    $quiz = $quiz ?? null;
    $questions = old('questions');

    if (! is_array($questions)) {
        $questions = $quiz
            ? $quiz->questions->map(fn ($question) => [
                'id' => $question->id,
                'text' => $question->question_text,
                'options' => $question->options->map(fn ($option) => ['text' => $option->option_text])->all(),
                'correct' => $question->options->search(fn ($option) => $option->is_correct),
            ])->all()
            : [];
    }

    if ($questions === []) {
        $questions = [['text' => '', 'options' => array_fill(0, 4, ['text' => '']), 'correct' => null]];
    }

    $questions = collect(array_values($questions))->map(function ($question) {
        $question = is_array($question) ? $question : [];
        $options = is_array($question['options'] ?? null) ? array_values($question['options']) : [];

        return [
            'id' => is_numeric($question['id'] ?? null) ? (int) $question['id'] : null,
            'text' => is_string($question['text'] ?? null) ? $question['text'] : '',
            'options' => $options === []
                ? array_fill(0, \App\Http\Requests\Admin\StoreQuizRequest::MIN_OPTIONS, ['text' => ''])
                : array_map(fn ($option) => ['text' => is_array($option) && is_string($option['text'] ?? null) ? $option['text'] : ''], $options),
            'correct' => $question['correct'] ?? null,
        ];
    })->all();
@endphp

<div class="mb-3">
    <label for="material_id" class="form-label fw-medium">
        Materi <span class="text-danger" aria-hidden="true">*</span>
    </label>
    <select
        id="material_id" dusk="quiz-material-select"
        name="material_id"
        required
        class="form-select @error('material_id') is-invalid @enderror"
    >
        <option value="">{{ $quiz && $quiz->material_id === null ? '— Tanpa materi (kuis lama) —' : '— Pilih materi —' }}</option>
        @foreach ($materials as $material)
            <option value="{{ $material['id'] }}" @selected($selectedMaterialId === $material['id'])>{{ $material['label'] }}</option>
        @endforeach
    </select>
    @error('material_id')
        <div class="invalid-feedback d-block">{{ $message }}</div>
    @else
        <div class="form-text">Satu materi hanya boleh memiliki satu kuis aktif.</div>
    @enderror
</div>

<div class="mb-3">
    <label for="title" class="form-label fw-medium">
        Judul Kuis <span class="text-danger" aria-hidden="true">*</span>
    </label>
    <input
        type="text"
        id="title" dusk="quiz-title-input"
        name="title"
        value="{{ old('title', $quiz?->title) }}"
        maxlength="200"
        required
        placeholder="Contoh: Kuis Menyusun CV"
        class="form-control @error('title') is-invalid @enderror"
    >
    @error('title')
        <div class="invalid-feedback d-block">{{ $message }}</div>
    @enderror
</div>

<div class="mb-4">
    <label for="description" class="form-label fw-medium">Deskripsi (Opsional)</label>
    <textarea
        id="description" dusk="quiz-description-input"
        name="description"
        rows="3"
        maxlength="1000"
        placeholder="Petunjuk singkat untuk peserta kuis..."
        class="form-control @error('description') is-invalid @enderror"
    >{{ old('description', $quiz?->description) }}</textarea>
    @error('description')
        <div class="invalid-feedback d-block">{{ $message }}</div>
    @else
        <div class="form-text">Maksimal 1000 karakter.</div>
    @enderror
</div>

<div class="d-flex align-items-center justify-content-between mb-2">
    <h3 class="h6 fw-bold mb-0">Daftar Soal</h3>
    <span class="text-secondary small"><span data-question-count>{{ count($questions) }}</span> soal</span>
</div>

@error('questions')
    <div class="alert alert-danger py-2 small" dusk="questions-error">{{ $message }}</div>
@enderror

<div id="questionList"
     data-max-questions="{{ \App\Http\Requests\Admin\StoreQuizRequest::MAX_QUESTIONS }}"
     data-min-options="{{ \App\Http\Requests\Admin\StoreQuizRequest::MIN_OPTIONS }}"
     data-max-options="{{ \App\Http\Requests\Admin\StoreQuizRequest::MAX_OPTIONS }}">
    @foreach ($questions as $i => $question)
        <div class="card border mb-3" data-question dusk="question-{{ $i }}">
            <div class="card-body">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <label class="form-label fw-semibold mb-0" for="question-{{ $i }}-text" data-question-label>Soal {{ $i + 1 }}</label>
                    <button type="button" class="btn btn-sm btn-outline-danger" data-action="remove-question" dusk="remove-question-{{ $i }}">
                        <i class="bi bi-trash me-1" aria-hidden="true"></i>Hapus Soal
                    </button>
                </div>

                @if ($question['id'])
                    <input type="hidden" name="questions[{{ $i }}][id]" value="{{ $question['id'] }}" data-field="question-id">
                @endif
                <textarea
                    id="question-{{ $i }}-text"
                    name="questions[{{ $i }}][text]"
                    rows="2"
                    maxlength="1000"
                    placeholder="Tulis pertanyaan..."
                    data-field="question-text"
                    dusk="question-{{ $i }}-text"
                    class="form-control @error("questions.$i.text") is-invalid @enderror"
                >{{ $question['text'] }}</textarea>
                @error("questions.$i.text")
                    <div class="invalid-feedback d-block">{{ $message }}</div>
                @enderror

                <div class="mt-3">
                    <div class="d-flex justify-content-between small text-secondary mb-1">
                        <span>Opsi jawaban</span>
                        <span>Jawaban benar</span>
                    </div>
                    <div data-option-list>
                        @foreach ($question['options'] as $j => $option)
                            <div class="mb-2" data-option>
                                <label class="visually-hidden" for="question-{{ $i }}-option-{{ $j }}-text" data-option-text-label>Soal {{ $i + 1 }} opsi {{ chr(65 + $j) }}</label>
                                <label class="visually-hidden" for="question-{{ $i }}-option-{{ $j }}-correct" data-option-correct-label>Tandai opsi {{ chr(65 + $j) }} sebagai jawaban benar</label>
                                <div class="input-group">
                                    <span class="input-group-text" data-option-letter>{{ chr(65 + $j) }}</span>
                                    <input
                                        type="text"
                                        id="question-{{ $i }}-option-{{ $j }}-text"
                                        name="questions[{{ $i }}][options][{{ $j }}][text]"
                                        value="{{ $option['text'] }}"
                                        maxlength="500"
                                        placeholder="Teks opsi"
                                        aria-label="Soal {{ $i + 1 }} opsi {{ chr(65 + $j) }}"
                                        data-field="option-text"
                                        dusk="question-{{ $i }}-option-{{ $j }}"
                                        class="form-control @error("questions.$i.options.$j.text") is-invalid @enderror"
                                    >
                                    <div class="input-group-text">
                                        <input
                                            class="form-check-input mt-0"
                                            type="radio"
                                            id="question-{{ $i }}-option-{{ $j }}-correct"
                                            name="questions[{{ $i }}][correct]" value="{{ $j }}" @checked(is_numeric($question['correct']) && (int) $question['correct'] === $j)
                                            aria-label="Tandai opsi {{ chr(65 + $j) }} sebagai jawaban benar"
                                            title="Jawaban benar"
                                            data-field="correct"
                                            dusk="question-{{ $i }}-correct-{{ $j }}"
                                        >
                                    </div>
                                    <button type="button" class="btn btn-outline-secondary" data-action="remove-option" aria-label="Hapus opsi" title="Hapus opsi">
                                        <i class="bi bi-x-lg" aria-hidden="true"></i>
                                    </button>
                                </div>
                                @error("questions.$i.options.$j.text")
                                    <div class="invalid-feedback d-block">{{ $message }}</div>
                                @enderror
                            </div>
                        @endforeach
                    </div>
                    @error("questions.$i.options")
                        <div class="invalid-feedback d-block">{{ $message }}</div>
                    @enderror
                    @error("questions.$i.correct")
                        <div class="invalid-feedback d-block" dusk="question-{{ $i }}-correct-error">{{ $message }}</div>
                    @enderror

                    <button type="button" class="btn btn-sm btn-outline-primary mt-1" data-action="add-option" dusk="add-option-{{ $i }}">
                        <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Tambah Opsi
                    </button>
                </div>
            </div>
        </div>
    @endforeach
</div>

<button type="button" class="btn btn-outline-primary mb-4" data-action="add-question" dusk="add-question">
    <i class="bi bi-plus-circle me-1" aria-hidden="true"></i>Tambah Soal
</button>

<template id="questionTemplate">
    <div class="card border mb-3" data-question>
        <div class="card-body">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <label class="form-label fw-semibold mb-0" for="question-__Q__-text" data-question-label>Soal</label>
                <button type="button" class="btn btn-sm btn-outline-danger" data-action="remove-question">
                    <i class="bi bi-trash me-1" aria-hidden="true"></i>Hapus Soal
                </button>
            </div>
            <textarea id="question-__Q__-text" rows="2" maxlength="1000" placeholder="Tulis pertanyaan..." data-field="question-text" class="form-control"></textarea>
            <div class="mt-3">
                <div class="d-flex justify-content-between small text-secondary mb-1">
                    <span>Opsi jawaban</span>
                    <span>Jawaban benar</span>
                </div>
                <div data-option-list></div>
                <button type="button" class="btn btn-sm btn-outline-primary mt-1" data-action="add-option">
                    <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Tambah Opsi
                </button>
            </div>
        </div>
    </div>
</template>

<template id="optionTemplate">
    <div class="mb-2" data-option>
        <label class="visually-hidden" for="question-__Q__-option-__O__-text" data-option-text-label>Teks opsi</label>
        <label class="visually-hidden" for="question-__Q__-option-__O__-correct" data-option-correct-label>Jawaban benar</label>
        <div class="input-group">
            <span class="input-group-text" data-option-letter>A</span>
            <input type="text" id="question-__Q__-option-__O__-text" maxlength="500" placeholder="Teks opsi" data-field="option-text" class="form-control">
            <div class="input-group-text">
                <input class="form-check-input mt-0" type="radio" id="question-__Q__-option-__O__-correct" title="Jawaban benar" data-field="correct">
            </div>
            <button type="button" class="btn btn-outline-secondary" data-action="remove-option" aria-label="Hapus opsi" title="Hapus opsi">
                <i class="bi bi-x-lg" aria-hidden="true"></i>
            </button>
        </div>
    </div>
</template>

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const list = document.getElementById('questionList');
            const questionTemplate = document.getElementById('questionTemplate');
            const optionTemplate = document.getElementById('optionTemplate');
            const addQuestionButton = document.querySelector('[data-action="add-question"]');
            const countLabel = document.querySelector('[data-question-count]');

            if (!list || !questionTemplate || !optionTemplate) {
                return;
            }

            const maxQuestions = parseInt(list.dataset.maxQuestions, 10);
            const minOptions = parseInt(list.dataset.minOptions, 10);
            const maxOptions = parseInt(list.dataset.maxOptions, 10);

            function newOption() {
                return optionTemplate.content.firstElementChild.cloneNode(true);
            }

            function newQuestion() {
                const question = questionTemplate.content.firstElementChild.cloneNode(true);
                const options = question.querySelector('[data-option-list]');
                for (let j = 0; j < 4; j++) {
                    options.appendChild(newOption());
                }
                return question;
            }

            // Tulis ulang nomor, name, id, dan dusk agar indeks selalu 0..n-1 sesuai urutan tampil.
            function renumber() {
                const questions = list.querySelectorAll('[data-question]');

                questions.forEach(function (question, i) {
                    const label = question.querySelector('[data-question-label]');
                    const text = question.querySelector('[data-field="question-text"]');

                    question.setAttribute('dusk', 'question-' + i);
                    label.textContent = 'Soal ' + (i + 1);
                    label.setAttribute('for', 'question-' + i + '-text');
                    text.id = 'question-' + i + '-text';
                    text.name = 'questions[' + i + '][text]';
                    const idInput = question.querySelector('[data-field="question-id"]');
                    if (idInput) {
                        idInput.name = 'questions[' + i + '][id]';
                    }
                    text.setAttribute('dusk', 'question-' + i + '-text');
                    question.querySelector('[data-action="remove-question"]').setAttribute('dusk', 'remove-question-' + i);
                    question.querySelector('[data-action="add-option"]').setAttribute('dusk', 'add-option-' + i);

                    const options = question.querySelectorAll('[data-option]');
                    options.forEach(function (option, j) {
                        const letter = String.fromCharCode(65 + j);
                        const input = option.querySelector('[data-field="option-text"]');
                        const radio = option.querySelector('[data-field="correct"]');

                        const inputId = 'question-' + i + '-option-' + j + '-text';
                        const radioId = 'question-' + i + '-option-' + j + '-correct';
                        const inputLabel = option.querySelector('[data-option-text-label]');
                        const radioLabel = option.querySelector('[data-option-correct-label]');

                        option.querySelector('[data-option-letter]').textContent = letter;
                        input.id = inputId;
                        input.name = 'questions[' + i + '][options][' + j + '][text]';
                        input.setAttribute('aria-label', 'Soal ' + (i + 1) + ' opsi ' + letter);
                        input.setAttribute('dusk', 'question-' + i + '-option-' + j);
                        inputLabel.setAttribute('for', inputId);
                        inputLabel.textContent = 'Soal ' + (i + 1) + ' opsi ' + letter;
                        radio.id = radioId;
                        radioLabel.setAttribute('for', radioId);
                        radioLabel.textContent = 'Tandai opsi ' + letter + ' sebagai jawaban benar';
                        radio.name = 'questions[' + i + '][correct]';
                        radio.value = j;
                        radio.setAttribute('aria-label', 'Tandai opsi ' + letter + ' sebagai jawaban benar');
                        radio.setAttribute('dusk', 'question-' + i + '-correct-' + j);
                        option.querySelector('[data-action="remove-option"]').disabled = options.length <= minOptions;
                    });

                    question.querySelector('[data-action="add-option"]').disabled = options.length >= maxOptions;
                    question.querySelector('[data-action="remove-question"]').disabled = questions.length <= 1;
                });

                if (addQuestionButton) {
                    addQuestionButton.disabled = questions.length >= maxQuestions;
                }
                if (countLabel) {
                    countLabel.textContent = questions.length;
                }
            }

            list.addEventListener('click', function (event) {
                const button = event.target.closest('[data-action]');
                if (!button || button.disabled) {
                    return;
                }

                const question = button.closest('[data-question]');

                if (button.dataset.action === 'remove-question') {
                    question.remove();
                } else if (button.dataset.action === 'add-option') {
                    const option = newOption();
                    question.querySelector('[data-option-list]').appendChild(option);
                    option.querySelector('[data-field="option-text"]').focus();
                } else if (button.dataset.action === 'remove-option') {
                    button.closest('[data-option]').remove();
                } else {
                    return;
                }

                renumber();
            });

            if (addQuestionButton) {
                addQuestionButton.addEventListener('click', function () {
                    if (addQuestionButton.disabled) {
                        return;
                    }
                    const question = newQuestion();
                    list.appendChild(question);
                    renumber();
                    question.querySelector('[data-field="question-text"]').focus();
                });
            }

            renumber();
        });
    </script>
@endpush
