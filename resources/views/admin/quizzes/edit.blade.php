@extends('layouts.panel')

@section('title', 'Ubah Kuis')
@section('page-title', 'Manajemen Kuis · Ubah Kuis')

@section('content')
    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
        <div>
            <h2 class="h5 fw-bold mb-1">Ubah Kuis</h2>
            <p class="text-secondary small mb-0">
                Perbaiki soal, opsi, atau kunci jawaban agar kuis tetap akurat dan relevan.
            </p>
        </div>
        <a href="{{ route('admin.quizzes.show', $quiz) }}" class="btn btn-outline-secondary align-self-start align-self-md-center">
            <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Kembali ke Detail
        </a>
    </div>

    @if ($attemptsCount > 0)
        <div class="alert alert-info d-flex align-items-start gap-2" role="status" dusk="quiz-attempts-info">
            <i class="bi bi-info-circle-fill mt-1" aria-hidden="true"></i>
            <div>
                Kuis ini sudah dikerjakan {{ $attemptsCount }} kali. Perubahan hanya berlaku untuk percobaan berikutnya.
                <div class="small">Nilai dan jawaban percobaan sebelumnya tetap tersimpan seperti semula.</div>
            </div>
        </div>
    @endif

    <div class="card p-3 p-md-4">
        <form method="POST" action="{{ route('admin.quizzes.update', $quiz) }}" dusk="quiz-form" novalidate>
            @csrf
            @method('PUT')
            @include('admin.quizzes._form', ['quiz' => $quiz])

            <div class="d-flex flex-wrap gap-2 pt-3 border-top">
                <button type="submit" class="btn btn-primary" dusk="quiz-submit">
                    <i class="bi bi-check-lg me-1" aria-hidden="true"></i>Simpan Perubahan
                </button>
                <a href="{{ route('admin.quizzes.show', $quiz) }}" class="btn btn-outline-secondary" dusk="quiz-cancel">Batal</a>
            </div>
        </form>
    </div>
@endsection
