@extends('layouts.panel')

@section('title', 'Master Rating')
@section('page-title', 'Master Rating')

@section('content')
    @php
        $initialOptions = old('options');

        if (! is_array($initialOptions)) {
            $initialOptions = $ratingQuestion->options->map(fn ($option) => [
                'id' => $option->id,
                'score' => $option->score,
                'label' => $option->label,
            ])->values()->all();
        }

        $defaultTopIndex = $ratingQuestion->options->search(fn ($option) => $option->is_top_recommendation);
        if ($defaultTopIndex === false) {
            $defaultTopIndex = max(0, count($initialOptions) - 1);
        }

        $selectedTopIndex = (int) old('top_recommendation_index', $defaultTopIndex);
    @endphp

    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
        <div>
            <h2 class="h5 fw-bold mb-1">Konfigurasi Master Rating Materi</h2>
            <p class="panel-muted small mb-0">
                Sesuaikan pertanyaan rating materi video pembelajaran dan daftar opsi jawaban yang ditampilkan kepada pengguna.
            </p>
        </div>
        <div class="small panel-muted text-md-end">
            <div>Total rating tersimpan: <strong class="text-body">{{ $reviewsCount }}</strong></div>
            @if ($ratingQuestion->updatedBy)
                <div>Terakhir diubah oleh {{ $ratingQuestion->updatedBy->name }} · {{ $ratingQuestion->updated_at?->format('d M Y, H:i') }}</div>
            @endif
        </div>
    </div>

    <form method="POST" action="{{ route('super-admin.rating-config.update') }}" data-panel-form novalidate dusk="rating-config-form">
        @csrf
        @method('PUT')

        <div class="row g-4">
            <div class="col-12 col-xl-8">
                <div class="panel-card p-3 p-md-4 mb-4">
                    <h3 class="panel-section-title mb-3 pb-2 border-bottom">Pertanyaan &amp; Syarat Rating</h3>

                    <div class="mb-3">
                        <label for="question_text" class="panel-form-label">
                            Teks Pertanyaan <span class="text-danger" aria-hidden="true">*</span>
                        </label>
                        <textarea
                            id="question_text"
                            dusk="question-text-input"
                            name="question_text"
                            rows="3"
                            maxlength="500"
                            required
                            placeholder="Contoh: Apakah anda merekomendasikan materi video pembelajaran ini untuk pengguna lain?"
                            class="form-control panel-form-control @error('question_text') is-invalid @enderror"
                            @error('question_text') aria-invalid="true" aria-describedby="question_text-error" @else aria-describedby="question_text-hint" @enderror
                        >{{ old('question_text', $ratingQuestion->question_text) }}</textarea>
                        @error('question_text')
                            <div class="invalid-feedback d-block" id="question_text-error">{{ $message }}</div>
                        @else
                            <div class="form-text panel-muted" id="question_text-hint">
                                Maksimal 500 karakter. Pertanyaan ini ditampilkan langsung pada form rating materi untuk pengguna.
                            </div>
                        @enderror
                    </div>

                    <div class="mb-0">
                        <label for="min_quiz_score" class="panel-form-label">
                            Skor Minimum Kuis (0–100) <span class="text-danger" aria-hidden="true">*</span>
                        </label>
                        <div class="input-group" style="max-width: 220px;">
                            <input
                                type="number"
                                id="min_quiz_score"
                                dusk="min-quiz-score-input"
                                name="min_quiz_score"
                                value="{{ old('min_quiz_score', $ratingQuestion->min_quiz_score ?? \App\Models\RatingQuestion::DEFAULT_MIN_QUIZ_SCORE) }}"
                                min="0"
                                max="100"
                                required
                                class="form-control panel-form-control @error('min_quiz_score') is-invalid @enderror"
                                @error('min_quiz_score') aria-invalid="true" aria-describedby="min_quiz_score-error" @else aria-describedby="min_quiz_score-hint" @enderror
                            >
                            <span class="input-group-text">/ 100</span>
                        </div>
                        @error('min_quiz_score')
                            <div class="invalid-feedback d-block" id="min_quiz_score-error">{{ $message }}</div>
                        @else
                            <div class="form-text panel-muted" id="min_quiz_score-hint">
                                Pengguna harus menyelesaikan video hingga akhir dan mencapai skor kuis minimal nilai ini (jika materi memiliki kuis) agar form rating terbuka.
                            </div>
                        @enderror
                    </div>
                </div>

                <div class="panel-card p-3 p-md-4">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3 pb-2 border-bottom">
                        <div>
                            <h3 class="panel-section-title mb-0">Opsi Jawaban Rating</h3>
                            <p class="panel-muted small mb-0 mt-1">
                                Default skala Likert 1–5. Anda dapat menyesuaikan label, nilai skala (1–10), atau menambah opsi jawaban baru (maks. {{ \App\Http\Requests\SuperAdmin\UpdateRatingQuestionRequest::MAX_OPTIONS }} opsi).
                            </p>
                        </div>
                        <button type="button" class="btn btn-outline-primary btn-sm btn-panel" id="add-option-btn" dusk="add-option-button">
                            <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Tambah Opsi Jawaban
                        </button>
                    </div>

                    @error('options')
                        <div class="alert alert-danger py-2 px-3 small mb-3" role="alert">{{ $message }}</div>
                    @enderror

                    @error('top_recommendation_index')
                        <div class="alert alert-danger py-2 px-3 small mb-3" role="alert">{{ $message }}</div>
                    @enderror

                    <div id="rating-options-list" class="d-flex flex-column gap-3" dusk="rating-options-list">
                        @foreach ($initialOptions as $index => $option)
                            <div class="border rounded-3 p-3 bg-body-tertiary rating-option-row" data-option-row dusk="option-row-{{ $index }}">
                                <input type="hidden" name="options[{{ $index }}][id]" value="{{ $option['id'] ?? '' }}" data-field="id">

                                <div class="row g-2 align-items-start">
                                    <div class="col-4 col-sm-2">
                                        <label class="form-label small fw-semibold mb-1" for="option-{{ $index }}-score" data-label="score">Skala</label>
                                        <input
                                            type="number"
                                            id="option-{{ $index }}-score"
                                            name="options[{{ $index }}][score]"
                                            value="{{ $option['score'] ?? ($index + 1) }}"
                                            min="{{ \App\Http\Requests\SuperAdmin\UpdateRatingQuestionRequest::MIN_SCORE }}"
                                            max="{{ \App\Http\Requests\SuperAdmin\UpdateRatingQuestionRequest::MAX_SCORE }}"
                                            required
                                            data-field="score"
                                            class="form-control form-control-sm @error("options.{$index}.score") is-invalid @enderror"
                                        >
                                        @error("options.{$index}.score")
                                            <div class="invalid-feedback d-block">{{ $message }}</div>
                                        @enderror
                                    </div>

                                    <div class="col-8 col-sm-6">
                                        <label class="form-label small fw-semibold mb-1" for="option-{{ $index }}-label" data-label="label">Label Jawaban</label>
                                        <input
                                            type="text"
                                            id="option-{{ $index }}-label"
                                            name="options[{{ $index }}][label]"
                                            value="{{ $option['label'] ?? '' }}"
                                            maxlength="150"
                                            required
                                            placeholder="Contoh: Sangat Merekomendasikan"
                                            data-field="label"
                                            class="form-control form-control-sm @error("options.{$index}.label") is-invalid @enderror"
                                        >
                                        @error("options.{$index}.label")
                                            <div class="invalid-feedback d-block">{{ $message }}</div>
                                        @enderror
                                    </div>

                                    <div class="col-9 col-sm-3 pt-sm-4">
                                        <div class="form-check mt-1">
                                            <input
                                                class="form-check-input"
                                                type="radio"
                                                name="top_recommendation_index"
                                                value="{{ $index }}"
                                                id="top-option-{{ $index }}"
                                                data-field="top"
                                                @checked($selectedTopIndex === $index)
                                            >
                                            <label class="form-check-label small" for="top-option-{{ $index }}" data-label="top">
                                                Rekomendasi tertinggi
                                            </label>
                                        </div>
                                    </div>

                                    <div class="col-3 col-sm-1 pt-sm-4 text-end">
                                        <button
                                            type="button"
                                            class="btn btn-outline-danger btn-sm"
                                            data-remove-option
                                            aria-label="Hapus opsi"
                                            title="Hapus opsi"
                                        >
                                            <i class="bi bi-trash" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div class="form-text panel-muted mt-3">
                        <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
                        Pilihan <strong>Rekomendasi tertinggi</strong> menandai opsi yang dihitung sebagai "Sangat Merekomendasikan" untuk pengurutan materi teratas.
                        Opsi yang dihapus tidak menghilangkan data rating pengguna sebelumnya.
                    </div>

                    <div class="d-flex flex-wrap gap-2 mt-4 pt-3 border-top">
                        <button type="submit" class="btn btn-primary btn-panel" data-submit-btn dusk="submit-button">
                            <span data-submit-default>
                                <i class="bi bi-check-lg me-1" aria-hidden="true"></i>Simpan Konfigurasi
                            </span>
                            <span class="d-none" data-submit-loading>
                                <span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>
                                Menyimpan...
                            </span>
                        </button>
                    </div>
                </div>
            </div>

            <div class="col-12 col-xl-4">
                <div class="panel-card p-3 p-md-4 sticky-xl-top" style="top: 1.5rem;">
                    <h3 class="panel-section-title mb-3 pb-2 border-bottom">
                        <i class="bi bi-eye me-1" aria-hidden="true"></i>Pratinjau Form Pengguna
                    </h3>

                    <p class="fw-semibold small mb-3" id="preview-question" dusk="preview-question">
                        {{ old('question_text', $ratingQuestion->question_text) }}
                    </p>

                    <div id="preview-options" class="d-flex flex-column gap-2 mb-3" dusk="preview-options"></div>

                    <div class="small panel-muted border-top pt-3 d-flex flex-column gap-2">
                        <div>
                            <i class="bi bi-shield-check me-1 text-primary" aria-hidden="true"></i>
                            Form rating hanya dapat diisi oleh <strong>Pengguna</strong> (bukan Admin atau Super Admin).
                        </div>
                        <div>
                            <i class="bi bi-patch-check me-1 text-success" aria-hidden="true"></i>
                            Terbuka setelah video selesai ditonton dan skor kuis &ge; <strong id="preview-min-score">{{ old('min_quiz_score', $ratingQuestion->min_quiz_score ?? \App\Models\RatingQuestion::DEFAULT_MIN_QUIZ_SCORE) }}</strong>.
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </form>

    <template id="rating-option-template">
        <div class="border rounded-3 p-3 bg-body-tertiary rating-option-row" data-option-row>
            <input type="hidden" value="" data-field="id">

            <div class="row g-2 align-items-start">
                <div class="col-4 col-sm-2">
                    <label class="form-label small fw-semibold mb-1" for="option-__INDEX__-score" data-label="score">Skala</label>
                    <input
                        type="number"
                        id="option-__INDEX__-score"
                        min="{{ \App\Http\Requests\SuperAdmin\UpdateRatingQuestionRequest::MIN_SCORE }}"
                        max="{{ \App\Http\Requests\SuperAdmin\UpdateRatingQuestionRequest::MAX_SCORE }}"
                        required
                        data-field="score"
                        class="form-control form-control-sm"
                    >
                </div>

                <div class="col-8 col-sm-6">
                    <label class="form-label small fw-semibold mb-1" for="option-__INDEX__-label" data-label="label">Label Jawaban</label>
                    <input
                        type="text"
                        id="option-__INDEX__-label"
                        maxlength="150"
                        required
                        placeholder="Masukkan label opsi jawaban"
                        data-field="label"
                        class="form-control form-control-sm"
                    >
                </div>

                <div class="col-9 col-sm-3 pt-sm-4">
                    <div class="form-check mt-1">
                        <input
                            class="form-check-input"
                            type="radio"
                            name="top_recommendation_index"
                            id="top-option-__INDEX__"
                            data-field="top"
                        >
                        <label class="form-check-label small" for="top-option-__INDEX__" data-label="top">
                            Rekomendasi tertinggi
                        </label>
                    </div>
                </div>

                <div class="col-3 col-sm-1 pt-sm-4 text-end">
                    <button
                        type="button"
                        class="btn btn-outline-danger btn-sm"
                        data-remove-option
                        aria-label="Hapus opsi"
                        title="Hapus opsi"
                    >
                        <i class="bi bi-trash" aria-hidden="true"></i>
                    </button>
                </div>
            </div>
        </div>
    </template>
