@php
    $modalId = $modalId ?? 'materialRatingModal';
    $mandatory = $mandatory ?? ($userReview === null);
    $openOnScrollEnd = $openOnScrollEnd ?? false;
    $autoOpen = $autoOpen ?? ($mandatory && ! $openOnScrollEnd);
@endphp

<div
    class="modal fade"
    id="{{ $modalId }}"
    tabindex="-1"
    aria-labelledby="{{ $modalId }}Label"
    aria-hidden="true"
    @if ($mandatory)
        data-bs-backdrop="static"
        data-bs-keyboard="false"
        data-mandatory-modal="true"
    @endif
    data-auto-open-modal="{{ $autoOpen ? 'true' : 'false' }}"
    data-open-on-scroll-end="{{ $openOnScrollEnd ? 'true' : 'false' }}"
    dusk="rating-modal"
>
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-bottom">
                <h2 class="modal-title h5 fw-bold mb-0" id="{{ $modalId }}Label">
                    <i class="bi bi-star-fill text-warning me-2" aria-hidden="true"></i>{{ $userReview ? 'Perbarui Rating Materi' : 'Beri Rating Materi' }}
                </h2>
                @if ($mandatory)
                    <span class="badge text-bg-danger" dusk="rating-mandatory-badge">Wajib Diisi</span>
                @else
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup" dusk="close-rating-modal-x"></button>
                @endif
            </div>
            <div class="modal-body p-4">
                @if ($mandatory)
                    <div class="alert alert-warning py-2 px-3 small mb-3" role="alert" dusk="rating-mandatory-notice">
                        <i class="bi bi-exclamation-circle-fill me-1" aria-hidden="true"></i>
                        Harap lengkapi dan kirim rating rekomendasi materi ini terlebih dahulu sebelum melanjutkan aktivitas lain.
                    </div>
                @endif

                @include('partials.material-rating-form', [
                    'material' => $material,
                    'ratingQuestion' => $ratingQuestion,
                    'userReview' => $userReview,
                    'fromAttempt' => $fromAttempt ?? null,
                    'idPrefix' => $idPrefix ?? 'rating-option',
                    'mandatory' => $mandatory,
                ])
            </div>
        </div>
    </div>
</div>
