@extends('layouts.panel')

@section('title', 'Manajemen Akun Admin')
@section('page-title', 'Manajemen Akun Admin')

@section('content')
    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
        <div>
            <h2 class="h5 fw-bold mb-1">Daftar Akun Admin</h2>
            <p class="panel-muted small mb-0">
                Pantau seluruh pengelola konten platform beserta status akun dan jumlah konten yang telah dibuat.
            </p>
        </div>
        <a href="{{ route('super-admin.admins.create') }}" class="btn btn-primary btn-panel align-self-start align-self-md-center" dusk="create-button">
            <span>+ Tambah Akun Admin</span>
        </a>
    </div>

    <div class="panel-card p-3 p-md-4 mb-4">
        <form method="GET" action="{{ route('super-admin.admins.index') }}" class="row g-3 align-items-end">
            <div class="col-12 col-md-6">
                <label for="search" class="panel-form-label">Cari Nama atau Email</label>
                <input
                    type="search"
                    id="search"
                    name="search"
                    dusk="search-input"
                    value="{{ $search }}"
                    placeholder="Ketik nama atau alamat email admin..."
                    class="form-control panel-form-control"
                >
            </div>

            <div class="col-12 col-sm-6 col-md-3">
                <label for="status" class="panel-form-label">Filter Status</label>
                <select id="status" name="status" dusk="status-filter" class="form-select panel-form-select">
                    <option value="">Semua Status</option>
                    @foreach ($statuses as $value => $label)
                        <option value="{{ $value }}" @selected($selectedStatus === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <div class="col-12 col-sm-6 col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-panel flex-grow-1" dusk="search-submit">
                    <i class="bi bi-search" aria-hidden="true"></i>
                    <span>Cari</span>
                </button>
                @if ($search !== '' || $selectedStatus !== '')
                    <a href="{{ route('super-admin.admins.index') }}" class="btn btn-outline-secondary btn-panel" dusk="search-reset">
                        Reset
                    </a>
                @endif
            </div>
        </form>
    </div>

    <div class="panel-card overflow-hidden">
        @if ($admins->isEmpty())
            <div class="p-5 text-center" dusk="empty-state">
                <i class="bi bi-people fs-1 panel-muted d-block mb-2" aria-hidden="true"></i>
                @if ($search !== '' || $selectedStatus !== '')
                    <h3 class="h6 fw-semibold mb-1">Tidak ada akun admin yang cocok</h3>
                    <p class="panel-muted small mb-3">
                        Coba ubah kata kunci pencarian atau tampilkan semua status akun admin.
                    </p>
                    <a href="{{ route('super-admin.admins.index') }}" class="btn btn-outline-secondary btn-panel" dusk="empty-reset-button">
                        Reset Pencarian
                    </a>
                @else
                    <h3 class="h6 fw-semibold mb-1">Belum ada akun admin</h3>
                    <p class="panel-muted small mb-3">
                        Tambahkan akun admin pertama agar pengelola dapat mulai membuat materi, kuis, dan kegiatan.
                    </p>
                    <a href="{{ route('super-admin.admins.create') }}" class="btn btn-primary btn-panel" dusk="empty-create-button">
                        <span>+ Tambah Akun Admin</span>
                    </a>
                @endif
            </div>
        @else
            <div class="table-responsive">
                <table class="table panel-table mb-0" dusk="admin-table">
                    <thead>
                        <tr>
                            <th scope="col">Foto</th>
                            <th scope="col">Nama</th>
                            <th scope="col">Email</th>
                            <th scope="col">Organisasi / Komunitas</th>
                            <th scope="col">Status</th>
                            <th scope="col">Jumlah Konten</th>
                            <th scope="col">Tanggal Dibuat</th>
                            <th scope="col" class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($admins as $admin)
                            @php
                                $organizationName = trim((string) ($admin->profile?->organization_name ?: $admin->profile?->institution));
                                $organizationTypeLabel = $admin->profile?->organization_type?->label();
                                $totalContents = $admin->courses_count + $admin->materials_count + $admin->quizzes_count + $admin->events_count;
                            @endphp
                            <tr dusk="admin-row-{{ $admin->id }}">
                                <td>
                                    @include('partials.avatar', ['user' => $admin])
                                </td>
                                <td>
                                    <div class="fw-semibold">{{ $admin->name }}</div>
                                </td>
                                <td class="small panel-muted">
                                    {{ $admin->email }}
                                </td>
                                <td>
                                    @if ($organizationName !== '')
                                        <div class="fw-medium">{{ $organizationName }}</div>
                                        @if ($organizationTypeLabel)
                                            <div class="small panel-muted">{{ $organizationTypeLabel }}</div>
                                        @endif
                                    @else
                                        <span class="panel-muted">&mdash;</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($admin->status === \App\Enums\UserStatus::Active)
                                        <span class="badge-status badge-status-active">{{ $admin->status->label() }}</span>
                                    @else
                                        <span class="badge-status badge-status-inactive">{{ $admin->status->label() }}</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="fw-semibold" title="{{ $admin->courses_count }} kursus, {{ $admin->materials_count }} materi, {{ $admin->quizzes_count }} kuis, {{ $admin->events_count }} kegiatan">
                                        {{ $totalContents }}
                                    </div>
                                    <div class="small panel-muted">konten</div>
                                </td>
                                <td class="small panel-muted text-nowrap">
                                    {{ $admin->created_at?->format('d M Y') ?? '-' }}
                                </td>
                                <td class="text-end">
                                    <div class="d-inline-flex align-items-center gap-2">
                                        <a
                                            href="{{ route('super-admin.admins.show', $admin) }}"
                                            class="btn-icon btn-icon-view"
                                            dusk="view-{{ $admin->id }}"
                                            aria-label="Lihat detail {{ $admin->name }}"
                                            title="Lihat detail"
                                        >
                                            <i class="bi bi-eye" aria-hidden="true"></i>
                                        </a>
                                        <a
                                            href="{{ route('super-admin.admins.edit', $admin) }}"
                                            class="btn-icon btn-icon-edit"
                                            dusk="edit-{{ $admin->id }}"
                                            aria-label="Ubah {{ $admin->name }}"
                                            title="Ubah"
                                        >
                                            <i class="bi bi-pencil" aria-hidden="true"></i>
                                        </a>
                                        <button
                                            type="button"
                                            class="btn-icon btn-icon-delete"
                                            dusk="delete-{{ $admin->id }}"
                                            data-bs-toggle="modal"
                                            data-bs-target="#deleteAdminModal-{{ $admin->id }}"
                                            aria-label="Hapus {{ $admin->name }}"
                                            title="Hapus"
                                        >
                                            <i class="bi bi-trash" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($admins->hasPages())
                <div class="p-3 border-top d-flex justify-content-end" dusk="pagination">
                    {{ $admins->links('partials.pagination') }}
                </div>
            @endif
        @endif
    </div>

    @foreach ($admins as $admin)
        @include('super-admin.admins._delete-modal', ['admin' => $admin])
    @endforeach
@endsection
