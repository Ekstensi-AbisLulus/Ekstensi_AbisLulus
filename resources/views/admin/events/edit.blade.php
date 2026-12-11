@extends('layouts.panel')

@section('title', 'Ubah Kegiatan')
@section('page-title', 'Manajemen Kegiatan · Ubah Kegiatan')

@php
    // Nilai awal untuk mendeteksi perubahan jadwal/status (dipakai server & JS).
    $initial = [
        'start_at' => $event->start_at?->format('Y-m-d\TH:i'),
        'end_at' => $event->end_at?->format('Y-m-d\TH:i'),
        'registration_closes_at' => $event->registration_closes_at?->format('Y-m-d\TH:i'),
        'status' => $event->status->value,
    ];
    $scheduleChanged = collect(['start_at', 'end_at', 'registration_closes_at'])
        ->contains(fn (string $field) => (old($field, $initial[$field]) ?: null) !== $initial[$field]);
    $cancelling = old('status') === \App\Enums\EventStatus::Cancelled->value
        && $initial['status'] !== \App\Enums\EventStatus::Cancelled->value;
    $showWarning = $activeCount > 0 && ($scheduleChanged || $cancelling);
@endphp

@section('content')
    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
        <div>
            <h2 class="h5 fw-bold mb-1">Ubah Kegiatan</h2>
            <p class="text-secondary small mb-0">
                Perbarui informasi kegiatan <strong>{{ $event->title }}</strong>.
            </p>
        </div>
        <a href="{{ route('admin.events.show', $event) }}" class="btn btn-outline-secondary align-self-start align-self-md-center">
            <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Kembali ke Detail
        </a>
    </div>

    <div class="card p-3 p-md-4">
        <form method="POST" action="{{ route('admin.events.update', $event) }}" enctype="multipart/form-data" dusk="event-form" novalidate>
            @csrf
            @method('PUT')

            @if ($activeCount > 0)
                <div
                    id="registrantWarning"
                    class="alert alert-warning d-flex align-items-center gap-2 {{ $showWarning ? '' : 'd-none' }}"
                    role="alert"
                    dusk="event-registrant-warning"
                    data-initial='@json($initial)'
                >
                    <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                    <div>Ada {{ $activeCount }} pendaftar. Pastikan mereka mengetahui perubahan ini.</div>
                </div>
            @endif

            @include('admin.events._form', ['event' => $event])

            <div class="d-flex flex-wrap gap-2 pt-3 border-top">
                <button type="submit" class="btn btn-primary" dusk="event-submit">
                    <i class="bi bi-check-lg me-1" aria-hidden="true"></i>Simpan Perubahan
                </button>
                <a href="{{ route('admin.events.show', $event) }}" class="btn btn-outline-secondary" dusk="event-cancel">Batal</a>
            </div>
        </form>
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const warning = document.getElementById('registrantWarning');
            if (!warning) {
                return;
            }

            const initial = JSON.parse(warning.dataset.initial);
            const scheduleFields = ['start_at', 'end_at', 'registration_closes_at'];
            const statusInput = document.getElementById('status');

            const update = function () {
                const scheduleChanged = scheduleFields.some(function (field) {
                    const input = document.getElementById(field);
                    return input && (input.value || null) !== initial[field];
                });
                const cancelling = statusInput.value === 'cancelled' && initial.status !== 'cancelled';

                warning.classList.toggle('d-none', !(scheduleChanged || cancelling));
            };

            scheduleFields.concat(['status']).forEach(function (field) {
                const input = document.getElementById(field);
                if (input) {
                    input.addEventListener('input', update);
                    input.addEventListener('change', update);
                }
            });
        });
    </script>
@endpush
