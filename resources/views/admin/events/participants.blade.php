@extends('layouts.panel')

@section('title', 'Peserta · '.$event->title)
@section('page-title', 'Manajemen Kegiatan · Peserta Kegiatan')

@section('content')
    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
        <div>
            <h2 class="h5 fw-bold mb-1">Peserta: {{ $event->title }}</h2>
            <p class="text-secondary small mb-0" dusk="participants-summary">
                @include('partials.event-schedule', ['event' => $event])
                · {{ $activeCount }} pendaftar aktif
                · Sisa kursi: {{ $remainingSeats === null ? 'tanpa batas' : $remainingSeats }}
            </p>
        </div>
        <a href="{{ route('admin.events.show', $event) }}" class="btn btn-outline-secondary align-self-start align-self-md-center">
            <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Kembali ke Detail
        </a>
    </div>

    <div class="card p-3 p-md-4 mb-4">
        <form method="GET" action="{{ route('admin.events.participants', $event) }}" class="row g-2 align-items-end" dusk="participants-filter-form">
            <div class="col-12 col-md-6">
                <label for="search" class="form-label fw-medium mb-1">Cari Nama Peserta</label>
                <div class="input-group">
                    <span class="input-group-text bg-white"><i class="bi bi-search text-secondary" aria-hidden="true"></i></span>
                    <input type="search" id="search" name="search" value="{{ $search }}" placeholder="Ketik nama peserta..." class="form-control" dusk="participants-search-input">
                </div>
            </div>
            <div class="col-12 col-md-3">
                <label for="status" class="form-label fw-medium mb-1">Status Pendaftaran</label>
                <select id="status" name="status" class="form-select" dusk="participants-status-filter">
                    <option value="">Semua</option>
                    @foreach (App\Enums\RegistrationStatus::cases() as $option)
                        <option value="{{ $option->value }}" @selected($status === $option)>{{ $option->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary flex-grow-1" dusk="participants-filter-submit">Cari</button>
                @if ($isFiltered)
                    <a href="{{ route('admin.events.participants', $event) }}" class="btn btn-outline-secondary">Reset</a>
                @endif
            </div>
        </form>
    </div>

    <div class="card overflow-hidden">
        @if ($registrations->isEmpty())
            <div class="p-5 text-center text-secondary" dusk="participants-empty-state">
                <i class="bi bi-people fs-1 d-block mb-2" aria-hidden="true"></i>
                @if ($isFiltered)
                    <h3 class="h6 fw-semibold text-body mb-1">Peserta tidak ditemukan</h3>
                    <p class="small mb-0">Tidak ada peserta yang cocok dengan pencarian atau filter yang dipilih.</p>
                @else
                    <h3 class="h6 fw-semibold text-body mb-1">Belum ada peserta</h3>
                    <p class="small mb-0">Peserta yang mendaftar ke kegiatan ini akan tampil di sini.</p>
                @endif
            </div>
        @else
            <div class="table-responsive">
                <table class="table align-middle mb-0" dusk="participants-table">
                    <thead class="table-light">
                        <tr>
                            <th scope="col" class="ps-4">Nama</th>
                            <th scope="col">Email</th>
                            <th scope="col">Tanggal Daftar</th>
                            <th scope="col">Status Pendaftaran</th>
                            <th scope="col" class="pe-4">Status Kehadiran</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($registrations as $registration)
                            @php($attendance = $registration->attendanceStatus())
                            <tr dusk="participant-row-{{ $registration->id }}">
                                <td class="ps-4 fw-semibold">{{ $registration->user?->name ?? 'Pengguna' }}</td>
                                <td>{{ $registration->user?->email ?? '-' }}</td>
                                <td class="small text-nowrap">{{ $registration->registered_at?->locale('id')->translatedFormat('d M Y, H:i') }}</td>
                                <td>
                                    <span class="badge {{ $registration->status === App\Enums\RegistrationStatus::Cancelled ? 'text-bg-secondary' : 'text-bg-primary' }}">{{ $registration->status->label() }}</span>
                                </td>
                                <td class="pe-4">
                                    <span class="badge {{ $attendance->badgeClass() }}">{{ $attendance->label() }}</span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($registrations->hasPages())
                <div class="p-3 border-top">
                    {{ $registrations->links() }}
                </div>
            @endif
        @endif
    </div>
@endsection
