{{--
    Modal konfirmasi hapus kuis (soft delete). Variabel: $quiz, $modalId, $attemptsCount (percobaan selesai).
--}}
<div class="modal fade" id="{{ $modalId }}" dusk="{{ $modalId }}" tabindex="-1" aria-labelledby="{{ $modalId }}-label" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title h6 fw-bold mb-0" id="{{ $modalId }}-label">
                    <i class="bi bi-exclamation-triangle-fill text-danger me-2" aria-hidden="true"></i>Konfirmasi Hapus Kuis
                </h3>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2">Hapus kuis <strong>'{{ $quiz->title }}'</strong>?</p>
                @if ($attemptsCount > 0)
                    <div class="alert alert-info py-2 px-3 small mb-2" dusk="{{ $modalId }}-attempts">
                        <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
                        Kuis sudah dikerjakan {{ $attemptsCount }} kali. Nilai pengguna tetap tersimpan di riwayat.
                    </div>
                @endif
                <div class="alert alert-danger py-2 px-3 small mb-0">
                    <i class="bi bi-eye-slash me-1" aria-hidden="true"></i>
                    Kuis akan disembunyikan dari pengguna, dan materinya bisa dibuatkan kuis baru.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal" dusk="{{ $modalId }}-cancel">Batal</button>
                <form method="POST" action="{{ route('admin.quizzes.destroy', $quiz) }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-danger" dusk="{{ $modalId }}-confirm">
                        <i class="bi bi-trash me-1" aria-hidden="true"></i>Ya, Hapus Kuis
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
