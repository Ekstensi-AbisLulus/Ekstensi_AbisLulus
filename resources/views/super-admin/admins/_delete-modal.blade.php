@php
    $coursesToMove = (int) ($admin->courses_with_trashed_count ?? $admin->courses_count ?? 0);
    $materialsToMove = (int) ($admin->materials_with_trashed_count ?? $admin->materials_count ?? 0);
    $quizzesToMove = (int) ($admin->quizzes_with_trashed_count ?? $admin->quizzes_count ?? 0);
    $eventsToMove = (int) ($admin->events_with_trashed_count ?? $admin->events_count ?? 0);
@endphp

<div
    class="modal fade"
    id="deleteAdminModal-{{ $admin->id }}"
    dusk="delete-modal-{{ $admin->id }}"
    tabindex="-1"
    aria-labelledby="deleteAdminModalLabel-{{ $admin->id }}"
    aria-hidden="true"
>
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-bottom">
                <h3 class="modal-title h6 fw-bold mb-0" id="deleteAdminModalLabel-{{ $admin->id }}">
                    Hapus akun '{{ $admin->name }}'?
                </h3>
                <button
                    type="button"
                    class="btn-close"
                    data-bs-dismiss="modal"
                    aria-label="Tutup"
                    dusk="delete-close-{{ $admin->id }}"
                ></button>
            </div>
            <div class="modal-body">
                <p class="mb-2">
                    Konten dipindahkan ke akunmu dan nama pengunggahnya ikut berubah.
                </p>

                <div class="rounded-3 bg-light border p-3 mb-3 small">
                    <div class="fw-semibold mb-2">Rincian konten yang akan dipindahkan:</div>
                    <ul class="list-unstyled row g-1 mb-0">
                        <li class="col-6">Kursus: <strong>{{ $coursesToMove }}</strong></li>
                        <li class="col-6">Materi: <strong>{{ $materialsToMove }}</strong></li>
                        <li class="col-6">Kuis: <strong>{{ $quizzesToMove }}</strong></li>
                        <li class="col-6">Kegiatan: <strong>{{ $eventsToMove }}</strong></li>
                    </ul>
                </div>

                <div class="alert alert-warning small d-flex align-items-start gap-2 mb-0" role="note">
                    <i class="bi bi-info-circle-fill mt-1 flex-shrink-0" aria-hidden="true"></i>
                    <div>
                        Untuk mencabut akses sementara, nonaktifkan saja akunnya melalui halaman
                        <a
                            href="{{ route('super-admin.admins.edit', $admin) }}"
                            class="alert-link"
                            dusk="delete-deactivate-link-{{ $admin->id }}"
                        >Ubah Akun Admin</a>.
                    </div>
                </div>
            </div>
            <div class="modal-footer border-top">
                <button
                    type="button"
                    class="btn btn-outline-secondary btn-panel"
                    data-bs-dismiss="modal"
                    dusk="delete-cancel-{{ $admin->id }}"
                >
                    Batal
                </button>
                <form method="POST" action="{{ route('super-admin.admins.destroy', $admin) }}" class="d-inline">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-danger btn-panel" dusk="delete-confirm-{{ $admin->id }}">
                        <i class="bi bi-trash" aria-hidden="true"></i>
                        <span>Hapus Akun</span>
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
