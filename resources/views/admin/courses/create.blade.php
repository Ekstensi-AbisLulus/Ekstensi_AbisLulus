@extends('layouts.panel')

@section('title', 'Tambah Kursus')
@section('page-title', 'Manajemen Kursus · Tambah Kursus')

@section('content')
    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
        <div>
            <h2 class="h5 fw-bold mb-1">Tambah Kursus Baru</h2>
            <p class="text-secondary small mb-0">
                Buat kursus terlebih dahulu, lalu tambahkan video pembelajaran ke dalamnya.
            </p>
        </div>
        <a href="{{ route('admin.courses.index') }}" class="btn btn-outline-secondary align-self-start align-self-md-center">
            <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Kembali ke Daftar
        </a>
    </div>

    <div class="card p-3 p-md-4">
        <form method="POST" action="{{ route('admin.courses.store') }}" enctype="multipart/form-data" dusk="course-form" novalidate>
            @csrf
            @include('admin.courses._form')

            <div class="d-flex flex-wrap gap-2 pt-3 border-top">
                <button type="submit" class="btn btn-primary" dusk="course-submit">
                    <i class="bi bi-check-lg me-1" aria-hidden="true"></i>Simpan Kursus
                </button>
                <a href="{{ route('admin.courses.index') }}" class="btn btn-outline-secondary">Batal</a>
            </div>
        </form>
    </div>
@endsection
