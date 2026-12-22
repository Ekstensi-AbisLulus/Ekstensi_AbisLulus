@extends('layouts.panel')

@section('title', $material->title)
@section('page-title', 'Manajemen E-Learning · Detail Materi')

@section('content')
    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
        <div>
            <div class="d-flex align-items-center gap-2 mb-1">
                @if ($material->is_published)
                    <span class="badge text-bg-success" dusk="status-badge">Dipublikasikan</span>
                @else
                    <span class="badge text-bg-secondary" dusk="status-badge">Draf</span>
                @endif
                <span class="text-secondary small">
                    Diunggah {{ $material->created_at?->format('d M Y, H:i') }} oleh <strong>{{ $material->admin?->name ?? 'Admin' }}</strong>
                </span>
            </div>
            <h2 class="h4 fw-bold mb-0">{{ $material->title }}</h2>
        </div>

        <div class="d-flex flex-wrap gap-2 align-self-start align-self-md-center">
            @can('update', $material)
                <a href="{{ route('admin.materials.edit', $material) }}" class="btn btn-primary" dusk="edit-button">
                    <i class="bi bi-pencil me-1" aria-hidden="true"></i>Ubah Materi
                </a>
            @endcan
            @can('delete', $material)
                <button
                    type="button"
                    class="btn btn-danger"
                    data-bs-toggle="modal"
                    data-bs-target="#deleteMaterialModal" dusk="delete-button"
                >
                    <i class="bi bi-trash me-1" aria-hidden="true"></i>Hapus Materi
                </button>
            @endcan
            @if ($material->isVisible())
                <a href="{{ route('materials.show', $material) }}" target="_blank" rel="noopener" class="btn btn-outline-primary">
                    <i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>Lihat di Halaman Publik
                </a>
            @endif
            <a href="{{ route('admin.materials.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Kembali ke Daftar
            </a>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-12 col-xl-8">
            <div class="card p-3 p-md-4 mb-4">
                <h3 class="h6 fw-bold mb-3">Pratinjau Video Pembelajaran</h3>

                @if ($material->videoEmbedUrl())
                    <div class="ratio ratio-16x9 rounded overflow-hidden bg-dark mb-3">
                        <iframe dusk="video-embed"
                            src="{{ $material->videoEmbedUrl() }}"
                            title="Video {{ $material->title }}"
                            allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                            allowfullscreen
                        ></iframe>
                    </div>
                @endif

                <div class="small text-secondary d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <span>
                        <i class="bi bi-link-45deg me-1" aria-hidden="true"></i>Tautan asli:
                        <a href="{{ $material->video_url }}" target="_blank" rel="noopener" class="text-break">{{ $material->video_url }}</a>
                    </span>
                </div>
            </div>

            <div class="card p-3 p-md-4 mb-4">
                <h3 class="h6 fw-bold mb-3">Deskripsi Materi</h3>
                <div class="text-body" style="white-space: pre-line;" dusk="description">{{ $material->description }}</div>
            </div>

            <div class="card p-3 p-md-4" dusk="admin-material-ratings">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <h3 class="h6 fw-bold mb-0">Rating Rekomendasi Pengguna</h3>
                    @if ($material->reviews_count > 0)
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span class="badge text-bg-warning">
                                <i class="bi bi-star-fill me-1" aria-hidden="true"></i>{{ number_format($material->average_rating, 1) }} / {{ number_format($maxRatingScale, 1) }}
                            </span>
                            <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle">
                                <i class="bi bi-hand-thumbs-up-fill me-1" aria-hidden="true"></i>{{ $topRecommendationsCount }} {{ $topOption?->label ?? 'Sangat Merekomendasikan' }}
                            </span>
                        </div>
                    @endif
                </div>

                @include('admin.partials.material-rating-breakdown', [
                    'material' => $material,
                    'ratingQuestion' => $ratingQuestion,
                ])
            </div>
        </div>

        <div class="col-12 col-xl-4">
            <div class="card p-3 p-md-4 mb-4">
                <h3 class="h6 fw-bold mb-3">Thumbnail Materi</h3>
                @if ($material->thumbnailSrc())
                    <img
                        src="{{ $material->thumbnailSrc() }}"
                        alt="Thumbnail {{ $material->title }}"
                        class="img-fluid rounded border mb-2" dusk="thumbnail"
                    >
                @else
                    <div class="rounded bg-light border p-4 text-center text-secondary">
                        <i class="bi bi-image fs-2 d-block mb-1" aria-hidden="true"></i>
                        <span class="small">Tidak ada thumbnail khusus</span>
                    </div>
                @endif
            </div>

            <div class="card p-3 p-md-4">
                <h3 class="h6 fw-bold mb-3">Ringkasan Informasi</h3>
                <dl class="row small mb-0" dusk="summary">
                    <dt class="col-5 text-secondary">Pembuat</dt>
                    <dd class="col-7 fw-medium">{{ $material->admin?->name ?? 'Admin' }}</dd>

                    <dt class="col-5 text-secondary">Kursus</dt>
                    <dd class="col-7">
                        @if ($material->course)
                            <a href="{{ route('admin.courses.show', $material->course) }}" class="text-decoration-none">{{ $material->course->title }}</a>
                        @else
                            <span class="text-secondary">Belum dikaitkan</span>
                        @endif
                    </dd>

                    <dt class="col-5 text-secondary">Urutan</dt>
                    <dd class="col-7">{{ $material->sort_order ?: '—' }}</dd>

                    <dt class="col-5 text-secondary">Durasi</dt>
                    <dd class="col-7">{{ $material->durationLabel() ?? '—' }}</dd>

                    <dt class="col-5 text-secondary">Status</dt>
                    <dd class="col-7">{{ $material->is_published ? 'Dipublikasikan' : 'Draf' }}</dd>

                    <dt class="col-5 text-secondary">Rating Rata-rata</dt>
                    <dd class="col-7">
                        @if ($material->average_rating !== null)
                            <i class="bi bi-star-fill text-warning me-1" aria-hidden="true"></i>{{ number_format($material->average_rating, 1) }}
                            <span class="text-secondary">({{ $material->reviews_count }} rating)</span>
                        @else
                            <span class="text-secondary">Belum ada rating</span>
                        @endif
                    </dd>

                    <dt class="col-5 text-secondary">{{ $topOption?->label ?? 'Sangat Merekomendasikan' }}</dt>
                    <dd class="col-7 fw-medium text-success">{{ $topRecommendationsCount }} pengguna</dd>

                    <dt class="col-5 text-secondary mb-0">Kuis Terkait</dt>
                    <dd class="col-7 mb-0">
                        {{ $material->quizzes->count() }} kuis
                        @foreach ($material->quizzes as $quiz)
                            <div>
                                @can('view', $quiz)
                                    <a href="{{ route('admin.quizzes.show', $quiz) }}" class="text-decoration-none" dusk="material-quiz-link">
                                        <i class="bi bi-patch-question me-1" aria-hidden="true"></i>{{ $quiz->title }}
                                    </a>
                                @else
                                    <span class="text-secondary">{{ $quiz->title }}</span>
                                @endcan
                            </div>
                        @endforeach
                        @if ($material->quizzes->isEmpty())
                            @can('update', $material)
                                · <a href="{{ route('admin.quizzes.create', ['material' => $material->id]) }}" class="text-decoration-none" dusk="material-create-quiz-link">
                                    <i class="bi bi-plus-lg" aria-hidden="true"></i> Buat kuis
                                </a>
                            @endcan
                        @endif
                    </dd>
                </dl>
            </div>
        </div>
    </div>

    @can('delete', $material)
        <div
            class="modal fade"
            id="deleteMaterialModal" dusk="delete-modal"
            tabindex="-1"
            aria-labelledby="deleteMaterialModalLabel"
            aria-hidden="true"
        >
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h3 class="modal-title h6 fw-bold mb-0" id="deleteMaterialModalLabel">
                            <i class="bi bi-exclamation-triangle-fill text-danger me-2" aria-hidden="true"></i>Konfirmasi Hapus Materi
                        </h3>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup" dusk="delete-close"></button>
                    </div>
                    <div class="modal-body">
                        <p class="mb-2">
                            Apakah Anda yakin ingin menghapus materi pembelajaran <strong>"{{ $material->title }}"</strong>?
                        </p>
                        <div class="alert alert-danger py-2 px-3 small mb-0">
                            <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
                            <strong>Perhatian:</strong> Tindakan ini tidak dapat dibatalkan. Materi akan disembunyikan dari pengguna dan admin; riwayat kuis, ulasan, dan progres pengguna tetap tersimpan.
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal" dusk="delete-cancel">
                            Batal
                        </button>
                        <form method="POST" action="{{ route('admin.materials.destroy', $material) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-danger" dusk="delete-confirm">
                                <i class="bi bi-trash me-1" aria-hidden="true"></i>Ya, Hapus Materi
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    @endcan
@endsection
