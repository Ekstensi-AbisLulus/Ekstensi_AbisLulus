{{--
    Modal konfirmasi hapus kegiatan. Variabel: $event (dengan active_registrations_count), $modalId.
    Kegiatan mendatang yang masih punya pendaftar aktif harus dibatalkan dulu (server juga mengecek).
--}}
@php($activeCount = (int) $event->active_registrations_count)
@php($deletable = $event->isDeletable($activeCount))
<div class="modal fade" id="{{ $modalId }}" dusk="{{ $modalId }}" tabindex="-1" aria-labelledby="{{ $modalId }}-label" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title h6 fw-bold mb-0" id="{{ $modalId }}-label">
                    <i class="bi bi-exclamation-triangle-fill text-danger me-2" aria-hidden="true"></i>Konfirmasi Hapus Kegiatan
                </h3>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                @if ($deletable)
                    <p class="mb-2">Hapus kegiatan <strong>'{{ $event->title }}'</strong>?</p>
                    <div class="alert alert-danger py-2 px-3 small mb-0">
                        <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
                        Riwayat peserta tetap tersimpan.
                    </div>
                @else
                    <p class="mb-2">Kegiatan <strong>'{{ $event->title }}'</strong> belum dapat dihapus.</p>
                    <div class="alert alert-warning py-2 px-3 small mb-0" dusk="{{ $modalId }}-blocked">
                        <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
                        Kegiatan masih memiliki {{ $activeCount }} pendaftar. Ubah statusnya menjadi Dibatalkan terlebih dahulu.
                    </div>
                @endif
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal" dusk="{{ $modalId }}-cancel">Batal</button>
                @if ($deletable)
                    <form method="POST" action="{{ route('admin.events.destroy', $event) }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger" dusk="{{ $modalId }}-confirm">
                            <i class="bi bi-trash me-1" aria-hidden="true"></i>Ya, Hapus Kegiatan
                        </button>
                    </form>
                @endif
            </div>
        </div>
    </div>
</div>
