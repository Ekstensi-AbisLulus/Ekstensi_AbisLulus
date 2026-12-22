@extends('layouts.panel')

@section('title', 'Tambah Akun Admin')
@section('page-title', 'Tambah Akun Admin')

@section('content')
    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
        <div>
            <h2 class="h5 fw-bold mb-1">Buat Akun Admin Baru</h2>
            <p class="panel-muted small mb-0">
                Akun baru otomatis memiliki peran <strong>Admin</strong> dengan status <strong>Aktif</strong> untuk mengelola konten platform.
            </p>
        </div>
        <a href="{{ route('super-admin.admins.index') }}" class="btn btn-outline-secondary btn-panel align-self-start align-self-md-center" dusk="back-button">
            <i class="bi bi-arrow-left" aria-hidden="true"></i>
            <span>Kembali ke Daftar</span>
        </a>
    </div>

    <div class="row g-4">
        <div class="col-12 col-xl-8">
            <div class="panel-card p-3 p-md-4">
                <h3 class="panel-section-title mb-3 pb-2 border-bottom">Data Akun Admin</h3>

                <form method="POST" action="{{ route('super-admin.admins.store') }}" data-panel-form novalidate dusk="admin-form">
                    @csrf

                    <div class="mb-3">
                        <label for="name" class="panel-form-label">
                            Nama Lengkap <span class="text-danger" aria-hidden="true">*</span>
                        </label>
                        <input
                            type="text"
                            id="name"
                            name="name"
                            dusk="name-input"
                            value="{{ old('name') }}"
                            maxlength="100"
                            autocomplete="name"
                            required
                            placeholder="Contoh: Rina Kartika"
                            class="form-control panel-form-control @error('name') is-invalid @enderror"
                            @error('name') aria-invalid="true" aria-describedby="name-error" @else aria-describedby="name-hint" @enderror
                        >
                        @error('name')
                            <div class="invalid-feedback d-block" id="name-error">{{ $message }}</div>
                        @else
                            <div class="form-text panel-muted" id="name-hint">Maksimal 100 karakter.</div>
                        @enderror
                    </div>

                    <div class="mb-3">
                        <label for="email" class="panel-form-label">
                            Email <span class="text-danger" aria-hidden="true">*</span>
                        </label>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            dusk="email-input"
                            value="{{ old('email') }}"
                            maxlength="150"
                            autocomplete="email"
                            required
                            placeholder="Contoh: admin.komunitas@abislulus.test"
                            class="form-control panel-form-control @error('email') is-invalid @enderror"
                            @error('email') aria-invalid="true" aria-describedby="email-error" @else aria-describedby="email-hint" @enderror
                        >
                        @error('email')
                            <div class="invalid-feedback d-block" id="email-error">{{ $message }}</div>
                        @else
                            <div class="form-text panel-muted" id="email-hint">Gunakan alamat email aktif yang belum terdaftar.</div>
                        @enderror
                    </div>

                    <div class="row g-3 mb-4">
                        <div class="col-12 col-md-6">
                            <label for="password" class="panel-form-label">
                                Password <span class="text-danger" aria-hidden="true">*</span>
                            </label>
                            <div class="input-group has-validation">
                                <input
                                    type="password"
                                    id="password"
                                    name="password"
                                    dusk="password-input"
                                    minlength="8"
                                    autocomplete="new-password"
                                    required
                                    placeholder="Minimal 8 karakter"
                                    class="form-control panel-form-control @error('password') is-invalid @enderror"
                                    @error('password') aria-invalid="true" aria-describedby="password-error" @else aria-describedby="password-hint" @enderror
                                >
                                <button
                                    type="button"
                                    class="btn btn-outline-secondary btn-panel"
                                    data-password-toggle="password"
                                    dusk="toggle-password"
                                    aria-controls="password"
                                    aria-label="Tampilkan password"
                                    aria-pressed="false"
                                >
                                    <i class="bi bi-eye" aria-hidden="true"></i>
                                </button>
                                @error('password')
                                    <div class="invalid-feedback d-block" id="password-error">{{ $message }}</div>
                                @enderror
                            </div>
                            @unless ($errors->has('password'))
                                <div class="form-text panel-muted" id="password-hint">Minimal 8 karakter.</div>
                            @endunless
                        </div>

                        <div class="col-12 col-md-6">
                            <label for="password_confirmation" class="panel-form-label">
                                Konfirmasi Password <span class="text-danger" aria-hidden="true">*</span>
                            </label>
                            <div class="input-group has-validation">
                                <input
                                    type="password"
                                    id="password_confirmation"
                                    name="password_confirmation"
                                    dusk="password-confirmation-input"
                                    autocomplete="new-password"
                                    required
                                    placeholder="Ulangi password"
                                    class="form-control panel-form-control @error('password_confirmation') is-invalid @enderror"
                                    @error('password_confirmation') aria-invalid="true" aria-describedby="password_confirmation-error" @else aria-describedby="password_confirmation-hint" @enderror
                                >
                                <button
                                    type="button"
                                    class="btn btn-outline-secondary btn-panel"
                                    data-password-toggle="password_confirmation"
                                    dusk="toggle-password-confirmation"
                                    aria-controls="password_confirmation"
                                    aria-label="Tampilkan password"
                                    aria-pressed="false"
                                >
                                    <i class="bi bi-eye" aria-hidden="true"></i>
                                </button>
                                @error('password_confirmation')
                                    <div class="invalid-feedback d-block" id="password_confirmation-error">{{ $message }}</div>
                                @enderror
                            </div>
                            @unless ($errors->has('password_confirmation'))
                                <div class="form-text panel-muted" id="password_confirmation-hint">Masukkan kembali password yang sama.</div>
                            @endunless
                        </div>
                    </div>

                    <div class="d-flex flex-wrap gap-2 pt-3 border-top">
                        <button type="submit" class="btn btn-primary btn-panel" data-submit-btn dusk="submit-button">
                            <span data-submit-default>
                                <i class="bi bi-check-lg me-1" aria-hidden="true"></i>Simpan Akun Admin
                            </span>
                            <span class="d-none" data-submit-loading>
                                <span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>
                                Menyimpan...
                            </span>
                        </button>
                        <a href="{{ route('super-admin.admins.index') }}" class="btn btn-outline-secondary btn-panel" dusk="cancel-button">
                            Batal
                        </a>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
