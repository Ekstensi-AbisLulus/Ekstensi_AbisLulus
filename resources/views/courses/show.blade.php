@extends('layouts.app')

@section('title', $course->title)

@section('content')
    <section class="py-4 py-lg-5">
        <div class="container">
            <div class="mb-4">
                <a href="{{ route('materials.index') }}" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Kembali ke Daftar Kursus
                </a>
            </div>

            <div class="card p-3 p-md-4 mb-4">
                <div class="row g-4 align-items-center">
                    <div class="col-12 col-md-4">
                        @if ($course->thumbnailSrc())
                            <img src="{{ $course->thumbnailSrc() }}" alt="Thumbnail {{ $course->title }}" class="img-fluid rounded object-fit-cover w-100" style="max-height: 220px;">
                        @else
                            <div class="rounded bg-light d-flex align-items-center justify-content-center text-primary" style="height: 180px;">
                                <i class="bi bi-collection-play-fill display-4" aria-hidden="true"></i>
                            </div>
                        @endif
                    </div>
                    <div class="col-12 col-md-8">
                        <h1 class="h3 fw-bold mb-2" dusk="course-title">{{ $course->title }}</h1>
                        <div class="d-flex flex-wrap align-items-center gap-3 small text-secondary mb-3">
                            <span dusk="course-uploader">
                                <i class="bi bi-person-circle me-1" aria-hidden="true"></i>{{ $course->admin?->displayUploaderName() ?? 'Tim AbisLulus' }}
                            </span>
                            <span>
                                <i class="bi bi-play-btn me-1" aria-hidden="true"></i>{{ $course->visibleMaterials->count() }} video
                            </span>
                            @if ($totalSeconds > 0)
                                <span>
                                    <i class="bi bi-clock me-1" aria-hidden="true"></i>Total {{ \App\Models\LearningMaterial::formatDuration($totalSeconds) }}
                                </span>
                            @endif
                        </div>
                        <p class="mb-0" style="white-space: pre-line;">{{ $course->description }}</p>
                    </div>
                </div>
            </div>

            <div class="card overflow-hidden">
                <div class="p-3 p-md-4 border-bottom">
                    <h2 class="h5 fw-bold mb-0">Daftar Video</h2>
                </div>
                @if ($course->visibleMaterials->isEmpty())
                    <div class="p-5 text-center text-secondary">
                        <i class="bi bi-camera-video-off fs-2 d-block mb-2" aria-hidden="true"></i>
                        <p class="small mb-0">Belum ada video di kursus ini.</p>
                    </div>
                @else
                    <ol class="list-group list-group-flush" dusk="course-video-list">
                        @foreach ($course->visibleMaterials as $index => $material)
                            <li class="list-group-item p-3">
                                <a href="{{ route('materials.show', $material) }}" class="d-flex align-items-center gap-3 text-decoration-none text-body" dusk="course-video-{{ $material->id }}">
                                    <span class="badge rounded-pill text-bg-primary flex-shrink-0" style="min-width: 2rem;">{{ $index + 1 }}</span>
                                    <span class="flex-grow-1 fw-semibold">{{ $material->title }}</span>
                                    @if ($material->durationLabel())
                                        <span class="small text-secondary flex-shrink-0">
                                            <i class="bi bi-clock me-1" aria-hidden="true"></i>{{ $material->durationLabel() }}
                                        </span>
                                    @endif
                                    <i class="bi bi-play-circle text-primary fs-5 flex-shrink-0" aria-hidden="true"></i>
                                </a>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </div>
        </div>
    </section>
@endsection
