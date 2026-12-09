<div
    class="modal fade"
    id="testimonialPromptModal"
    tabindex="-1"
    aria-labelledby="testimonialPromptModalLabel"
    aria-hidden="true"
    data-testimonial-prompt="true"
    data-testimonial-immediate="{{ ($testimonialPrompt['immediate'] ?? false) ? 'true' : 'false' }}"
    data-testimonial-dismiss-url="{{ $testimonialPrompt['dismiss_url'] }}"
    dusk="testimonial-prompt-modal"
>
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-bottom">
                <div>
                    <span class="badge bg-primary-subtle text-primary-emphasis border border-primary-subtle mb-1">
                        <i class="bi bi-award-fill me-1" aria-hidden="true"></i>{{ $testimonialPrompt['completed_count'] }} riwayat aktivitas
                    </span>
                    <h2 class="modal-title h5 fw-bold mb-0" id="testimonialPromptModalLabel">
                        Bagikan Ceritamu di AbisLulus
                    </h2>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup" dusk="testimonial-dismiss-x"></button>
            </div>
            <div class="modal-body p-4">
                <form method="POST" action="{{ route('testimonials.store') }}" novalidate data-testimonial-form dusk="testimonial-form">
                    @csrf

                    <label for="testimonial-content" class="form-label fw-medium text-body mb-2" dusk="testimonial-question-text">
                        {{ $testimonialPrompt['question_text'] }}
                    </label>

                    <textarea
                        id="testimonial-content"
                        name="content"
                        rows="4"
                        minlength="{{ \App\Http\Requests\StoreTestimonialRequest::MIN_LENGTH }}"
                        maxlength="{{ \App\Http\Requests\StoreTestimonialRequest::MAX_LENGTH }}"
                        required
                        placeholder="Tuliskan kesan dan pengalamanmu selama belajar dan mengembangkan karier bersama AbisLulus..."
                        class="form-control @error('content') is-invalid @enderror"
                        data-testimonial-textarea
                        dusk="testimonial-content-input"
                    >{{ old('content') }}</textarea>

                    <div class="invalid-feedback d-none" data-testimonial-client-error role="alert"></div>

                    @error('content')
                        <div class="invalid-feedback d-block">{{ $message }}</div>
                    @enderror

                    <div class="d-flex justify-content-between align-items-center small text-secondary mt-2 mb-3">
                        <span>Minimal {{ \App\Http\Requests\StoreTestimonialRequest::MIN_LENGTH }} karakter · hanya dapat diisi sekali.</span>
                        <span data-testimonial-char-count>{{ mb_strlen((string) old('content')) }} / {{ \App\Http\Requests\StoreTestimonialRequest::MAX_LENGTH }}</span>
                    </div>

                    <div class="d-flex justify-content-end gap-2 pt-2 border-top">
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal" dusk="testimonial-dismiss-button">
                            Nanti Saja
                        </button>
                        <button type="submit" class="btn btn-primary btn-sm px-3" dusk="testimonial-submit-button">
                            <i class="bi bi-send me-1" aria-hidden="true"></i>Kirim Testimoni
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
