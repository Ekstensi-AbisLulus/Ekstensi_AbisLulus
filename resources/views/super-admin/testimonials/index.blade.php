@extends('layouts.panel')

@section('title', 'Testimoni')
@section('page-title', 'Testimoni')

@section('content')
    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
        <div>
            <h2 class="h5 fw-bold mb-1">Master Pertanyaan &amp; Kurasi Testimoni</h2>
            <p class="panel-muted small mb-0">
                Sesuaikan pertanyaan testimoni untuk pengguna dan pilih maksimal <strong>{{ $maxVisible }} testimoni</strong> yang ditampilkan di halaman Landing Page.
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <span class="badge {{ $visibleCount >= $maxVisible ? 'text-bg-warning' : 'text-bg-primary' }} px-3 py-2" dusk="visible-quota-badge">
                <i class="bi bi-display me-1" aria-hidden="true"></i>Tampil di Landing: {{ $visibleCount }} / {{ $maxVisible }}
            </span>
            <span class="badge text-bg-light border text-body px-3 py-2" dusk="total-testimonials-badge">
                <i class="bi bi-chat-quote me-1" aria-hidden="true"></i>Total Masuk: {{ $totalCount }}
            </span>
        </div>
    </div>

    {{-- Konfigurasi Master Pertanyaan Testimoni --}}
    <div class="panel-card p-3 p-md-4 mb-4">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3 pb-2 border-bottom">
            <h3 class="panel-section-title mb-0">Master Pertanyaan Testimoni</h3>
            @if ($testimonialQuestion->updatedBy)
                <span class="small panel-muted">
                    Terakhir diubah oleh {{ $testimonialQuestion->updatedBy->name }} · {{ $testimonialQuestion->updated_at?->format('d M Y, H:i') }}
                </span>
            @endif
        </div>

        <form method="POST" action="{{ route('super-admin.testimonials.question.update') }}" data-panel-form novalidate dusk="testimonial-question-form">
            @csrf
            @method('PUT')

            <div class="mb-3">
                <label for="question_text" class="panel-form-label">
                    Pertanyaan Testimoni <span class="text-danger" aria-hidden="true">*</span>
                </label>
                <textarea
                    id="question_text"
                    name="question_text"
                    rows="2"
                    maxlength="500"
                    required
                    placeholder="Contoh: Bagaimana kesan dan pengalamanmu mempersiapkan perjalanan karir dan pengembangan diri dengan AbisLulus?"
                    class="form-control panel-form-control @error('question_text') is-invalid @enderror"
                    dusk="testimonial-question-input"
                    @error('question_text') aria-invalid="true" aria-describedby="question_text-error" @else aria-describedby="question_text-hint" @enderror
                >{{ old('question_text', $testimonialQuestion->question_text) }}</textarea>
                @error('question_text')
                    <div class="invalid-feedback d-block" id="question_text-error">{{ $message }}</div>
                @else
                    <div class="form-text panel-muted" id="question_text-hint">
                        Format jawaban pengguna berupa isian esai singkat (20–500 karakter). Pop-up tampil otomatis bagi pengguna dengan minimal {{ \App\Models\User::TESTIMONIAL_MIN_ACTIVITIES }} riwayat aktivitas (E-Learning, kuis, kegiatan, atau gabungannya) dan muncul kembali setiap +{{ \App\Models\User::TESTIMONIAL_REPROMPT_STEP }} aktivitas bila ditunda.
                    </div>
                @enderror
            </div>

            <button type="submit" class="btn btn-primary btn-panel" data-submit-btn dusk="testimonial-question-submit">
                <span data-submit-default>
                    <i class="bi bi-check-lg me-1" aria-hidden="true"></i>Simpan Pertanyaan
                </span>
                <span class="d-none" data-submit-loading>
                    <span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>
                    Menyimpan...
                </span>
            </button>
        </form>
    </div>

    {{-- Filter Daftar Testimoni --}}
    <div class="panel-card p-3 p-md-4 mb-4">
        <form method="GET" action="{{ route('super-admin.testimonials.index') }}" class="row g-2 align-items-end">
            <div class="col-12 col-md-5 col-lg-6">
                <label for="search" class="panel-form-label mb-1">Cari Pengguna atau Isi Testimoni</label>
                <div class="input-group">
                    <span class="input-group-text bg-white"><i class="bi bi-search text-secondary" aria-hidden="true"></i></span>
                    <input
                        type="search"
                        id="search"
                        name="search"
                        value="{{ $search }}"
                        placeholder="Ketik nama pengguna atau kata kunci testimoni..."
                        class="form-control panel-form-control"
                        dusk="testimonial-search-input"
                    >
                </div>
            </div>
            <div class="col-12 col-md-4 col-lg-3">
                <label for="visibility" class="panel-form-label mb-1">Status Landing Page</label>
                <select id="visibility" name="visibility" class="form-select panel-form-control" dusk="testimonial-visibility-filter">
                    <option value="all" @selected($visibility === 'all')>Semua Status</option>
                    <option value="visible" @selected($visibility === 'visible')>Tampil di Landing ({{ $visibleCount }})</option>
                    <option value="hidden" @selected($visibility === 'hidden')>Belum / Disembunyikan</option>
                </select>
            </div>
            <div class="col-12 col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-panel flex-grow-1" dusk="testimonial-filter-submit">Filter</button>
                @if ($search !== '' || $visibility !== 'all')
                    <a href="{{ route('super-admin.testimonials.index') }}" class="btn btn-outline-secondary btn-panel">Reset</a>
                @endif
            </div>
        </form>
    </div>

    {{-- Daftar Keseluruhan Testimoni --}}
    <div class="panel-card overflow-hidden">
        @if ($testimonials->isEmpty())
            <div class="p-5 text-center panel-muted" dusk="testimonials-empty">
                <i class="bi bi-chat-quote fs-1 d-block mb-2" aria-hidden="true"></i>
                <h3 class="h6 fw-semibold text-body mb-1">Belum ada testimoni</h3>
                <p class="small mb-0">
                    @if ($search !== '' || $visibility !== 'all')
                        Tidak ada testimoni yang sesuai dengan filter pencarian saat ini.
                    @else
                        Testimoni yang dikirim oleh pengguna akan muncul di sini untuk dikurasi ke Landing Page.
                    @endif
                </p>
            </div>
        @else
            <div class="table-responsive">
                <table class="table panel-table align-middle mb-0" dusk="testimonials-table">
                    <thead>
                        <tr>
                            <th scope="col">Pengguna</th>
                            <th scope="col">Isi Testimoni</th>
                            <th scope="col">Tanggal</th>
                            <th scope="col">Status Landing</th>
                            <th scope="col" class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($testimonials as $testimonial)
                            @php
                                $quotaReached = ! $testimonial->is_visible && $visibleCount >= $maxVisible;
                            @endphp
                            <tr dusk="testimonial-row-{{ $testimonial->id }}">
                                <td style="min-width: 190px;">
                                    <div class="d-flex align-items-center gap-2">
                                        @include('partials.avatar', ['user' => $testimonial->user, 'class' => 'flex-shrink-0'])
                                        <div class="overflow-hidden">
                                            <div class="fw-semibold text-truncate">{{ $testimonial->user?->name ?? 'Pengguna' }}</div>
                                            <div class="small panel-muted text-truncate">
                                                {{ $testimonial->user?->profile?->education_level?->label() ?? $testimonial->user?->email ?? 'Pengguna AbisLulus' }}
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td style="min-width: 300px;">
                                    <p class="mb-1 small text-body text-break" style="white-space: pre-line;">{{ $testimonial->content }}</p>
                                    @if ($testimonial->question)
                                        <div class="text-secondary" style="font-size: 0.75rem;">
                                            <i class="bi bi-question-circle me-1" aria-hidden="true"></i>{{ \Illuminate\Support\Str::limit($testimonial->question->question_text, 90) }}
                                        </div>
                                    @endif
                                </td>
                                <td class="small panel-muted text-nowrap">
                                    {{ $testimonial->created_at?->format('d M Y, H:i') }}
                                </td>
                                <td>
                                    @if ($testimonial->is_visible)
                                        <span class="badge-status badge-status-active" dusk="testimonial-status-{{ $testimonial->id }}">
                                            <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                                            <span>Tampil di Landing</span>
                                        </span>
                                    @else
                                        <span class="badge-status badge-status-inactive" dusk="testimonial-status-{{ $testimonial->id }}">
                                            <i class="bi bi-eye-slash" aria-hidden="true"></i>
                                            <span>Disembunyikan</span>
                                        </span>
                                    @endif
                                </td>
                                <td class="text-end text-nowrap">
                                    <form method="POST" action="{{ route('super-admin.testimonials.toggle', $testimonial) }}" class="d-inline">
                                        @csrf
                                        @method('PATCH')
                                        <button
                                            type="submit"
                                            class="btn btn-sm {{ $testimonial->is_visible ? 'btn-outline-secondary' : 'btn-primary' }}"
                                            dusk="toggle-testimonial-{{ $testimonial->id }}"
                                            @disabled($quotaReached)
                                            @if ($quotaReached) title="Kuota maksimal {{ $maxVisible }} testimoni sudah penuh" @endif
                                        >
                                            @if ($testimonial->is_visible)
                                                <i class="bi bi-eye-slash me-1" aria-hidden="true"></i>Sembunyikan
                                            @else
                                                <i class="bi bi-check-circle me-1" aria-hidden="true"></i>Tampilkan
                                            @endif
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($testimonials->hasPages())
                <div class="p-3 border-top" dusk="pagination">
                    {{ $testimonials->links() }}
                </div>
            @endif
        @endif
    </div>
@endsection
