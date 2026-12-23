@extends('layouts.panel')

@section('title', 'Manajemen Kuis')
@section('page-title', 'Manajemen Kuis')

@section('content')
    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
        <div>
            <h2 class="h5 fw-bold mb-1">Daftar Kuis</h2>
            <p class="text-secondary small mb-0">
                Periksa soal dan kunci jawaban agar kuis tetap akurat dan relevan dengan materinya.
            </p>
        </div>
        @can('create', App\Models\Quiz::class)
            <a href="{{ route('admin.quizzes.create') }}" class="btn btn-primary align-self-start align-self-md-center" dusk="quiz-create-button">
                <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Tambah Kuis
            </a>
        @endcan
    </div>

    <div class="card p-3 p-md-4 mb-4">
        <form method="GET" action="{{ route('admin.quizzes.index') }}" class="row g-2 align-items-end">
            <div class="col-12 col-md-8 col-lg-9">
                <label for="search" class="form-label fw-medium mb-1">Cari Judul Kuis atau Materi</label>
                <div class="input-group">
                    <span class="input-group-text bg-white"><i class="bi bi-search text-secondary" aria-hidden="true"></i></span>
                    <input type="search" id="search" name="search" value="{{ $search }}" placeholder="Ketik judul kuis atau materi..." class="form-control" dusk="quiz-search-input">
                </div>
            </div>
            <div class="col-12 col-md-4 col-lg-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary flex-grow-1" dusk="quiz-search-button">Cari</button>
                @if ($search !== '')
                    <a href="{{ route('admin.quizzes.index') }}" class="btn btn-outline-secondary">Reset</a>
                @endif
            </div>
        </form>
    </div>

    <div class="card overflow-hidden">
        @if ($quizzes->isEmpty())
            <div class="p-5 text-center text-secondary" dusk="quiz-empty-state">
                <i class="bi bi-patch-question fs-1 d-block mb-2" aria-hidden="true"></i>
                @if ($search !== '')
                    <h3 class="h6 fw-semibold text-body mb-1">Kuis tidak ditemukan</h3>
                    <p class="small mb-0">Tidak ada kuis atau materi dengan judul yang memuat <strong>"{{ $search }}"</strong>.</p>
                @else
                    <h3 class="h6 fw-semibold text-body mb-1">Belum ada kuis</h3>
                    <p class="small mb-3">Buat kuis pertama untuk menguji pemahaman pengguna terhadap materi.</p>
                    @can('create', App\Models\Quiz::class)
                        <a href="{{ route('admin.quizzes.create') }}" class="btn btn-primary">
                            <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Tambah Kuis
                        </a>
                    @endcan
                @endif
            </div>
        @else
            <div class="table-responsive">
                <table class="table align-middle mb-0" dusk="quizzes-table">
                    <thead class="table-light">
                        <tr>
                            <th scope="col" class="ps-4">Judul</th>
                            <th scope="col">Materi Terkait</th>
                            <th scope="col">Jumlah Soal</th>
                            <th scope="col">Jumlah Percobaan</th>
                            @if ($showCreator)
                                <th scope="col">Pembuat</th>
                            @endif
                            <th scope="col">Tanggal Dibuat</th>
                            <th scope="col" class="text-end pe-4">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($quizzes as $quiz)
                            <tr dusk="quiz-row-{{ $quiz->id }}">
                                <td class="ps-4 fw-semibold">
                                    <a href="{{ route('admin.quizzes.show', $quiz) }}" class="text-decoration-none text-body">{{ $quiz->title }}</a>
                                </td>
                                <td class="small">@include('admin.quizzes._material-label', ['quiz' => $quiz, 'link' => false])</td>
                                <td>{{ $quiz->questions_count }} soal</td>
                                <td>{{ $quiz->attempts_count }} percobaan</td>
                                @if ($showCreator)
                                    <td>{{ $quiz->creator?->name ?? 'Admin' }}</td>
                                @endif
                                <td class="text-secondary small">{{ $quiz->created_at?->format('d M Y') }}</td>
                                <td class="text-end pe-4">
                                    <div class="d-inline-flex align-items-center gap-1">
                                        <a href="{{ route('admin.quizzes.show', $quiz) }}" class="btn-icon btn-icon-view" title="Lihat Detail" aria-label="Lihat {{ $quiz->title }}" dusk="quiz-view-{{ $quiz->id }}">
                                            <i class="bi bi-eye" aria-hidden="true"></i>
                                        </a>
                                        @can('update', $quiz)
                                            <a href="{{ route('admin.quizzes.edit', $quiz) }}" class="btn-icon btn-icon-edit" title="Ubah Kuis" aria-label="Ubah {{ $quiz->title }}" dusk="quiz-edit-{{ $quiz->id }}">
                                                <i class="bi bi-pencil" aria-hidden="true"></i>
                                            </a>
                                        @endcan
                                        @can('delete', $quiz)
                                            <button
                                                type="button"
                                                class="btn-icon btn-icon-delete" dusk="quiz-delete-{{ $quiz->id }}"
                                                title="Hapus Kuis"
                                                aria-label="Hapus {{ $quiz->title }}"
                                                data-bs-toggle="modal"
                                                data-bs-target="#deleteQuizModal-{{ $quiz->id }}"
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

            @foreach ($quizzes as $quiz)
                @can('delete', $quiz)
                    @include('admin.quizzes._delete-modal', ['quiz' => $quiz, 'modalId' => 'deleteQuizModal-'.$quiz->id, 'attemptsCount' => $quiz->attempts_count])
                @endcan
            @endforeach

            @if ($quizzes->hasPages())
                <div class="p-3 border-top">
                    {{ $quizzes->links() }}
                </div>
            @endif
        @endif
    </div>
@endsection
