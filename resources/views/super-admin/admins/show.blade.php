@extends('layouts.panel')

@section('title', 'Detail Akun Admin')
@section('page-title', 'Detail Akun Admin')

@section('content')
    @php
        $profile = $admin->profile;
        $organizationName = trim((string) ($profile?->organization_name ?: $profile?->institution));
        $organizationTypeLabel = $profile?->organization_type?->label();
        $socialLinks = array_filter([
            'Instagram' => $profile?->instagram_url,
            'LinkedIn' => $profile?->linkedin_url,
            'Website' => $profile?->website_url,
            'Link Gabung Komunitas' => $profile?->join_url,
        ]);
    @endphp

    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
        <div class="d-flex align-items-center gap-3">
            @include('partials.avatar', ['user' => $admin, 'size' => 'lg'])
            <div>
                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                    <h2 class="h5 fw-bold mb-0" dusk="admin-name">{{ $admin->name }}</h2>
                    @if ($admin->status === \App\Enums\UserStatus::Active)
                        <span class="badge-status badge-status-active" dusk="admin-status">{{ $admin->status->label() }}</span>
                    @else
                        <span class="badge-status badge-status-inactive" dusk="admin-status">{{ $admin->status->label() }}</span>
                    @endif
                </div>
                <p class="panel-muted small mb-0">
                    {{ $admin->email }} &middot; Dibuat pada {{ $admin->created_at?->format('d M Y') ?? '-' }}
                </p>
            </div>
        </div>

        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('super-admin.admins.edit', $admin) }}" class="btn btn-primary btn-panel" dusk="edit-button">
                <i class="bi bi-pencil" aria-hidden="true"></i>
                <span>Ubah Akun</span>
            </a>
            <button
                type="button"
                class="btn btn-outline-danger btn-panel"
                dusk="delete-button"
                data-bs-toggle="modal"
                data-bs-target="#deleteAdminModal-{{ $admin->id }}"
            >
                <i class="bi bi-trash" aria-hidden="true"></i>
                <span>Hapus Akun</span>
            </button>
            <a href="{{ route('super-admin.admins.index') }}" class="btn btn-outline-secondary btn-panel" dusk="back-button">
                <i class="bi bi-arrow-left" aria-hidden="true"></i>
                <span>Kembali ke Daftar</span>
            </a>
        </div>
    </div>

    <div class="row g-3 mb-4" dusk="content-stats">
        <div class="col-6 col-lg-3">
            <div class="panel-card p-3 p-md-4 h-100" dusk="stat-courses">
                <div class="small panel-muted mb-1">Kursus</div>
                <div class="h3 fw-bold mb-0">{{ $admin->courses_count }}</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="panel-card p-3 p-md-4 h-100" dusk="stat-materials">
                <div class="small panel-muted mb-1">Materi E-Learning</div>
                <div class="h3 fw-bold mb-0">{{ $admin->materials_count }}</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="panel-card p-3 p-md-4 h-100" dusk="stat-quizzes">
                <div class="small panel-muted mb-1">Kuis</div>
                <div class="h3 fw-bold mb-0">{{ $admin->quizzes_count }}</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="panel-card p-3 p-md-4 h-100" dusk="stat-events">
                <div class="small panel-muted mb-1">Kegiatan</div>
                <div class="h3 fw-bold mb-0">{{ $admin->events_count }}</div>
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-12 col-lg-6">
            <div class="panel-card p-3 p-md-4 h-100" dusk="profile-card">
                <h3 class="panel-section-title mb-3 pb-2 border-bottom">Profil &amp; Kontak</h3>
                <dl class="row mb-0 small">
                    <dt class="col-sm-4 panel-muted">Nama Lengkap</dt>
                    <dd class="col-sm-8 fw-medium">{{ $admin->name }}</dd>

                    <dt class="col-sm-4 panel-muted">Email</dt>
                    <dd class="col-sm-8">{{ $admin->email }}</dd>

                    <dt class="col-sm-4 panel-muted">No. HP / WhatsApp</dt>
                    <dd class="col-sm-8">{{ filled($profile?->phone) ? $profile->phone : '-' }}</dd>

                    <dt class="col-sm-4 panel-muted">Alamat</dt>
                    <dd class="col-sm-8">{{ filled($profile?->address) ? $profile->address : '-' }}</dd>

                    <dt class="col-sm-4 panel-muted">Status Akun</dt>
                    <dd class="col-sm-8">{{ $admin->status->label() }}</dd>

                    <dt class="col-sm-4 panel-muted">Tanggal Dibuat</dt>
                    <dd class="col-sm-8">{{ $admin->created_at?->format('d M Y H:i') ?? '-' }}</dd>

                    <dt class="col-sm-4 panel-muted mb-0">Bio</dt>
                    <dd class="col-sm-8 mb-0">{{ filled($profile?->bio) ? $profile->bio : '-' }}</dd>
                </dl>
            </div>
        </div>

        <div class="col-12 col-lg-6">
            <div class="panel-card p-3 p-md-4 h-100" dusk="organization-card">
                <h3 class="panel-section-title mb-3 pb-2 border-bottom">Organisasi / Komunitas</h3>
                <dl class="row mb-0 small">
                    <dt class="col-sm-4 panel-muted">Nama</dt>
                    <dd class="col-sm-8 fw-medium">{{ $organizationName !== '' ? $organizationName : '-' }}</dd>

                    <dt class="col-sm-4 panel-muted">Jenis</dt>
                    <dd class="col-sm-8">{{ $organizationTypeLabel ?? '-' }}</dd>

                    <dt class="col-sm-4 panel-muted">Deskripsi</dt>
                    <dd class="col-sm-8">{{ filled($profile?->organization_description) ? $profile->organization_description : '-' }}</dd>

                    <dt class="col-sm-4 panel-muted mb-0">Tautan</dt>
                    <dd class="col-sm-8 mb-0">
                        @if ($socialLinks === [])
                            <span>-</span>
                        @else
                            <ul class="list-unstyled mb-0 d-flex flex-column gap-1">
                                @foreach ($socialLinks as $label => $url)
                                    <li>
                                        <span class="panel-muted">{{ $label }}:</span>
                                        <a href="{{ $url }}" target="_blank" rel="noopener noreferrer" class="text-break">{{ $url }}</a>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </dd>
                </dl>
            </div>
        </div>
    </div>

    <div class="panel-card overflow-hidden" dusk="recent-contents-card">
        <div class="p-3 p-md-4 border-bottom">
            <h3 class="panel-section-title mb-1">5 Konten Terbaru</h3>
            <p class="panel-muted small mb-0">Ringkasan kursus, materi, kuis, dan kegiatan terbaru yang dibuat admin ini.</p>
        </div>

        @if ($recentContents->isEmpty())
            <div class="p-4 text-center panel-muted small" dusk="recent-contents-empty">
                Admin ini belum membuat konten apa pun.
            </div>
        @else
            <div class="table-responsive">
                <table class="table panel-table mb-0" dusk="recent-contents-table">
                    <thead>
                        <tr>
                            <th scope="col">Jenis</th>
                            <th scope="col">Judul Konten</th>
                            <th scope="col">Tanggal Dibuat</th>
                            <th scope="col" class="text-end">Tautan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($recentContents as $content)
                            <tr>
                                <td>
                                    <span class="badge {{ $content['badge'] }}">{{ $content['type'] }}</span>
                                </td>
                                <td class="fw-medium">{{ $content['title'] }}</td>
                                <td class="small panel-muted text-nowrap">
                                    {{ $content['created_at']?->format('d M Y') ?? '-' }}
                                </td>
                                <td class="text-end">
                                    <a href="{{ $content['url'] }}" class="btn btn-outline-secondary btn-sm btn-panel">
                                        Lihat
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    @include('super-admin.admins._delete-modal', ['admin' => $admin])
@endsection
