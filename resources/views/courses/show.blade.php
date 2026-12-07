@extends('layouts.app')

@section('title', $course->title)

@section('content')
    @php
        $materials = $course->visibleMaterials;
        $courseDone = $tracksProgress && $materials->isNotEmpty() && $completedCount === $materials->count();
        $hasStarted = $tracksProgress && $progress->isNotEmpty();
        $quizCount = $materials->where('quizzes_count', '>', 0)->count();
    @endphp

    <section class="course-hero py-4 py-lg-5">
        <div class="container">
            <nav class="mb-4" aria-label="breadcrumb">
                <ol class="breadcrumb small mb-0">
                    <li class="breadcrumb-item">
                        <a href="{{ route('materials.index') }}" class="text-decoration-none">
                            <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Kembali ke Daftar Kursus
                        </a>
                    </li>
                    <li class="breadcrumb-item active text-truncate" aria-current="page">{{ $course->title }}</li>
                </ol>
            </nav>

            <div class="row g-4 align-items-stretch">
                {{-- Info kursus --}}
                <div class="col-12 col-lg-8">
                    <div class="card course-info-card h-100 overflow-hidden">
                        <div class="row g-0 h-100">
                            <div class="col-12 col-md-5">
                                <div class="course-cover h-100">
                                    @if ($course->thumbnailSrc())
                                        <img src="{{ $course->thumbnailSrc() }}" alt="Thumbnail {{ $course->title }}">
                                    @else
                                        <span class="course-cover-icon"><i class="bi bi-collection-play-fill" aria-hidden="true"></i></span>
                                    @endif
                                    <span class="learn-thumb-tag"><i class="bi bi-collection-play me-1" aria-hidden="true"></i>Kursus</span>
                                </div>
                            </div>
                            <div class="col-12 col-md-7">
                                <div class="p-4 d-flex flex-column h-100">
                                    <div class="small text-primary fw-medium mb-1" dusk="course-uploader">
                                        <i class="bi bi-person-circle me-1" aria-hidden="true"></i>{{ $course->admin?->displayUploaderName() ?? 'Tim AbisLulus' }}
                                    </div>
                                    <h1 class="h3 fw-bold mb-3" dusk="course-title">{{ $course->title }}</h1>
                                    <p class="text-secondary mb-4" style="white-space: pre-line;">{{ $course->description }}</p>

                                    <div class="d-flex flex-wrap gap-2 mt-auto">
                                        <span class="course-stat">
                                            <i class="bi bi-play-btn-fill text-primary" aria-hidden="true"></i>{{ $materials->count() }} video
                                        </span>
                                        @if ($totalSeconds > 0)
                                            <span class="course-stat">
                                                <i class="bi bi-clock-fill text-info" aria-hidden="true"></i>Total {{ \App\Models\LearningMaterial::formatDuration($totalSeconds) }}
                                            </span>
                                        @endif
                                        @if ($quizCount > 0)
                                            <span class="course-stat">
                                                <i class="bi bi-patch-question-fill text-warning" aria-hidden="true"></i>{{ $quizCount }} kuis
                                            </span>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Panel progres --}}
                <div class="col-12 col-lg-4">
                    <div class="card course-progress-card h-100 p-4" dusk="course-progress">
                        @if ($tracksProgress)
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <h2 class="h6 fw-bold mb-0">Progres Kursus</h2>
                                @if ($courseDone)
                                    <span class="badge text-bg-success rounded-pill" dusk="course-done-badge"><i class="bi bi-trophy-fill me-1" aria-hidden="true"></i>Selesai</span>
                                @endif
                            </div>

                            <div class="d-flex align-items-baseline gap-2 mb-2">
                                <span class="display-6 fw-bold {{ $courseDone ? 'text-success' : 'text-primary' }}" dusk="course-percent">{{ $coursePercent }}%</span>
                                <span class="small text-secondary">selesai</span>
                            </div>
                            <div class="progress course-progress mb-2" role="progressbar" aria-label="Progres kursus" aria-valuenow="{{ $coursePercent }}" aria-valuemin="0" aria-valuemax="100">
                                <div class="progress-bar {{ $courseDone ? 'bg-success' : '' }}" style="width: {{ $coursePercent }}%"></div>
                            </div>
                            <p class="small text-secondary mb-4" dusk="course-completed-count">
                                {{ $completedCount }} dari {{ $materials->count() }} video selesai ditonton
                            </p>

                            @if ($nextMaterial)
                                <div class="mt-auto">
                                    @unless ($courseDone)
                                        <div class="small text-secondary mb-1">{{ $hasStarted ? 'Selanjutnya' : 'Mulai dari' }}</div>
                                        <div class="fw-semibold text-truncate mb-3" title="{{ $nextMaterial->title }}">{{ $nextMaterial->title }}</div>
                                    @endunless
                                    <a href="{{ route('materials.show', $nextMaterial) }}" class="btn {{ $courseDone ? 'btn-outline-success' : 'btn-primary' }} w-100" dusk="course-continue-button">
                                        @if ($courseDone)
                                            <i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>Tonton Ulang
                                        @elseif ($hasStarted)
                                            <i class="bi bi-play-fill me-1" aria-hidden="true"></i>Lanjutkan Belajar
                                        @else
                                            <i class="bi bi-play-fill me-1" aria-hidden="true"></i>Mulai Belajar
                                        @endif
                                    </a>
                                </div>
                            @endif
                        @else
                            <span class="icon-box bg-primary-subtle text-primary rounded-circle mb-3" aria-hidden="true"><i class="bi bi-graph-up-arrow"></i></span>
                            <h2 class="h6 fw-bold mb-2">Pantau progres belajarmu</h2>
                            <p class="small text-secondary mb-4">
                                @guest
                                    Masuk sebagai peserta agar video yang sudah kamu tonton tercatat dan kamu bisa melanjutkan kapan saja.
                                @else
                                    Progres belajar dicatat untuk akun peserta.
                                @endguest
                            </p>
                            <div class="d-grid gap-2 mt-auto">
                                @if ($nextMaterial)
                                    <a href="{{ route('materials.show', $nextMaterial) }}" class="btn btn-primary" dusk="course-continue-button">
                                        <i class="bi bi-play-fill me-1" aria-hidden="true"></i>Mulai Belajar
                                    </a>
                                @endif
                                @guest
                                    <a href="{{ route('login') }}" class="btn btn-outline-primary" dusk="course-login-button">Masuk</a>
                                @endguest
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="pb-5">
        <div class="container">
            <div class="card course-video-card overflow-hidden">
                <div class="d-flex align-items-center justify-content-between gap-2 p-3 p-md-4 border-bottom">
                    <h2 class="h5 fw-bold mb-0">Daftar Video</h2>
                    <span class="badge rounded-pill bg-light text-secondary border fw-normal px-3 py-2">{{ $materials->count() }} video</span>
                </div>
                @if ($materials->isEmpty())
                    <div class="p-5 text-center text-secondary">
                        <span class="icon-box bg-light text-secondary rounded-circle mx-auto mb-3" aria-hidden="true"><i class="bi bi-camera-video-off"></i></span>
                        <p class="small mb-0">Belum ada video di kursus ini.</p>
                    </div>
                @else
                    <ol class="list-group list-group-flush" dusk="course-video-list">
                        @foreach ($materials as $index => $material)
                            @php
                                $row = $progress->get($material->id);
                                $done = $row?->isCompleted() ?? false;
                                $percent = $row?->percent() ?? 0;
                                $isNext = $tracksProgress && ! $courseDone && $nextMaterial?->is($material);
                                $state = $done ? 'done' : ($row ? 'progress' : 'todo');
                            @endphp
                            <li class="list-group-item course-video-item p-0 {{ $isNext ? 'is-next' : '' }}">
                                <a href="{{ route('materials.show', $material) }}" class="d-flex align-items-center gap-3 p-3 px-md-4 text-decoration-none text-body" dusk="course-video-{{ $material->id }}">
                                    <span class="course-video-step step-{{ $state }}" dusk="video-state-{{ $state }}">
                                        @if ($done)
                                            <i class="bi bi-check-lg" aria-hidden="true"></i><span class="visually-hidden">Selesai</span>
                                        @else
                                            {{ $index + 1 }}
                                        @endif
                                    </span>

                                    <span class="flex-grow-1" style="min-width: 0">
                                        <span class="d-flex flex-wrap align-items-center gap-2">
                                            <span class="fw-semibold">{{ $material->title }}</span>
                                            @if ($isNext)
                                                <span class="badge bg-primary-subtle text-primary-emphasis border border-primary-subtle rounded-pill" dusk="video-next-badge">
                                                    {{ $row ? 'Lanjutkan' : 'Berikutnya' }}
                                                </span>
                                            @endif
                                            @if ($material->quizzes_count > 0)
                                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-pill fw-medium">
                                                    <i class="bi bi-patch-question me-1" aria-hidden="true"></i>Kuis
                                                </span>
                                            @endif
                                        </span>
                                        @if ($state === 'progress')
                                            <span class="d-flex align-items-center gap-2 mt-2">
                                                <span class="progress flex-grow-1 course-video-progress" role="progressbar" aria-label="Progres video" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100">
                                                    <span class="progress-bar" style="width: {{ $percent }}%"></span>
                                                </span>
                                                <span class="small text-secondary text-nowrap">{{ $percent }}%</span>
                                            </span>
                                        @elseif ($done)
                                            <span class="d-block small text-success mt-1">Selesai ditonton</span>
                                        @endif
                                    </span>

                                    @if ($material->durationLabel())
                                        <span class="small text-secondary flex-shrink-0 d-none d-sm-inline">
                                            <i class="bi bi-clock me-1" aria-hidden="true"></i>{{ $material->durationLabel() }}
                                        </span>
                                    @endif
                                    <i class="bi {{ $done ? 'bi-arrow-repeat' : 'bi-play-circle-fill' }} course-video-play flex-shrink-0" aria-hidden="true"></i>
                                </a>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </div>
        </div>
    </section>
@endsection
