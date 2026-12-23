import './bootstrap';
import * as bootstrap from 'bootstrap';
import 'bootstrap-icons/font/bootstrap-icons.css';
import './password-toggle';
import './panel-form';
import './avatar-preview';
import './video-progress';
import './testimonial-prompt';

window.bootstrap = bootstrap;

// Tooltip Bootstrap (mis. tombol "Segera tersedia" di riwayat admin).
document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((el) => new bootstrap.Tooltip(el));

// Tombol aria-disabled tetap bisa difokus (untuk tooltip), tetapi aksinya dicegah.
document.addEventListener('click', (event) => {
    if (event.target.closest('button[aria-disabled="true"]')) {
        event.preventDefault();
        event.stopPropagation();
    }
}, true);

// Pop-up modal rating materi (wajib, otomatis terbuka, atau otomatis muncul setelah meninjau hasil kuis hingga akhir).
document.querySelectorAll('[data-mandatory-modal="true"], [data-auto-open-modal="true"], [data-open-on-scroll-end="true"]').forEach((el) => {
    const isMandatory = el.getAttribute('data-mandatory-modal') === 'true';
    const shouldAutoOpen = el.getAttribute('data-auto-open-modal') === 'true';
    const shouldOpenOnScrollEnd = el.getAttribute('data-open-on-scroll-end') === 'true';
    const modal = bootstrap.Modal.getOrCreateInstance(el, isMandatory ? { backdrop: 'static', keyboard: false } : {});

    if (isMandatory) {
        // Kunci modal wajib agar tidak bisa ditutup lewat ESC, klik backdrop, atau pemanggilan hide().
        el.addEventListener('hide.bs.modal', (event) => {
            event.preventDefault();
        });

        const form = el.querySelector('form');
        const clientError = el.querySelector('[data-rating-client-error]');

        if (form && clientError) {
            form.addEventListener('submit', (event) => {
                const selected = form.querySelector('input[name="rating_option_id"]:checked');
                if (!selected) {
                    event.preventDefault();
                    clientError.classList.remove('d-none');
                    clientError.classList.add('d-block');
                }
            });

            form.addEventListener('change', () => {
                clientError.classList.add('d-none');
                clientError.classList.remove('d-block');
            });
        }
    }

    if (shouldAutoOpen) {
        modal.show();
        return;
    }

    if (shouldOpenOnScrollEnd && el.id) {
        const sentinel = document.querySelector(`[data-rating-scroll-sentinel="${el.id}"]`);
        let hasOpened = false;

        const openOnce = (delayMs = 300) => {
            if (hasOpened) {
                return;
            }
            hasOpened = true;
            window.setTimeout(() => {
                modal.show();
            }, delayMs);
        };

        // Jika pengguna membuka modal lebih dulu lewat tombol manual, jangan trigger ulang.
        el.addEventListener('show.bs.modal', () => {
            hasOpened = true;
        });

        const isScrollable = () => document.documentElement.scrollHeight > window.innerHeight + 40;

        if (!sentinel || !isScrollable()) {
            // Halaman pendek tanpa scroll: beri jeda singkat agar pengguna sempat melihat skor, lalu munculkan otomatis.
            openOnce(1200);
            return;
        }

        let userHasScrolled = false;

        const checkBottomReached = () => {
            if (hasOpened || !userHasScrolled) {
                return;
            }

            const rect = sentinel.getBoundingClientRect();
            const nearBottom = window.scrollY + window.innerHeight >= document.documentElement.scrollHeight - 24;

            if (rect.top <= window.innerHeight || nearBottom) {
                openOnce(300);
                window.removeEventListener('scroll', onScroll);
            }
        };

        const onScroll = () => {
            if (window.scrollY > 20) {
                userHasScrolled = true;
            }
            checkBottomReached();
        };

        window.addEventListener('scroll', onScroll, { passive: true });

        if ('IntersectionObserver' in window) {
            const observer = new IntersectionObserver((entries) => {
                if (entries.some((entry) => entry.isIntersecting) && userHasScrolled) {
                    openOnce(300);
                    observer.disconnect();
                    window.removeEventListener('scroll', onScroll);
                }
            }, { threshold: 0.5 });

            observer.observe(sentinel);
        }
    }
});
