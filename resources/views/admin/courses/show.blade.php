@extends('layouts.panel')

@section('title', $course->title)
@section('page-title', 'Manajemen Kursus · Detail Kursus')

@section('content')
    @php
        $topOptionLabel = $topOption?->label ?? 'Sangat Merekomendasikan';
    @endphp

    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
        <div>
            <div class="d-flex align-items-center gap-2 mb-1">
                @if ($course->is_published)
                    <span class="badge text-bg-success">Dipublikasikan</span>
                @else
                    <span class="badge text-bg-secondary">Draf</span>
                @endif
                <span class="text-secondary small">
                    Dibuat {{ $course->created_at?->format('d M Y, H:i') }} oleh <strong>{{ $course->admin?->name ?? 'Admin' }}</strong>
                </span>
            </div>
            <h2 class="h4 fw-bold mb-0">{{ $course->title }}</h2>
        </div>

        <div class="d-flex flex-wrap gap-2 align-self-start align-self-md-center">
            @can('update', $course)
                <a href="{{ route('admin.courses.edit', $course) }}" class="btn btn-primary">
                    <i class="bi bi-pencil me-1" aria-hidden="true"></i>Ubah Kursus
                </a>
            @endcan
            @can('delete', $course)
                <button type="button" class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#deleteCourseModal" dusk="course-delete-button">
                    <i class="bi bi-trash me-1" aria-hidden="true"></i>Hapus Kursus
                </button>
            @endcan
            @if ($course->is_published)
                <a href="{{ route('courses.show', $course) }}" target="_blank" rel="noopener" class="btn btn-outline-primary">
                    <i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>Lihat di Halaman Publik
                </a>
            @endif
            <a href="{{ route('admin.courses.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Kembali ke Daftar
            </a>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-12 col-xl-8">
            <div class="card p-3 p-md-4 mb-4">
                <h3 class="h6 fw-bold mb-3">Deskripsi Kursus</h3>
                <div style="white-space: pre-line;">{{ $course->description }}</div>
            </div>

            <div class="card overflow-hidden">
                <div class="p-3 p-md-4 d-flex align-items-center justify-content-between gap-2 border-bottom">
                    <div>
                        <h3 class="h6 fw-bold mb-0">Video dalam Kursus ({{ $course->materials_count }})</h3>
                        <p class="small text-secondary mb-0 mt-1">Ringkasan dan rincian rating rekomendasi pengguna untuk setiap materi video.</p>
                    </div>
                    @can('create', App\Models\LearningMaterial::class)
                        <a href="{{ route('admin.materials.create', ['course' => $course->id]) }}" class="btn btn-sm btn-primary flex-shrink-0">
                            <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Tambah Materi
                        </a>
                    @endcan
                </div>
                @if ($course->materials->isEmpty())
                    <div class="p-4 text-center text-secondary small">Belum ada video di kursus ini.</div>
                @else
                    <ol class="list-group list-group-flush list-unstyled mb-0" dusk="course-material-list">
                        @foreach ($course->materials as $material)
                            <li class="list-group-item p-3 p-md-4" dusk="course-material-item-{{ $material->id }}">
                                <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-start gap-2">
                                    <div class="d-flex align-items-start gap-2 me-auto">
                                        <span class="badge rounded-pill text-bg-light border text-body flex-shrink-0 mt-1">{{ $loop->iteration }}</span>
                                        <div>
                                            <a href="{{ route('admin.materials.show', $material) }}" class="fw-semibold text-decoration-none">{{ $material->title }}</a>
                                            <div class="small text-secondary mt-1">
                                                Urutan {{ $material->sort_order }}
                                                @if ($material->durationLabel())
                                                    · {{ $material->durationLabel() }}
                                                @endif
                                            </div>

                                            <div class="d-flex flex-wrap align-items-center gap-2 mt-2" dusk="course-material-rating-{{ $material->id }}">
                                                @if ($material->reviews_count > 0)
                                                    <span class="badge text-bg-warning">
                                                        <i class="bi bi-star-fill me-1" aria-hidden="true"></i>{{ number_format($material->average_rating, 1) }} / {{ number_format($maxRatingScale, 1) }}
                                                    </span>
                                                    <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle">
                                                        <i class="bi bi-hand-thumbs-up-fill me-1" aria-hidden="true"></i>{{ $material->top_recommendations_count }} {{ $topOptionLabel }}
                                                    </span>
                                                    <span class="small text-secondary">
                                                        ({{ $material->reviews_count }} rating)
                                                    </span>
                                                    <button
                                                        type="button"
                                                        class="btn btn-link btn-sm p-0 text-decoration-none"
                                                        data-bs-toggle="collapse"
                                                        data-bs-target="#material-rating-detail-{{ $material->id }}"
                                                        aria-expanded="false"
                                                        aria-controls="material-rating-detail-{{ $material->id }}"
                                                        dusk="toggle-rating-detail-{{ $material->id }}"
                                                    >
                                                        Lihat Rincian Rating <i class="bi bi-chevron-down" aria-hidden="true"></i>
                                                    </button>
                                                @else
                                                    <span class="small text-secondary">
                                                        <i class="bi bi-star me-1" aria-hidden="true"></i>Belum ada rating
                                                    </span>
                                                @endif
                                            </div>
                                        </div>
                                    </div>

                                    <div class="flex-shrink-0">
                                        @if ($material->is_published)
                                            <span class="badge text-bg-success bg-opacity-75">Dipublikasikan</span>
                                        @else
                                            <span class="badge text-bg-secondary">Draf</span>
                                        @endif
                                    </div>
                                </div>

                                @if ($material->reviews_count > 0)
                                    <div
                                        class="collapse mt-3"
                                        id="material-rating-detail-{{ $material->id }}"
                                        dusk="course-material-rating-detail-{{ $material->id }}"
                                    >
                                        <div class="border rounded-3 p-3 bg-body-tertiary">
                                            @include('admin.partials.material-rating-breakdown', [
                                                'material' => $material,
                                                'ratingQuestion' => $ratingQuestion,
                                            ])
                                        </div>
                                    </div>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                @endif
            </div>
        </div>

        <div class="col-12 col-xl-4">
            <div class="card p-3 p-md-4 mb-4">
                <h3 class="h6 fw-bold mb-3">Thumbnail Kursus</h3>
                @if ($course->thumbnailSrc())
                    <img src="{{ $course->thumbnailSrc() }}" alt="Thumbnail {{ $course->title }}" class="img-fluid rounded border">
                @else
                    <div class="rounded bg-light border p-4 text-center text-secondary">
                        <i class="bi bi-image fs-2 d-block mb-1" aria-hidden="true"></i>
                        <span class="small">Tidak ada thumbnail</span>
                    </div>
                @endif
            </div>

            <div class="card p-3 p-md-4" dusk="course-rating-summary">
                <h3 class="h6 fw-bold mb-3">Ringkasan Rating Kursus</h3>
                <dl class="row small mb-0">
                    <dt class="col-7 text-secondary">Rata-rata Rating</dt>
                    <dd class="col-5 text-end fw-semibold">
                        @if ($courseAverageRating !== null)
                            <i class="bi bi-star-fill text-warning me-1" aria-hidden="true"></i>{{ number_format($courseAverageRating, 1) }} / {{ number_format($maxRatingScale, 1) }}
                        @else
                            <span class="text-secondary fw-normal">—</span>
                        @endif
                    </dd>

                    <dt class="col-7 text-secondary">Total Pemberi Rating</dt>
                    <dd class="col-5 text-end fw-semibold">{{ $totalRatings }}</dd>

                    <dt class="col-7 text-secondary mb-0">{{ $topOptionLabel }}</dt>
                    <dd class="col-5 text-end fw-semibold text-success mb-0">{{ $totalTopRecommendations }}</dd>
                </dl>
            </div>
        </div>
    </div>

    @can('delete', $course)
        @include('admin.courses._delete-modal', ['course' => $course, 'modalId' => 'deleteCourseModal'])
    @endcan
@endsection
