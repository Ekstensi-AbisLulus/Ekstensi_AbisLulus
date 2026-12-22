/**
 * A1 — Pelacakan progres menonton video, larangan mempercepat/skip maju, dan kebebasan rewind/review ulang.
 * - YouTube: memakai YouTube IFrame Player API:
 *   1. Kecepatan putar dibatasi maksimal 1x (onPlaybackRateChange + polling).
 *   2. Skip/geser maju melewati maxWatchedSeconds langsung ditarik kembali.
 *   3. Mundur/rewind ke bagian sebelumnya selalu diperbolehkan (tanpa mengurangi maxWatchedSeconds),
 *      dilengkapi tombol pintas Mundur 10 detik & Ulang dari awal.
 * - Non-YouTube (mis. Google Drive): fallback penghitung waktu tonton aktif saat tab terlihat.
 */
(function () {
    const tracker = document.querySelector('[data-video-progress-tracker]');
    if (!tracker) {
        return;
    }

    const endpoint = tracker.dataset.progressUrl;
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const isYoutube = tracker.dataset.isYoutube === 'true';
    const iframeId = tracker.dataset.iframeId;
    const quizUrl = tracker.dataset.quizUrl || '';

    let maxWatched = parseInt(tracker.dataset.initialWatched || '0', 10) || 0;
    let duration = parseInt(tracker.dataset.duration || '0', 10) || 0;
    let completed = tracker.dataset.completed === 'true';
    let lastSyncedWatched = maxWatched;
    let lastSyncAt = 0;
    let lastForceSyncAt = 0;
    let isSyncing = false;
    let pendingEndedSync = false;
    let warningTimeout = null;

    const progressBar = tracker.querySelector('[data-progress-bar]');
    const progressPercent = tracker.querySelector('[data-progress-percent]');
    const progressTime = tracker.querySelector('[data-progress-time]');
    const progressBadge = tracker.querySelector('[data-progress-badge]');
    const skipWarning = tracker.querySelector('[data-skip-warning]');
    const skipWarningText = tracker.querySelector('[data-skip-warning-text]');
    const completedNotice = tracker.querySelector('[data-completed-notice]');
    const rewindButton = tracker.querySelector('[data-rewind-btn]');
    const restartButton = tracker.querySelector('[data-restart-btn]');

    const DEFAULT_SKIP_MESSAGE = 'Video tidak dapat dipercepat atau dilewati maju. Anda tetap dapat memundurkan video untuk menyimak atau review ulang.';

    function formatTime(totalSeconds) {
        const seconds = Math.max(0, Math.floor(totalSeconds));
        const mins = Math.floor(seconds / 60);
        const secs = seconds % 60;
        return `${mins}:${String(secs).padStart(2, '0')}`;
    }

    function computePercent() {
        if (completed) {
            return 100;
        }
        if (duration <= 0) {
            return 0;
        }
        return Math.min(100, Math.round((maxWatched / duration) * 100));
    }

    function updateProgressUi() {
        const pct = computePercent();

        if (progressBar) {
            progressBar.style.width = `${pct}%`;
            progressBar.setAttribute('aria-valuenow', String(pct));
            progressBar.classList.toggle('bg-success', completed);
            progressBar.classList.toggle('bg-primary', !completed);
        }

        if (progressPercent) {
            progressPercent.textContent = `${pct}%`;
        }

        if (progressTime && duration > 0) {
            progressTime.textContent = `${formatTime(completed ? duration : Math.min(maxWatched, duration))} / ${formatTime(duration)}`;
        }

        if (progressBadge) {
            if (completed) {
                progressBadge.className = 'badge bg-success-subtle text-success-emphasis border border-success-subtle';
                progressBadge.innerHTML = '<i class="bi bi-check-circle-fill me-1" aria-hidden="true"></i>Selesai ditonton';
            } else {
                progressBadge.className = 'badge bg-primary-subtle text-primary-emphasis border border-primary-subtle';
                progressBadge.innerHTML = '<i class="bi bi-play-circle me-1" aria-hidden="true"></i>Sedang ditonton';
            }
        }
    }

    function showSkipWarning(message = DEFAULT_SKIP_MESSAGE) {
        if (!skipWarning) {
            return;
        }
        if (skipWarningText) {
            skipWarningText.textContent = message;
        }
        skipWarning.classList.remove('d-none');
        if (warningTimeout) {
            window.clearTimeout(warningTimeout);
        }
        warningTimeout = window.setTimeout(() => {
            skipWarning.classList.add('d-none');
        }, 4500);
    }

    function unlockQuizUi() {
        const wrapper = document.querySelector('[data-quiz-action-wrapper]');
        if (!wrapper || !quizUrl) {
            return;
        }

        const lockedButton = wrapper.querySelector('button[dusk="quiz-button"]');
        if (lockedButton) {
            const link = document.createElement('a');
            link.href = quizUrl;
            link.className = 'btn btn-primary';
            link.setAttribute('dusk', 'quiz-button');
            link.innerHTML = '<i class="bi bi-patch-question me-1" aria-hidden="true"></i>Mulai Kuis';
            lockedButton.replaceWith(link);
        }

        const lockedHelp = wrapper.querySelector('#quizLockedHelp');
        if (lockedHelp) {
            lockedHelp.remove();
        }
    }

    function showCompletedNotice(quizUnlocked) {
        if (!completedNotice) {
            return;
        }

        completedNotice.textContent = quizUnlocked
            ? 'Video selesai ditonton! Tombol Mulai Kuis sekarang sudah terbuka.'
            : 'Video selesai ditonton!';
        completedNotice.classList.remove('d-none');
    }

    async function syncProgress({ force = false, ended = false } = {}) {
        if (!endpoint) {
            return null;
        }

        if (isSyncing) {
            // Jangan sampai sinyal video selesai (ended) hilang bila heartbeat sebelumnya masih berjalan.
            if (ended) {
                pendingEndedSync = true;
            }
            return null;
        }

        const now = Date.now();
        if (force && !ended && (now - lastForceSyncAt < 2000)) {
            return null;
        }

        if (!force && !ended && (maxWatched - lastSyncedWatched < 5) && (now - lastSyncAt < 8000)) {
            return null;
        }

        isSyncing = true;
        lastSyncAt = now;
        if (force) {
            lastForceSyncAt = now;
        }

        try {
            const payload = {
                watched_seconds: Math.max(0, Math.floor(maxWatched)),
                ended,
            };

            if (duration > 0) {
                payload.duration_seconds = Math.ceil(duration);
            }

            const response = await fetch(endpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify(payload),
                credentials: 'same-origin',
            });

            if (!response.ok) {
                return null;
            }

            const data = await response.json();

            if (typeof data.max_watched_seconds === 'number') {
                // Bila video sudah ENDED selagi request ini berjalan (pendingEndedSync), jangan timpa maxWatched
                // dengan nilai lama dari server: sinyal ENDED yang diantrekan harus terkirim dengan posisi akhir video.
                if (!pendingEndedSync) {
                    maxWatched = data.max_watched_seconds;
                }
                lastSyncedWatched = data.max_watched_seconds;
            }

            if (typeof data.duration_seconds === 'number' && data.duration_seconds > 0) {
                duration = data.duration_seconds;
            }

            if (data.skipped) {
                showSkipWarning();
            }

            const wasCompleted = completed;
            if (data.completed) {
                completed = true;
                updateProgressUi();

                if (data.rating_unlocked) {
                    // Materi tanpa kuis selesai ditonton: muat ulang agar pop-up rating wajib muncul.
                    window.location.reload();
                    return data;
                }

                if (data.testimonial_ready) {
                    // Aktivitas ke-3 (atau siklus +3) baru selesai lewat video: muat ulang agar pop-up testimoni langsung muncul otomatis.
                    window.location.reload();
                    return data;
                }

                if (data.quiz_unlocked) {
                    unlockQuizUi();
                    if (!wasCompleted) {
                        showCompletedNotice(true);
                    }
                } else if (!wasCompleted) {
                    showCompletedNotice(false);
                }
            } else {
                updateProgressUi();
            }

            return data;
        } catch {
            return null;
        } finally {
            isSyncing = false;
            if (pendingEndedSync && !completed) {
                pendingEndedSync = false;
                syncProgress({ force: true, ended: true });
            }
        }
    }

    function initYoutubeTracker() {
        const iframe = iframeId ? document.getElementById(iframeId) : null;
        if (!iframe) {
            return;
        }

        let player = null;
        let pollTimer = null;

        function stopPolling() {
            if (pollTimer) {
                window.clearInterval(pollTimer);
                pollTimer = null;
            }
        }

        function enforceNormalPlaybackRate() {
            if (!player || typeof player.getPlaybackRate !== 'function') {
                return;
            }

            const rate = player.getPlaybackRate();
            if (typeof rate === 'number' && rate > 1) {
                player.setPlaybackRate?.(1);
                showSkipWarning('Kecepatan putar tidak dapat dipercepat melebihi 1x. Anda tetap dapat memundurkan video untuk menyimak ulang.');
            }
        }

        function enforceForwardSeekGuard() {
            if (!player || typeof player.getCurrentTime !== 'function') {
                return false;
            }

            const current = player.getCurrentTime() || 0;

            // Hanya melarang skip maju melewati bagian yang belum ditonton; mundur/rewind selalu bebas.
            if (!completed && current > maxWatched + 1.8) {
                showSkipWarning();
                player.seekTo(maxWatched, true);
                return true;
            }

            return false;
        }

        function startPolling() {
            stopPolling();
            pollTimer = window.setInterval(() => {
                if (!player || typeof player.getCurrentTime !== 'function') {
                    return;
                }

                enforceNormalPlaybackRate();

                if (enforceForwardSeekGuard()) {
                    return;
                }

                const current = player.getCurrentTime() || 0;
                const ytDuration = typeof player.getDuration === 'function' ? (player.getDuration() || 0) : 0;

                if (ytDuration > 0) {
                    duration = Math.ceil(ytDuration);
                }

                // Mundur/rewind tidak menurunkan maxWatched, sehingga progres tonton tetap terjaga.
                if (current > maxWatched) {
                    maxWatched = Math.floor(current);
                    updateProgressUi();
                }

                if (!completed && duration > 0 && maxWatched >= Math.floor(duration * 0.95)) {
                    syncProgress({ force: true, ended: false });
                } else if (!completed) {
                    syncProgress();
                }
            }, 250);
        }

        let reviewButtonsBound = false;

        function bindReviewButtons() {
            // onReady bisa terpanggil lebih dari sekali (mis. player dibuat ulang): pasang listener hanya sekali,
            // agar satu klik "Mundur 10 detik" tidak memundurkan video berkali-kali.
            if (reviewButtonsBound) {
                return;
            }
            reviewButtonsBound = true;

            if (rewindButton) {
                rewindButton.disabled = false;
                rewindButton.addEventListener('click', () => {
                    if (!player || typeof player.getCurrentTime !== 'function') {
                        return;
                    }
                    const current = player.getCurrentTime() || 0;
                    player.seekTo(Math.max(0, current - 10), true);
                });
            }

            if (restartButton) {
                restartButton.disabled = false;
                restartButton.addEventListener('click', () => {
                    if (!player || typeof player.seekTo !== 'function') {
                        return;
                    }
                    player.seekTo(0, true);
                    player.playVideo?.();
                });
            }
        }

        function attachPlayer() {
            if (!window.YT || !window.YT.Player) {
                return;
            }

            player = new window.YT.Player(iframeId, {
                events: {
                    onReady: (event) => {
                        const ytDuration = event.target.getDuration?.() || 0;
                        if (ytDuration > 0) {
                            duration = Math.ceil(ytDuration);
                            updateProgressUi();
                        }
                        enforceNormalPlaybackRate();
                        bindReviewButtons();
                    },
                    onPlaybackRateChange: (event) => {
                        if (typeof event.data === 'number' && event.data > 1) {
                            event.target.setPlaybackRate?.(1);
                            showSkipWarning('Kecepatan putar tidak dapat dipercepat melebihi 1x. Anda tetap dapat memundurkan video untuk menyimak ulang.');
                        }
                    },
                    onStateChange: (event) => {
                        const states = window.YT.PlayerState;
                        enforceNormalPlaybackRate();

                        if (event.data === states.PLAYING) {
                            enforceForwardSeekGuard();
                            if (!completed) {
                                // Segarkan last_seen_at di server saat mulai/melanjutkan putar agar jeda idle lama tidak dihitung tonton.
                                syncProgress({ force: true });
                            }
                            startPolling();
                        } else if (event.data === states.BUFFERING) {
                            enforceForwardSeekGuard();
                        } else if (event.data === states.PAUSED) {
                            enforceForwardSeekGuard();
                            stopPolling();
                            if (!completed) {
                                syncProgress({ force: true });
                            }
                        } else if (event.data === states.ENDED) {
                            stopPolling();
                            const ytDuration = player.getDuration?.() || duration;
                            if (ytDuration > 0) {
                                duration = Math.ceil(ytDuration);
                            }

                            // Pastikan pengguna tidak melompat langsung ke akhir video.
                            if (!completed && duration > 0 && maxWatched < Math.max(0, Math.floor(duration * 0.95) - 3)) {
                                showSkipWarning();
                                player.seekTo(maxWatched, true);
                                player.playVideo?.();
                                return;
                            }

                            if (duration > 0) {
                                maxWatched = duration;
                            }
                            updateProgressUi();
                            syncProgress({ force: true, ended: true });
                        }
                    },
                },
            });
        }

        if (window.YT && window.YT.Player) {
            attachPlayer();
            return;
        }

        const previousReady = window.onYouTubeIframeAPIReady;
        window.onYouTubeIframeAPIReady = () => {
            if (typeof previousReady === 'function') {
                previousReady();
            }
            attachPlayer();
        };

        if (!document.querySelector('script[src="https://www.youtube.com/iframe_api"]')) {
            const script = document.createElement('script');
            script.src = 'https://www.youtube.com/iframe_api';
            script.async = true;
            document.head.appendChild(script);
        }
    }

    function initFallbackTimerTracker() {
        // Fallback untuk embed non-YouTube (mis. Google Drive) yang tidak mengekspos API pemutar.
        if (completed) {
            return;
        }

        if (duration <= 0) {
            duration = 60;
        }

        const timer = window.setInterval(() => {
            if (completed) {
                window.clearInterval(timer);
                return;
            }

            if (document.visibilityState !== 'visible') {
                return;
            }

            maxWatched = Math.min(duration, maxWatched + 1);
            updateProgressUi();

            if (maxWatched >= duration) {
                syncProgress({ force: true, ended: true });
                window.clearInterval(timer);
            } else {
                syncProgress();
            }
        }, 1000);
    }

    updateProgressUi();

    if (isYoutube) {
        initYoutubeTracker();
    } else if (!completed) {
        initFallbackTimerTracker();
    }
})();
