@extends('layouts.app')

@section('title', 'Aktivitas E-Learning')

@section('content')
    <div class="container py-4 py-lg-5">
        <div class="row g-4">
            @include('profile.partials.history-sidebar')

            <section class="col-lg-8 col-xl-9">
                <div class="card profile-card user-history border-0 shadow-sm rounded-4">
                    <div class="card-body p-4">
                        <div class="d-flex align-items-center gap-3 mb-4">
                            <span class="history-stat-icon bg-primary-subtle text-primary-emphasis" aria-hidden="true"><i class="bi bi-play-circle"></i></span>
                            <div>
                                <h1 class="h5 fw-semibold mb-1">Aktivitas E-Learning</h1>
                                <p class="text-secondary small mb-0">Materi yang pernah kamu tonton beserta progres dan hasil kuisnya.</p>
                            </div>
                        </div>

                        @include('profile.history._summary')

                        {{-- Pencarian berdasarkan judul materi, kursus, atau kuis --}}
                        <form method="GET" action="{{ route('profile.history.elearning') }}" class="d-flex flex-wrap gap-2 mb-3" role="search">
                            <div class="input-group history-search">
                                <span class="input-group-text bg-white"><i class="bi bi-search" aria-hidden="true"></i></span>
                                <input type="search" name="q" dusk="history-search-input" value="{{ $search }}" class="form-control border-start-0"
                                    placeholder="Cari judul materi, kursus, atau kuis…" aria-label="Cari judul materi, kursus, atau kuis" maxlength="100">
                            </div>
                            <button type="submit" class="btn btn-primary" dusk="history-search-submit">Cari</button>
                            @if ($search !== '')
                                <a href="{{ route('profile.history.elearning') }}" class="btn btn-light" dusk="history-search-reset">Reset</a>
                            @endif
                        </form>

                        @if ($progress->isEmpty())
                            <div class="text-center text-secondary py-5 history-empty" dusk="history-empty">
                                @if ($search !== '')
                                    <i class="bi bi-inbox d-block mb-2" aria-hidden="true"></i>
                                    <p class="fw-semibold text-body mb-1">Belum ada riwayat aktivitas</p>
                                    <p class="small mb-0">Tidak ada materi, kursus, atau kuis dengan judul “{{ $search }}”.</p>
                                @else
                                    <i class="bi bi-journal-x d-block mb-2" aria-hidden="true"></i>
                                    <p class="fw-semibold text-body mb-1">Belum ada riwayat aktivitas</p>
                                    <p class="small mb-3">Materi yang kamu tonton akan muncul di sini.</p>
                                    @if (Route::has('materials.index'))
                                        <a href="{{ route('materials.index') }}" class="btn btn-primary" dusk="explore-button">Jelajahi E-Learning</a>
                                    @endif
                                @endif
                            </div>
                        @else
                            @foreach ($groups as $groupKey => $items)
                                @php
                                    $course = $items->first()->material?->courseWithTrashed;
                                @endphp
                                <div class="mb-4" dusk="course-group-{{ $groupKey }}">
                                    <h2 class="h6 fw-semibold history-group-title">
                                        <i class="bi bi-collection-play text-primary" aria-hidden="true"></i>
                                        @if ($course)
                                            <span>{{ $course->title }}</span>
                                            @if ($course->trashed())
                                                @include('profile.history._deleted-badge')
                                            @endif
                                        @else
                                            <span class="text-secondary">Materi tanpa kursus</span>
                                        @endif
                                        <span class="badge rounded-pill bg-light text-secondary border fw-normal">{{ $items->count() }} materi</span>
                                    </h2>

                                    <div class="history-table-wrap">
                                    <div class="table-responsive">
                                        <table class="table table-hover align-middle mb-0 history-table" dusk="history-table">
                                            <thead>
                                                <tr>
                                                    <th scope="col">Materi</th>
                                                    <th scope="col" style="min-width: 160px">Progres</th>
                                                    <th scope="col">Terakhir dibuka</th>
                                                    <th scope="col">Kuis</th>
                                                    <th scope="col" class="text-end">Aksi</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach ($items as $item)
                                                    @php
                                                        $material = $item->material;
                                                        $percent = $item->percent();
                                                        $attempt = $material ? ($latestAttempts[$material->id] ?? null) : null;
                                                        $quiz = $attempt ? $material->quizzesWithTrashed->firstWhere('id', $attempt->quiz_id) : null;
                                                        $score = $attempt ? (float) $attempt->score : null;
                                                        $scoreClass = $score === null ? '' : ($score >= 70 ? 'text-bg-success' : ($score >= 50 ? 'text-bg-warning' : 'text-bg-danger'));
                                                    @endphp
                                                    <tr dusk="progress-row-{{ $item->id }}">
                                                        <td>
                                                            <div class="d-flex align-items-center gap-2" style="min-width: 220px">
                                                                @include('admin.history.partials.thumb', ['url' => $material?->thumbnail_url, 'alt' => $material ? 'Thumbnail '.$material->title : ''])
                                                                <span class="fw-medium">
                                                                    {{ $material?->title ?? 'Materi tidak tersedia' }}
                                                                    @if ($material?->trashed())
                                                                        @include('profile.history._deleted-badge')
                                                                    @endif
                                                                </span>
                                                            </div>
                                                        </td>
                                                        <td>
                                                            <div class="d-flex align-items-center gap-2">
                                                                <div class="progress flex-grow-1" role="progressbar" aria-label="Progres menonton" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100" style="height: 6px">
                                                                    <div class="progress-bar {{ $item->isCompleted() ? 'bg-success' : '' }}" style="width: {{ $percent }}%"></div>
                                                                </div>
                                                                <span class="small fw-semibold text-nowrap" dusk="progress-percent">{{ $percent }}%</span>
                                                            </div>
                                                            <span class="badge {{ $item->isCompleted() ? 'text-bg-success' : 'text-bg-primary' }} mt-1" dusk="progress-badge"><i class="bi {{ $item->isCompleted() ? 'bi-check-circle-fill' : 'bi-play-fill' }} me-1" aria-hidden="true"></i>{{ $item->statusLabel() }}</span>
                                                        </td>
                                                        <td class="text-nowrap small">
                                                            @if ($item->last_seen_at)
                                                                <div>{{ $item->last_seen_at->locale('id')->translatedFormat('d F Y') }}</div>
                                                                <div class="text-secondary">{{ $item->last_seen_at->format('H:i') }}</div>
                                                            @else
                                                                <span class="text-secondary">—</span>
                                                            @endif
                                                        </td>
                                                        <td>
                                                            @if ($attempt)
                                                                <span dusk="score-badge" class="badge {{ $scoreClass }}">{{ rtrim(rtrim(number_format($score, 2, '.', ''), '0'), '.') }}</span>
                                                                <div class="small text-secondary mt-1">
                                                                    {{ $quiz?->title }}
                                                                    @if ($quiz?->trashed())
                                                                        @include('profile.history._deleted-badge')
                                                                    @endif
                                                                </div>
                                                            @else
                                                                <span class="small text-secondary fst-italic" dusk="quiz-not-done">Belum dikerjakan</span>
                                                            @endif
                                                        </td>
                                                        <td class="text-end">
                                                            @if ($material && $material->isVisible() && Route::has('materials.show'))
                                                                <a href="{{ route('materials.show', $material) }}" class="btn btn-sm btn-outline-primary text-nowrap" dusk="continue-button"><i class="bi bi-play-fill me-1" aria-hidden="true"></i>Lanjutkan</a>
                                                            @else
                                                                <span class="text-secondary" dusk="no-continue">—</span>
                                                            @endif
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                    </div>
                                </div>
                            @endforeach

                            @if ($progress->hasPages())
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-4" dusk="history-pagination">
                                    <p class="small text-secondary mb-0">
                                        Menampilkan {{ $progress->firstItem() }}–{{ $progress->lastItem() }} dari {{ $progress->total() }}
                                    </p>
                                    {{ $progress->onEachSide(1)->links('partials.pagination') }}
                                </div>
                            @endif
                        @endif
                    </div>
                </div>
            </section>
        </div>
    </div>
@endsection
