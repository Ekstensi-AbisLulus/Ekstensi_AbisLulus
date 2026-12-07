{{--
    Modal konfirmasi hapus kursus. Variabel: $course (dengan materials_count), $modalId.
    Kursus yang masih punya materi aktif tidak bisa dihapus (server juga mengecek).
--}}
<div class="modal fade" id="{{ $modalId }}" dusk="{{ $modalId }}" tabindex="-1" aria-labelledby="{{ $modalId }}-label" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title h6 fw-bold mb-0" id="{{ $modalId }}-label">
                    <i class="bi bi-exclamation-triangle-fill text-danger me-2" aria-hidden="true"></i>Konfirmasi Hapus Kursus
                </h3>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                @if ($course->materials_count > 0)
                    <p class="mb-2">Kursus <strong>"{{ $course->title }}"</strong> belum dapat dihapus.</p>
                    <div class="alert alert-warning py-2 px-3 small mb-0">
                        <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
                        Kursus ini masih memiliki {{ $course->materials_count }} materi aktif. Pindahkan atau hapus materinya terlebih dahulu.
                    </div>
                @else
                    <p class="mb-2">Apakah Anda yakin ingin menghapus kursus <strong>"{{ $course->title }}"</strong>?</p>
                    <div class="alert alert-danger py-2 px-3 small mb-0">
                        <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
                        Kursus akan disembunyikan dari pengguna dan tidak dapat dipilih lagi saat menambah materi.
                    </div>
                @endif
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                @if ($course->materials_count === 0)
                    <form method="POST" action="{{ route('admin.courses.destroy', $course) }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger" dusk="{{ $modalId }}-confirm">
                            <i class="bi bi-trash me-1" aria-hidden="true"></i>Ya, Hapus Kursus
                        </button>
                    </form>
                @endif
            </div>
        </div>
    </div>
</div>
