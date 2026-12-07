@extends('layouts.panel')

@section('title', 'Tambah Kuis')
@section('page-title', 'Manajemen Kuis · Tambah Kuis')

@section('content')
    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
        <div>
            <h2 class="h5 fw-bold mb-1">Tambah Kuis Baru</h2>
            <p class="text-secondary small mb-0">
                Pilih materi, tulis soal, lalu tandai satu jawaban benar untuk setiap soal.
            </p>
        </div>
        <a href="{{ route('admin.quizzes.index') }}" class="btn btn-outline-secondary align-self-start align-self-md-center">
            <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Kembali ke Daftar
        </a>
    </div>

    @if ($materials->isEmpty())
        <div class="card p-4 text-center" dusk="quiz-no-material">
            <i class="bi bi-collection-play fs-1 text-secondary mb-2" aria-hidden="true"></i>
            <h3 class="h6 fw-bold">Belum ada materi yang bisa diberi kuis</h3>
            <p class="text-secondary small mb-3">
                @if ($hasAnyMaterial)
                    Semua materimu sudah memiliki kuis aktif. Satu materi hanya boleh memiliki satu kuis, jadi tambahkan materi baru terlebih dahulu.
                @else
                    Kuis selalu terhubung ke sebuah materi video. Tambahkan materi terlebih dahulu, lalu kembali ke halaman ini.
                @endif
            </p>
            <div>
                <a href="{{ route('admin.materials.create') }}" class="btn btn-primary" dusk="quiz-add-material-link">
                    <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Tambah Materi
                </a>
            </div>
        </div>
    @else
        <div class="card p-3 p-md-4">
            <form method="POST" action="{{ route('admin.quizzes.store') }}" dusk="quiz-form" novalidate>
                @csrf
                @include('admin.quizzes._form')

                <div class="d-flex flex-wrap gap-2 pt-3 border-top">
                    <button type="submit" class="btn btn-primary" dusk="quiz-submit">
                        <i class="bi bi-check-lg me-1" aria-hidden="true"></i>Simpan Kuis
                    </button>
                    <a href="{{ route('admin.quizzes.index') }}" class="btn btn-outline-secondary">Batal</a>
                </div>
            </form>
        </div>
    @endif
@endsection
