@extends('layouts.panel')

@section('title', 'Ubah Akun Admin')
@section('page-title', 'Ubah Akun Admin')

@section('content')
    @php
        $selectedStatus = old('status', $admin->status->value);
    @endphp

    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
        <div>
            <h2 class="h5 fw-bold mb-1">Ubah Data Akun Admin</h2>
            <p class="panel-muted small mb-0">
                Perbarui nama, email, status aktif/nonaktif, atau reset password akun pengelola. Profil organisasi dan foto dikelola di halaman profil admin.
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
                <form method="POST" action="{{ route('super-admin.admins.update', $admin) }}" data-panel-form novalidate dusk="admin-form">
                    @csrf
                    @method('PUT')

                    <h3 class="panel-section-title mb-3 pb-2 border-bottom">Informasi Akun</h3>

                    <div class="mb-3">
                        <label for="name" class="panel-form-label">
                            Nama Lengkap <span class="text-danger" aria-hidden="true">*</span>
                        </label>
                        <input
                            type="text"
                            id="name"
                            name="name"
                            dusk="name-input"
                            value="{{ old('name', $admin->name) }}"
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
                            value="{{ old('email', $admin->email) }}"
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
                            <div class="form-text panel-muted" id="email-hint">Harus unik dan belum dipakai akun lain.</div>
                        @enderror
                    </div>

                    <div class="mb-4">
                        <label for="status" class="panel-form-label">
                            Status Akun <span class="text-danger" aria-hidden="true">*</span>
                        </label>
                        <select
                            id="status"
                            name="status"
                            dusk="status-select"
                            required
                            class="form-select panel-form-select @error('status') is-invalid @enderror"
                            @error('status') aria-invalid="true" aria-describedby="status-error" @else aria-describedby="status-hint" @enderror
                        >
                            @foreach ($statuses as $value => $label)
                                <option value="{{ $value }}" @selected($selectedStatus === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('status')
                            <div class="invalid-feedback d-block" id="status-error">{{ $message }}</div>
                        @else
                            <div class="form-text panel-muted" id="status-hint">
                                Pilih <strong>Nonaktif</strong> untuk mencabut akses login admin sementara.
                            </div>
                        @enderror

                        <div
                            id="inactive-status-warning"
                            dusk="inactive-warning"
                            role="status"
                            class="alert alert-warning d-flex align-items-start gap-2 small mt-3 mb-0 {{ $selectedStatus === \App\Enums\UserStatus::Inactive->value ? '' : 'd-none' }}"
                        >
                            <i class="bi bi-exclamation-triangle-fill mt-1 flex-shrink-0" aria-hidden="true"></i>
                            <div>Admin tidak bisa login. Kontennya tetap tampil, tetapi komunitasnya hilang dari halaman Komunitas.</div>
                        </div>
                    </div>

                    <h3 class="panel-section-title mb-2 pt-3 pb-2 border-top border-bottom">Reset Password</h3>
                    <p class="panel-muted small mb-3">
                        Opsional. Kosongkan kedua kolom di bawah bila tidak ingin mengubah password akun ini.
                    </p>

                    <div class="row g-3 mb-4">
                        <div class="col-12 col-md-6">
                            <label for="password" class="panel-form-label">Password Baru</label>
                            <div class="input-group has-validation">
                                <input
                                    type="password"
                                    id="password"
                                    name="password"
                                    dusk="password-input"
                                    minlength="8"
                                    autocomplete="new-password"
                                    placeholder="Kosongkan jika tidak diubah"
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
                                <div class="form-text panel-muted" id="password-hint">Minimal 8 karakter bila diisi.</div>
                            @endunless
                        </div>

                        <div class="col-12 col-md-6">
                            <label for="password_confirmation" class="panel-form-label">Konfirmasi Password Baru</label>
                            <div class="input-group has-validation">
                                <input
                                    type="password"
                                    id="password_confirmation"
                                    name="password_confirmation"
                                    dusk="password-confirmation-input"
                                    autocomplete="new-password"
                                    placeholder="Ulangi password baru"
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
                                <div class="form-text panel-muted" id="password_confirmation-hint">Samakan dengan password baru.</div>
                            @endunless
                        </div>
                    </div>

                    <div class="d-flex flex-wrap gap-2 pt-3 border-top">
                        <button type="submit" class="btn btn-primary btn-panel" data-submit-btn dusk="submit-button">
                            <span data-submit-default>
                                <i class="bi bi-check-lg me-1" aria-hidden="true"></i>Simpan Perubahan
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

@push('scripts')
    <script>
        (function () {
            const statusSelect = document.getElementById('status');
            const warningBox = document.getElementById('inactive-status-warning');

            if (!statusSelect || !warningBox) return;

            const syncWarning = () => {
                warningBox.classList.toggle('d-none', statusSelect.value !== '{{ \App\Enums\UserStatus::Inactive->value }}');
            };

            statusSelect.addEventListener('change', syncWarning);
            syncWarning();
        })();
    </script>
@endpush
