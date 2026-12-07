@extends('layouts.panel')

@section('title', 'Profil Admin')
@section('page-title', 'Profil')

@section('content')
    <div class="row g-4">
        <div class="col-12 col-xl-9">
            <div class="card">
                <div class="card-body p-4">
                    <h2 class="h5 fw-semibold mb-1">Profil Admin</h2>
                    <p class="text-secondary small mb-4">Data ini membantu pengguna mengenal pengelola E-Learning dan program karier.</p>

                    @unless ($profile->isComplete())
                        <div class="alert alert-warning d-flex align-items-center gap-2" role="alert" dusk="profile-alert">
                            <i class="bi bi-exclamation-circle-fill"></i>
                            <div>Lengkapi profilmu agar identitas pengelola jelas.</div>
                        </div>
                    @endunless

                    <form method="POST" action="{{ route('admin.profile.update') }}" enctype="multipart/form-data" novalidate dusk="profile-form">
                        @csrf
                        @method('PUT')

                        {{-- Foto profil --}}
                        <div class="d-flex flex-column flex-sm-row align-items-sm-center gap-3 mb-4">
                            <div class="position-relative">
                                @include('partials.avatar', ['user' => $user, 'size' => 'xl', 'id' => 'avatarPreview'])
                            </div>
                            <div>
                                <label for="avatar" class="form-label fw-medium mb-1">Foto Profil</label>
                                <input type="file" class="form-control @error('avatar') is-invalid @enderror" id="avatar" name="avatar" dusk="avatar-input"
                                    accept=".jpg,.jpeg,.png,image/jpeg,image/png" data-avatar-input="#avatarPreview" aria-describedby="avatarHelp">
                                @error('avatar')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                                <div id="avatarHelp" class="form-text">Format JPG/PNG, maksimal 2 MB. Kosongkan bila tidak ingin mengganti.</div>

                                @if ($profile->avatar_path)
                                    <button type="button" class="btn btn-sm btn-outline-danger mt-2" data-bs-toggle="modal" data-bs-target="#deleteAvatarModal" dusk="delete-avatar-button">
                                        <i class="bi bi-trash3 me-1"></i>Hapus Foto
                                    </button>
                                @endif
                            </div>
                        </div>

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="name" class="form-label fw-medium">Nama Lengkap <span class="text-danger">*</span></label>
                                <input type="text" class="form-control @error('name') is-invalid @enderror" id="name" name="name" dusk="name-input"
                                    value="{{ old('name', $user->name) }}" maxlength="100" autocomplete="name" required>
                                @error('name')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-md-6">
                                <label for="email" class="form-label fw-medium">Email</label>
                                <input type="email" class="form-control bg-light" id="email" dusk="email-input" value="{{ $user->email }}" readonly aria-describedby="emailHelp">
                                <div id="emailHelp" class="form-text">Email tidak dapat diubah.</div>
                            </div>

                            <div class="col-md-6">
                                <label for="phone" class="form-label fw-medium">No. HP/WhatsApp <span class="text-danger">*</span></label>
                                <input type="tel" class="form-control @error('phone') is-invalid @enderror" id="phone" name="phone" dusk="phone-input"
                                    value="{{ old('phone', $profile->phone) }}" placeholder="08123456789" inputmode="tel" autocomplete="tel" required
                                    aria-describedby="phoneHelp">
                                @error('phone')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                                <div id="phoneHelp" class="form-text">10–15 digit, boleh diawali +.</div>
                            </div>

                            {{-- Super Admin tetap memakai field institusi; admin mengisi card Organisasi/Komunitas di bawah. --}}
                            @unless ($user->isAdmin())
                                <div class="col-md-6">
                                    <label for="institution" class="form-label fw-medium">Institusi/Komunitas</label>
                                    <input type="text" class="form-control @error('institution') is-invalid @enderror" id="institution" name="institution" dusk="institution-input"
                                        value="{{ old('institution', $profile->institution) }}" maxlength="150" placeholder="Contoh: Komunitas Digital Talent">
                                    @error('institution')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            @endunless

                            <div class="col-12">
                                <label for="bio" class="form-label fw-medium">Bio</label>
                                <textarea class="form-control @error('bio') is-invalid @enderror" id="bio" name="bio" dusk="bio-input" rows="4" maxlength="1000"
                                    placeholder="Ceritakan singkat pengalaman dan bidang keahlianmu" aria-describedby="bioHelp">{{ old('bio', $profile->bio) }}</textarea>
                                @error('bio')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                                <div id="bioHelp" class="form-text">Maksimal 1000 karakter.</div>
                            </div>
                        </div>

                        @if ($user->isAdmin())
                            @php
                                $selectedType = old('organization_type', $profile->organization_type?->value);
                                $socialFields = [
                                    ['name' => 'instagram_url', 'label' => 'Instagram', 'icon' => 'instagram', 'placeholder' => 'https://instagram.com/komunitasmu'],
                                    ['name' => 'linkedin_url', 'label' => 'LinkedIn', 'icon' => 'linkedin', 'placeholder' => 'https://linkedin.com/company/komunitasmu'],
                                    ['name' => 'website_url', 'label' => 'Website', 'icon' => 'globe', 'placeholder' => 'https://komunitasmu.id'],
                                ];
                            @endphp

                            <div class="card border mt-4 shadow-none" id="organisasi" dusk="organization-card">
                                <div class="card-body p-4">
                                    <h3 class="h6 fw-semibold mb-1">Organisasi / Komunitas</h3>
                                    <p class="text-secondary small mb-3">
                                        Nama ini tampil sebagai pengunggah materi dan penyelenggara kegiatanmu.
                                        Pilih <strong>Komunitas</strong> agar tampil di halaman Komunitas dan pengguna bisa bergabung.
                                    </p>

                                    <fieldset class="mb-3">
                                        <legend class="form-label fw-medium fs-6 mb-1">Jenis <span class="text-danger">*</span></legend>
                                        <div class="d-flex flex-wrap gap-4 @error('organization_type') is-invalid @enderror">
                                            @foreach (\App\Enums\OrganizationType::cases() as $type)
                                                <div class="form-check">
                                                    <input class="form-check-input @error('organization_type') is-invalid @enderror" type="radio" name="organization_type"
                                                        id="organization_type_{{ $type->value }}" value="{{ $type->value }}" dusk="organization-type-{{ $type->value }}"
                                                        @checked($selectedType === $type->value) required>
                                                    <label class="form-check-label" for="organization_type_{{ $type->value }}">{{ $type->label() }}</label>
                                                </div>
                                            @endforeach
                                        </div>
                                        @error('organization_type')
                                            <div class="invalid-feedback d-block">{{ $message }}</div>
                                        @enderror
                                    </fieldset>

                                    <div class="row g-3">
                                        <div class="col-12">
                                            <label for="organization_name" class="form-label fw-medium">Nama Organisasi/Komunitas <span class="text-danger">*</span></label>
                                            <input type="text" class="form-control @error('organization_name') is-invalid @enderror" id="organization_name" name="organization_name"
                                                dusk="organization-name-input" maxlength="150" required placeholder="Contoh: Komunitas Digital Talent Bandung"
                                                value="{{ old('organization_name', $profile->organization_name ?? $profile->institution) }}">
                                            @error('organization_name')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>

                                        <div class="col-12">
                                            <label for="organization_description" class="form-label fw-medium">Deskripsi</label>
                                            <textarea class="form-control @error('organization_description') is-invalid @enderror" id="organization_description" name="organization_description"
                                                dusk="organization-description-input" rows="3" maxlength="1000" aria-describedby="organizationDescriptionHelp"
                                                placeholder="Ceritakan visi dan kegiatan organisasi/komunitasmu">{{ old('organization_description', $profile->organization_description) }}</textarea>
                                            @error('organization_description')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                            <div id="organizationDescriptionHelp" class="form-text">Opsional, maksimal 1000 karakter.</div>
                                        </div>

                                        @foreach ($socialFields as $field)
                                            <div class="col-md-4">
                                                <label for="{{ $field['name'] }}" class="form-label fw-medium">{{ $field['label'] }}</label>
                                                <div class="input-group has-validation">
                                                    <span class="input-group-text"><i class="bi bi-{{ $field['icon'] }}" aria-hidden="true"></i></span>
                                                    <input type="url" class="form-control @error($field['name']) is-invalid @enderror" id="{{ $field['name'] }}" name="{{ $field['name'] }}"
                                                        dusk="{{ str_replace('_', '-', $field['name']) }}-input" maxlength="2048" placeholder="{{ $field['placeholder'] }}"
                                                        value="{{ old($field['name'], $profile->{$field['name']}) }}">
                                                    @error($field['name'])
                                                        <div class="invalid-feedback">{{ $message }}</div>
                                                    @enderror
                                                </div>
                                            </div>
                                        @endforeach

                                        <div class="col-12">
                                            <label for="join_url" class="form-label fw-medium">Link Gabung</label>
                                            <div class="input-group has-validation">
                                                <span class="input-group-text"><i class="bi bi-people" aria-hidden="true"></i></span>
                                                <input type="url" class="form-control @error('join_url') is-invalid @enderror" id="join_url" name="join_url" dusk="join-url-input"
                                                    maxlength="2048" placeholder="https://chat.whatsapp.com/…" aria-describedby="joinUrlHelp"
                                                    value="{{ old('join_url', $profile->join_url) }}">
                                                @error('join_url')
                                                    <div class="invalid-feedback">{{ $message }}</div>
                                                @enderror
                                            </div>
                                            <div id="joinUrlHelp" class="form-text">Wajib bila jenis = Komunitas. Contoh: link grup WhatsApp, Telegram, Discord, atau formulir pendaftaran.</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endif

                        <div class="d-flex justify-content-end mt-4">
                            <button type="submit" class="btn btn-primary" dusk="profile-submit">
                                <i class="bi bi-check2-circle me-1"></i>Simpan Perubahan
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            {{-- PBI-08: Ubah Password --}}
            <div class="card mt-4" id="ubah-password" dusk="password-card">
                <div class="card-body p-4">
                    <h2 class="h5 fw-semibold mb-1">Ubah Password</h2>
                    <p class="text-secondary small mb-4">Masukkan password lama untuk mengonfirmasi bahwa ini memang kamu.</p>

                    <form method="POST" action="{{ route('admin.profile.password.update') }}" novalidate dusk="password-form">
                        @csrf
                        @method('PUT')

                        @php
                            $passwordFields = [
                                ['name' => 'current_password', 'label' => 'Password Lama', 'autocomplete' => 'current-password', 'col' => 'col-12 col-md-6'],
                                ['name' => 'password', 'label' => 'Password Baru', 'autocomplete' => 'new-password', 'col' => 'col-md-6', 'hint' => 'Minimal 8 karakter.'],
                                ['name' => 'password_confirmation', 'label' => 'Konfirmasi Password Baru', 'autocomplete' => 'new-password', 'col' => 'col-md-6'],
                            ];
                        @endphp

                        <div class="row g-3">
                            @foreach ($passwordFields as $field)
                                @if ($loop->index === 1)
                                    <div class="w-100 d-none d-md-block m-0"></div>
                                @endif
                                <div class="{{ $field['col'] }}">
                                    <label for="{{ $field['name'] }}" class="form-label fw-medium">{{ $field['label'] }} <span class="text-danger">*</span></label>
                                    <div class="input-group has-validation">
                                        <input type="password" class="form-control @error($field['name'], 'updatePassword') is-invalid @enderror"
                                            id="{{ $field['name'] }}" name="{{ $field['name'] }}" dusk="{{ $field['name'] }}-input" autocomplete="{{ $field['autocomplete'] }}" required>
                                        <button type="button" class="btn btn-outline-secondary" data-password-toggle="{{ $field['name'] }}" dusk="toggle-{{ $field['name'] }}"
                                            aria-controls="{{ $field['name'] }}" aria-label="Tampilkan password" aria-pressed="false">
                                            <i class="bi bi-eye" aria-hidden="true"></i>
                                        </button>
                                        @error($field['name'], 'updatePassword')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                    @isset($field['hint'])
                                        <div class="form-text">{{ $field['hint'] }}</div>
                                    @endisset
                                </div>
                            @endforeach
                        </div>

                        <div class="d-flex justify-content-end mt-4">
                            <button type="submit" class="btn btn-primary" dusk="password-submit">
                                <i class="bi bi-shield-lock me-1"></i>Ubah Password
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    {{-- PBI-08: Modal konfirmasi hapus foto (form terpisah, tidak bersarang di form profil) --}}
    @if ($profile->avatar_path)
        <div class="modal fade" id="deleteAvatarModal" dusk="delete-avatar-modal" tabindex="-1" aria-labelledby="deleteAvatarModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content border-0">
                    <div class="modal-header border-0 pb-0">
                        <h2 class="modal-title h5" id="deleteAvatarModalLabel">Hapus foto profil?</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup" dusk="delete-avatar-close"></button>
                    </div>
                    <div class="modal-body">
                        Foto profilmu akan dihapus dan diganti dengan avatar default (inisial nama).
                    </div>
                    <div class="modal-footer border-0 pt-0">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal" dusk="delete-avatar-cancel">Batal</button>
                        <form method="POST" action="{{ route('admin.profile.avatar.destroy') }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-danger" dusk="delete-avatar-confirm"><i class="bi bi-trash3 me-1"></i>Hapus Foto</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    @endif
@endsection
