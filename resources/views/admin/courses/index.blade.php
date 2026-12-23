@extends('layouts.panel')

@section('title', 'Manajemen Kursus')
@section('page-title', 'Manajemen Kursus')

@section('content')
    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
        <div>
            <h2 class="h5 fw-bold mb-1">Daftar Kursus</h2>
            <p class="text-secondary small mb-0">
                Kursus mengelompokkan video pembelajaran. Buat kursus dulu sebelum menambah materi.
            </p>
        </div>
        @can('create', App\Models\Course::class)
            <a href="{{ route('admin.courses.create') }}" class="btn btn-primary align-self-start align-self-md-center" dusk="course-create-button">
                <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Tambah Kursus Baru
            </a>
        @endcan
    </div>

    <div class="card p-3 p-md-4 mb-4">
        <form method="GET" action="{{ route('admin.courses.index') }}" class="row g-2 align-items-end">
            <div class="col-12 col-md-8 col-lg-9">
                <label for="search" class="form-label fw-medium mb-1">Cari Judul Kursus</label>
                <div class="input-group">
                    <span class="input-group-text bg-white"><i class="bi bi-search text-secondary" aria-hidden="true"></i></span>
                    <input type="search" id="search" name="search" value="{{ $search }}" placeholder="Ketik judul kursus..." class="form-control">
                </div>
            </div>
            <div class="col-12 col-md-4 col-lg-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary flex-grow-1">Cari</button>
                @if ($search !== '')
                    <a href="{{ route('admin.courses.index') }}" class="btn btn-outline-secondary">Reset</a>
                @endif
            </div>
        </form>
    </div>

    <div class="card overflow-hidden">
        @if ($courses->isEmpty())
            <div class="p-5 text-center text-secondary" dusk="course-empty-state">
                <i class="bi bi-collection fs-1 d-block mb-2" aria-hidden="true"></i>
                @if ($search !== '')
                    <h3 class="h6 fw-semibold text-body mb-1">Kursus tidak ditemukan</h3>
                    <p class="small mb-0">Tidak ada kursus dengan judul yang memuat <strong>"{{ $search }}"</strong>.</p>
                @else
                    <h3 class="h6 fw-semibold text-body mb-1">Belum ada kursus</h3>
                    <p class="small mb-3">Buat kursus pertama agar materi video dapat dikelompokkan.</p>
                    @can('create', App\Models\Course::class)
                        <a href="{{ route('admin.courses.create') }}" class="btn btn-primary">
                            <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Tambah Kursus Baru
                        </a>
                    @endcan
                @endif
            </div>
        @else
            <div class="table-responsive">
                <table class="table align-middle mb-0" dusk="courses-table">
                    <thead class="table-light">
                        <tr>
                            <th scope="col" class="ps-4" style="width: 112px;">Thumbnail</th>
                            <th scope="col">Judul</th>
                            <th scope="col">Jumlah Video</th>
                            <th scope="col">Pembuat</th>
                            <th scope="col">Tanggal Dibuat</th>
                            <th scope="col" class="text-end pe-4">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($courses as $course)
                            <tr dusk="course-row-{{ $course->id }}">
                                <td class="ps-4">
                                    @if ($course->thumbnailSrc())
                                        <img src="{{ $course->thumbnailSrc() }}" alt="Thumbnail {{ $course->title }}" width="88" height="50" class="rounded object-fit-cover border">
                                    @else
                                        <div class="rounded bg-light border d-flex align-items-center justify-content-center text-secondary" style="width: 88px; height: 50px;">
                                            <i class="bi bi-collection fs-5" aria-hidden="true"></i>
                                        </div>
                                    @endif
                                </td>
                                <td>
                                    <div class="fw-semibold">
                                        <a href="{{ route('admin.courses.show', $course) }}" class="text-decoration-none text-body">{{ $course->title }}</a>
                                    </div>
                                    @if ($course->is_published)
                                        <span class="badge text-bg-success bg-opacity-75 mt-1">Dipublikasikan</span>
                                    @else
                                        <span class="badge text-bg-secondary mt-1">Draf</span>
                                    @endif
                                </td>
                                <td>{{ $course->materials_count }} video</td>
                                <td>{{ $course->admin?->name ?? 'Admin' }}</td>
                                <td class="text-secondary small">{{ $course->created_at?->format('d M Y') }}</td>
                                <td class="text-end pe-4">
                                    <div class="d-inline-flex align-items-center gap-1">
                                        <a href="{{ route('admin.courses.show', $course) }}" class="btn-icon btn-icon-view" title="Lihat Detail" aria-label="Lihat {{ $course->title }}">
                                            <i class="bi bi-eye" aria-hidden="true"></i>
                                        </a>
                                        @can('update', $course)
                                            <a href="{{ route('admin.courses.edit', $course) }}" class="btn-icon btn-icon-edit" title="Ubah Kursus" aria-label="Ubah {{ $course->title }}" dusk="course-edit-{{ $course->id }}">
                                                <i class="bi bi-pencil" aria-hidden="true"></i>
                                            </a>
                                        @endcan
                                        @can('delete', $course)
                                            <button
                                                type="button"
                                                class="btn-icon btn-icon-delete" dusk="course-delete-{{ $course->id }}"
                                                title="Hapus Kursus"
                                                aria-label="Hapus {{ $course->title }}"
                                                data-bs-toggle="modal"
                                                data-bs-target="#deleteCourseModal-{{ $course->id }}"
                                            >
                                                <i class="bi bi-trash" aria-hidden="true"></i>
                                            </button>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @foreach ($courses as $course)
                @can('delete', $course)
                    @include('admin.courses._delete-modal', ['course' => $course, 'modalId' => 'deleteCourseModal-'.$course->id])
                @endcan
            @endforeach

            @if ($courses->hasPages())
                <div class="p-3 border-top">
                    {{ $courses->links() }}
                </div>
            @endif
        @endif
    </div>
@endsection