@endsection

@push('scripts')
    <script>
        (function () {
            const minOptions = {{ \App\Http\Requests\SuperAdmin\UpdateRatingQuestionRequest::MIN_OPTIONS }};
            const maxOptions = {{ \App\Http\Requests\SuperAdmin\UpdateRatingQuestionRequest::MAX_OPTIONS }};
            const maxScore = {{ \App\Http\Requests\SuperAdmin\UpdateRatingQuestionRequest::MAX_SCORE }};

            const list = document.getElementById('rating-options-list');
            const template = document.getElementById('rating-option-template');
            const addButton = document.getElementById('add-option-btn');
            const questionInput = document.getElementById('question_text');
            const minScoreInput = document.getElementById('min_quiz_score');
            const previewQuestion = document.getElementById('preview-question');
            const previewMinScore = document.getElementById('preview-min-score');
            const previewOptions = document.getElementById('preview-options');

            if (!list || !template || !addButton) {
                return;
            }

            function getRows() {
                return Array.from(list.querySelectorAll('[data-option-row]'));
            }

            function syncIndicesAndButtons() {
                const rows = getRows();
                let hasCheckedTop = false;

                rows.forEach((row, index) => {
                    row.setAttribute('dusk', `option-row-${index}`);

                    const idInput = row.querySelector('[data-field="id"]');
                    const scoreInput = row.querySelector('[data-field="score"]');
                    const labelInput = row.querySelector('[data-field="label"]');
                    const topInput = row.querySelector('[data-field="top"]');
                    const topLabel = row.querySelector('[data-label="top"]');
                    const scoreLabel = row.querySelector('[data-label="score"]');
                    const labelLabel = row.querySelector('[data-label="label"]');
                    const removeButton = row.querySelector('[data-remove-option]');

                    if (idInput) idInput.name = `options[${index}][id]`;
                    if (scoreInput) {
                        scoreInput.name = `options[${index}][score]`;
                        scoreInput.id = `option-${index}-score`;
                    }
                    if (labelInput) {
                        labelInput.name = `options[${index}][label]`;
                        labelInput.id = `option-${index}-label`;
                    }
                    if (scoreLabel) scoreLabel.setAttribute('for', `option-${index}-score`);
                    if (labelLabel) labelLabel.setAttribute('for', `option-${index}-label`);

                    if (topInput) {
                        topInput.value = String(index);
                        topInput.id = `top-option-${index}`;
                        if (topInput.checked) {
                            hasCheckedTop = true;
                        }
                    }

                    if (topLabel) {
                        topLabel.setAttribute('for', `top-option-${index}`);
                    }

                    if (removeButton) {
                        removeButton.disabled = rows.length <= minOptions;
                    }
                });

                if (!hasCheckedTop && rows.length > 0) {
                    const lastTop = rows[rows.length - 1].querySelector('[data-field="top"]');
                    if (lastTop) {
                        lastTop.checked = true;
                    }
                }

                addButton.disabled = rows.length >= maxOptions;
                renderPreview();
            }

            function renderPreview() {
                if (previewQuestion && questionInput) {
                    const text = questionInput.value.trim();
                    previewQuestion.textContent = text || 'Pertanyaan rating belum diisi.';
                }

                if (previewMinScore && minScoreInput) {
                    previewMinScore.textContent = minScoreInput.value.trim() || '0';
                }

                if (!previewOptions) {
                    return;
                }

                previewOptions.innerHTML = '';

                getRows().forEach((row) => {
                    const score = row.querySelector('[data-field="score"]')?.value || '-';
                    const label = row.querySelector('[data-field="label"]')?.value.trim() || '(Label belum diisi)';
                    const isTop = Boolean(row.querySelector('[data-field="top"]')?.checked);

                    const item = document.createElement('div');
                    item.className = 'd-flex align-items-center justify-content-between gap-2 border rounded-2 px-3 py-2 small bg-white';

                    const left = document.createElement('div');
                    left.className = 'd-flex align-items-center gap-2';

                    const badge = document.createElement('span');
                    badge.className = 'badge text-bg-primary';
                    badge.textContent = score;

                    const text = document.createElement('span');
                    text.textContent = label;

                    left.appendChild(badge);
                    left.appendChild(text);
                    item.appendChild(left);

                    if (isTop) {
                        const topBadge = document.createElement('span');
                        topBadge.className = 'badge bg-warning-subtle text-warning-emphasis border border-warning-subtle';
                        topBadge.textContent = 'Tertinggi';
                        item.appendChild(topBadge);
                    }

                    previewOptions.appendChild(item);
                });
            }

            addButton.addEventListener('click', () => {
                const rows = getRows();
                if (rows.length >= maxOptions) {
                    return;
                }

                const existingScores = rows
                    .map((row) => parseInt(row.querySelector('[data-field="score"]')?.value || '0', 10))
                    .filter((n) => !Number.isNaN(n));

                let nextScore = existingScores.length > 0 ? Math.max(...existingScores) + 1 : 1;
                if (nextScore > maxScore) {
                    for (let candidate = 1; candidate <= maxScore; candidate++) {
                        if (!existingScores.includes(candidate)) {
                            nextScore = candidate;
                            break;
                        }
                    }
                }

                const fragment = template.content.cloneNode(true);
                const newRow = fragment.querySelector('[data-option-row]');
                const scoreInput = newRow.querySelector('[data-field="score"]');
                if (scoreInput) {
                    scoreInput.value = String(Math.min(nextScore, maxScore));
                }

                list.appendChild(fragment);
                syncIndicesAndButtons();
            });

            list.addEventListener('click', (event) => {
                const button = event.target.closest('[data-remove-option]');
                if (!button || button.disabled) {
                    return;
                }

                const row = button.closest('[data-option-row]');
                if (row && getRows().length > minOptions) {
                    row.remove();
                    syncIndicesAndButtons();
                }
            });

            list.addEventListener('input', renderPreview);
            list.addEventListener('change', renderPreview);
            questionInput?.addEventListener('input', renderPreview);
            minScoreInput?.addEventListener('input', renderPreview);

            syncIndicesAndButtons();
        })();
    </script>
@endpush
