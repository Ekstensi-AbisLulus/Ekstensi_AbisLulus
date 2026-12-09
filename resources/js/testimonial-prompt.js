import * as bootstrap from 'bootstrap';

/**
 * Pop-up testimoni otomatis untuk pengguna (role user) berdasarkan riwayat aktivitas selesai.
 * - Tidak wajib (dapat ditutup lewat tombol "Nanti Saja" / × / ESC).
 * - Muncul dengan jeda acak ringan (0.8–2.2 detik) agar terasa natural saat menjelajah halaman.
 * - Bila ditutup tanpa mengirim, mengirim sinyal tunda ke server agar baru muncul lagi setelah +3 aktivitas.
 */
(function () {
    const modalEl = document.querySelector('[data-testimonial-prompt="true"]');
    if (!modalEl) {
        return;
    }

    // Jangan bentrok dengan pop-up rating rekomendasi wajib bila sedang aktif di halaman yang sama.
    if (document.querySelector('[data-mandatory-modal="true"]')) {
        return;
    }

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const dismissUrl = modalEl.dataset.testimonialDismissUrl || '';
    const immediate = modalEl.dataset.testimonialImmediate === 'true';
    const form = modalEl.querySelector('[data-testimonial-form]');
    const textarea = modalEl.querySelector('[data-testimonial-textarea]');
    const charCounter = modalEl.querySelector('[data-testimonial-char-count]');
    const clientError = modalEl.querySelector('[data-testimonial-client-error]');
    const minLength = parseInt(textarea?.getAttribute('minlength') || '20', 10) || 20;
    const maxLength = parseInt(textarea?.getAttribute('maxlength') || '500', 10) || 500;

    let isSubmitting = false;
    let hasNotifiedDismiss = false;

    if (textarea && charCounter) {
        const updateCounter = () => {
            charCounter.textContent = `${textarea.value.length} / ${maxLength}`;
            if (clientError && textarea.value.trim().length >= minLength && textarea.value.trim().length <= maxLength) {
                clientError.classList.add('d-none');
                clientError.classList.remove('d-block');
                textarea.classList.remove('is-invalid');
            }
        };
        textarea.addEventListener('input', updateCounter);
        updateCounter();
    }

    if (form) {
        form.addEventListener('submit', (event) => {
            const trimmed = textarea ? textarea.value.trim() : '';

            if (trimmed.length < minLength || trimmed.length > maxLength) {
                event.preventDefault();
                if (clientError) {
                    clientError.textContent = trimmed.length === 0
                        ? 'Isi testimoni wajib diisi.'
                        : (trimmed.length < minLength
                            ? `Isi testimoni minimal ${minLength} karakter.`
                            : `Isi testimoni maksimal ${maxLength} karakter.`);
                    clientError.classList.remove('d-none');
                    clientError.classList.add('d-block');
                }
                textarea?.classList.add('is-invalid');
                textarea?.focus();
                return;
            }

            isSubmitting = true;
        });
    }

    modalEl.addEventListener('hidden.bs.modal', () => {
        if (isSubmitting || hasNotifiedDismiss || !dismissUrl) {
            return;
        }

        hasNotifiedDismiss = true;

        fetch(dismissUrl, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            keepalive: true,
        }).catch(() => {});
    });

    const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
    const delayMs = immediate ? 0 : 800 + Math.floor(Math.random() * 1400);

    window.setTimeout(() => {
        if (!document.querySelector('.modal.show')) {
            modal.show();
        }
    }, delayMs);
})();

// Sinkronkan indikator pill pada slider testimoni Landing Page.
(function () {
    const carousel = document.getElementById('testimonialCarousel');
    if (!carousel) {
        return;
    }

    const indicators = Array.from(carousel.querySelectorAll('[data-bs-slide-to]'));
    carousel.addEventListener('slide.bs.carousel', (event) => {
        indicators.forEach((btn, idx) => {
            const active = idx === event.to;
            btn.classList.toggle('bg-primary', active);
            btn.classList.toggle('bg-secondary', !active);
            btn.classList.toggle('bg-opacity-25', !active);
            if (active) {
                btn.setAttribute('aria-current', 'true');
            } else {
                btn.removeAttribute('aria-current');
            }
        });
    });
})();
