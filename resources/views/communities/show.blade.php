@extends('layouts.app')

@section('title', $community->displayUploaderName())

@section('content')
    @php($profile = $community->profile)

    <section class="py-4 py-lg-5">
        <div class="container">
            <div class="mb-4">
                <a href="{{ route('communities.index') }}" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Kembali ke Daftar Komunitas
                </a>
            </div>

            {{-- Profil komunitas --}}
            <div class="card p-4 mb-4" dusk="community-profile">
                <div class="d-flex flex-column flex-md-row gap-4 align-items-md-center">
                    @include('partials.avatar', ['user' => $community, 'size' => 'xl'])

                    <div class="flex-grow-1">
                        <span class="badge text-bg-primary bg-opacity-75 mb-2">{{ $profile->organization_type->label() }}</span>
                        <h1 class="h3 fw-bold mb-1" dusk="community-name">{{ $community->displayUploaderName() }}</h1>
                        <p class="small text-secondary mb-3">
                            <i class="bi bi-person-badge me-1" aria-hidden="true"></i>Dikelola oleh {{ $community->name }}
                        </p>
                        @include('communities._socials', ['profile' => $profile])
                    </div>

                    @if ($profile->join_url)
                        <div>
                            <a href="{{ $profile->join_url }}" target="_blank" rel="noopener noreferrer" class="btn btn-primary btn-lg" dusk="join-button">
                                <i class="bi bi-person-plus me-1" aria-hidden="true"></i>Gabung Komunitas
                            </a>
                        </div>
                    @endif
                </div>

                <hr class="my-4">

                <h2 class="h6 fw-semibold mb-2">Tentang Komunitas</h2>
                <p class="mb-0" style="white-space: pre-line;">{{ $profile->organization_description ?: 'Komunitas ini belum menambahkan deskripsi.' }}</p>
            </div>

            <div class="row g-4">
                {{-- Kursus --}}
                <div class="col-12 col-lg-7">
                    <div class="card p-4 h-100" dusk="community-courses">
                        <h2 class="h5 fw-semibold mb-3"><i class="bi bi-collection-play text-primary me-2" aria-hidden="true"></i>Kursus</h2>

                        @forelse ($courses as $course)
                            <a href="{{ route('courses.show', $course) }}" class="d-flex align-items-center gap-3 p-2 rounded text-decoration-none link-body-emphasis border-bottom">
                                @if ($course->thumbnailSrc())
                                    <img src="{{ $course->thumbnailSrc() }}" alt="" class="rounded object-fit-cover" width="96" height="54">
                                @else
                                    <span class="rounded bg-light d-inline-flex align-items-center justify-content-center text-primary" style="width: 96px; height: 54px;">
                                        <i class="bi bi-collection-play-fill" aria-hidden="true"></i>
                                    </span>
                                @endif
                                <span>
                                    <span class="d-block fw-medium">{{ $course->title }}</span>
                                    <span class="small text-secondary">{{ $course->visible_materials_count }} video</span>
                                </span>
                            </a>
                        @empty
                            <p class="text-secondary small mb-0" dusk="no-courses">Komunitas ini belum memiliki kursus.</p>
                        @endforelse
                    </div>
                </div>

                {{-- Kegiatan mendatang --}}
                <div class="col-12 col-lg-5">
                    <div class="card p-4 h-100" dusk="community-events">
                        <h2 class="h5 fw-semibold mb-3"><i class="bi bi-calendar-event text-primary me-2" aria-hidden="true"></i>Kegiatan Mendatang</h2>

                        @forelse ($events as $event)
                            <a href="{{ route('events.show', $event) }}" class="d-block p-2 rounded text-decoration-none link-body-emphasis border-bottom">
                                <span class="d-block fw-medium">{{ $event->title }}</span>
                                <span class="small text-secondary">
                                    <i class="bi bi-clock me-1" aria-hidden="true"></i>{{ $event->start_at->locale('id')->translatedFormat('d F Y, H:i') }}
                                    @if ($event->category)
                                        · {{ $event->category->label() }}
                                    @endif
                                </span>
                            </a>
                        @empty
                            <p class="text-secondary small mb-0" dusk="no-events">Belum ada kegiatan mendatang.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection
