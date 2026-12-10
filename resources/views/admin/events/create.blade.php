@extends('layouts.panel')

@section('title', 'Tambah Kegiatan')
@section('page-title', 'Manajemen Kegiatan · Tambah Kegiatan')

@section('content')
    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
        <div>
            <h2 class="h5 fw-bold mb-1">Tambah Kegiatan</h2>
            <p class="text-secondary small mb-0">
                Buat kegiatan karir webinar agar pengguna dapat mendaftar dan mengikutinya.
            </p>
        </div>
        <a href="{{ route('admin.events.index') }}" class="btn btn-outline-secondary align-self-start align-self-md-center">
            <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Kembali ke Daftar
        </a>
    </div>

    <div class="card p-3 p-md-4">
        <form method="POST" action="{{ route('admin.events.store') }}" enctype="multipart/form-data" dusk="event-form" novalidate>
            @csrf
            @include('admin.events._form')

            <div class="d-flex flex-wrap gap-2 pt-3 border-top">
                <button type="submit" class="btn btn-primary" dusk="event-submit">
                    <i class="bi bi-check-lg me-1" aria-hidden="true"></i>Simpan Kegiatan
                </button>
                <a href="{{ route('admin.events.index') }}" class="btn btn-outline-secondary" dusk="event-cancel">Batal</a>
            </div>
        </form>
    </div>
@endsection
