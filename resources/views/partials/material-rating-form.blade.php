@php
    $selectedOptionId = old('rating_option_id', $userReview?->rating_option_id);

    if ($selectedOptionId === null && $userReview) {
        $selectedOptionId = $ratingQuestion->options->firstWhere('score', $userReview->rating)?->id;
    }

    $idPrefix = $idPrefix ?? 'rating-option';
    $mandatory = $mandatory ?? ($userReview === null);
@endphp

<form
    method="POST"
    action="{{ $userReview ? route('reviews.update', $material) : route('reviews.store', $material) }}"
    novalidate
    dusk="rating-form"
>
    @csrf
    @if ($userReview)
        @method('PUT')
    @endif

    @if (! empty($fromAttempt))
        <input type="hidden" name="from_attempt" value="{{ $fromAttempt }}">
    @endif

    <p class="fw-medium text-body mb-3" dusk="rating-question">
        {{ $ratingQuestion->question_text }}
    </p>

    <div class="d-flex flex-column gap-2 mb-3" role="radiogroup" aria-label="{{ $ratingQuestion->question_text }}">
        @foreach ($ratingQuestion->options as $option)
            <label
                for="{{ $idPrefix }}-{{ $option->id }}"
                class="d-flex align-items-start gap-2 border rounded-3 px-3 py-2 bg-body-tertiary"
                style="cursor: pointer;"
                dusk="rating-option-{{ $option->score }}"
            >
                <input
                    class="form-check-input mt-1 flex-shrink-0 @error('rating_option_id') is-invalid @enderror"
                    type="radio"
                    name="rating_option_id"
                    id="{{ $idPrefix }}-{{ $option->id }}"
                    value="{{ $option->id }}"
                    @checked((string) $selectedOptionId === (string) $option->id)
                    required
                >
                <span class="small">
                    <span class="badge text-bg-primary me-1">{{ $option->score }}</span>
                    <span>{{ $option->label }}</span>
                </span>
            </label>
        @endforeach
    </div>

    <div class="invalid-feedback d-none mb-3" data-rating-client-error role="alert">
        Pilih salah satu opsi rating terlebih dahulu sebelum mengirim.
    </div>

    @error('rating_option_id')
        <div class="invalid-feedback d-block mb-3">{{ $message }}</div>
    @enderror

    <div class="d-flex justify-content-end gap-2 pt-2 border-top">
        @unless ($mandatory)
            <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal" dusk="close-rating-modal">
                Batal
            </button>
        @endunless
        <button type="submit" class="btn btn-primary btn-sm {{ $mandatory ? 'w-100' : 'px-3' }}" dusk="submit-rating-button">
            <i class="bi bi-send me-1" aria-hidden="true"></i>{{ $userReview ? 'Perbarui Rating' : 'Kirim Rating' }}
        </button>
    </div>
</form>
