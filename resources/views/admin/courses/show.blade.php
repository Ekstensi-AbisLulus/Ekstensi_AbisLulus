@extends('layouts.panel')

@section('title', $course->title)
@section('page-title', 'Manajemen Kursus · Detail Kursus')

@section('content')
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
                    <h3 class="h6 fw-bold mb-0">Video dalam Kursus ({{ $course->materials_count }})</h3>
                    <a href="{{ route('admin.materials.create', ['course' => $course->id]) }}" class="btn btn-sm btn-primary">
                        <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Tambah Materi
                    </a>
                </div>
                @if ($course->materials->isEmpty())
                    <div class="p-4 text-center text-secondary small">Belum ada video di kursus ini.</div>
                @else
                    <ol class="list-group list-group-flush list-group-numbered" dusk="course-material-list">
                        @foreach ($course->materials as $material)
                            <li class="list-group-item d-flex justify-content-between align-items-start gap-2">
                                <div class="ms-2 me-auto">
                                    <a href="{{ route('admin.materials.show', $material) }}" class="fw-semibold text-decoration-none">{{ $material->title }}</a>
                                    <div class="small text-secondary">
                                        Urutan {{ $material->sort_order }}
                                        @if ($material->durationLabel())
                                            · {{ $material->durationLabel() }}
                                        @endif
                                    </div>
                                </div>
                                @if ($material->is_published)
                                    <span class="badge text-bg-success bg-opacity-75">Dipublikasikan</span>
                                @else
                                    <span class="badge text-bg-secondary">Draf</span>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                @endif
            </div>
        </div>

        <div class="col-12 col-xl-4">
            <div class="card p-3 p-md-4">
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
        </div>
    </div>

    @can('delete', $course)
        @include('admin.courses._delete-modal', ['course' => $course, 'modalId' => 'deleteCourseModal'])
    @endcan
@endsection
