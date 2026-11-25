@extends('layouts.app')

@section('title', 'Aktivitas E-Learning')

@section('content')
    <div class="container py-4 py-lg-5">
        <div class="row g-4">
            @include('profile.partials.history-sidebar')

            <section class="col-lg-8 col-xl-9">
                <div class="card profile-card border-0 shadow-sm rounded-4">
                    <div class="card-body p-4">
                        <h1 class="h5 fw-semibold mb-1">Aktivitas E-Learning</h1>
                        <p class="text-secondary small mb-4">Semua percobaan kuis yang pernah kamu kerjakan.</p>

                        {{-- Pencarian berdasarkan judul kuis atau materi --}}
                        <form method="GET" action="{{ route('profile.history.elearning') }}" class="d-flex flex-wrap gap-2 mb-3" role="search">
                            <div class="input-group history-search">
                                <span class="input-group-text bg-white"><i class="bi bi-search" aria-hidden="true"></i></span>
                                <input type="search" name="q" dusk="history-search-input" value="{{ $search }}" class="form-control border-start-0"
                                    placeholder="Cari judul kuis atau materi…" aria-label="Cari judul kuis atau materi" maxlength="100">
                            </div>
                            <button type="submit" class="btn btn-primary" dusk="history-search-submit">Cari</button>
                            @if ($search !== '')
                                <a href="{{ route('profile.history.elearning') }}" class="btn btn-light" dusk="history-search-reset">Reset</a>
                            @endif
                        </form>

                        @if ($attempts->isEmpty())
                            <div class="text-center text-secondary py-5 history-empty" dusk="history-empty">
                                @if ($search !== '')
                                    <i class="bi bi-inbox d-block mb-2" aria-hidden="true"></i>
                                    <p class="fw-semibold text-body mb-1">Belum ada riwayat aktivitas</p>
                                    <p class="small mb-0">Tidak ada kuis atau materi dengan judul “{{ $search }}”.</p>
                                @else
                                    <i class="bi bi-journal-x d-block mb-2" aria-hidden="true"></i>
                                    <p class="fw-semibold text-body mb-1">Belum ada riwayat aktivitas</p>
                                    <p class="small mb-3">Kuis yang kamu kerjakan akan muncul di sini.</p>
                                    @if (Route::has('materials.index'))
                                        <a href="{{ route('materials.index') }}" class="btn btn-primary" dusk="explore-button">Jelajahi E-Learning</a>
                                    @endif
                                @endif
                            </div>
                        @else
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0 history-table" dusk="history-table">
                                    <thead>
                                        <tr>
                                            <th scope="col">Materi</th>
                                            <th scope="col">Kuis</th>
                                            <th scope="col" class="text-center">Nilai</th>
                                            <th scope="col" class="text-center">Benar/Salah</th>
                                            <th scope="col">Tanggal selesai</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($attempts as $attempt)
                                            @php
                                                $material = $attempt->quiz?->material;
                                                $score = (float) $attempt->score;
                                                $scoreClass = $score >= 70 ? 'text-bg-success' : ($score >= 50 ? 'text-bg-warning' : 'text-bg-danger');
                                            @endphp
                                            <tr dusk="attempt-row-{{ $attempt->id }}">
                                                <td>
                                                    <div class="d-flex align-items-center gap-2" style="min-width: 220px">
                                                        @include('admin.history.partials.thumb', ['url' => $material?->thumbnail_url, 'alt' => $material ? 'Thumbnail '.$material->title : ''])
                                                        <span class="fw-medium">
                                                            @if ($material && Route::has('materials.show'))
                                                                <a href="{{ route('materials.show', $material) }}" class="link-body-emphasis text-decoration-none" dusk="material-link">{{ $material->title }}</a>
                                                            @else
                                                                <span class="text-secondary">{{ $material?->title ?? 'Materi tidak tersedia' }}</span>
                                                            @endif
                                                        </span>
                                                    </div>
                                                </td>
                                                <td class="text-secondary">
                                                    @if ($attempt->quiz && Route::has('quizzes.show'))
                                                        <a href="{{ route('quizzes.show', $attempt->quiz) }}" class="link-secondary text-decoration-none">{{ $attempt->quiz->title }}</a>
                                                    @else
                                                        {{ $attempt->quiz?->title ?? 'Kuis tidak tersedia' }}
                                                    @endif
                                                </td>
                                                <td class="text-center"><span dusk="score-badge" class="badge {{ $scoreClass }}">{{ rtrim(rtrim(number_format($score, 2, '.', ''), '0'), '.') }}</span></td>
                                                <td class="text-center text-nowrap">{{ $attempt->correct_count }}/{{ $attempt->incorrect_count }}</td>
                                                <td class="text-nowrap">{{ $attempt->completed_at?->locale('id')->translatedFormat('d F Y, H:i') ?? '—' }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>

                            @if ($attempts->hasPages())
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-4" dusk="history-pagination">
                                    <p class="small text-secondary mb-0">
                                        Menampilkan {{ $attempts->firstItem() }}–{{ $attempts->lastItem() }} dari {{ $attempts->total() }}
                                    </p>
                                    {{ $attempts->onEachSide(1)->links('partials.pagination') }}
                                </div>
                            @endif
                        @endif
                    </div>
                </div>
            </section>
        </div>
    </div>
@endsection
