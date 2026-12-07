@extends('layouts.app')

@section('title', 'Tentang Kami')

{{-- Isi halaman bersumber dari PRD §0–§3 dan §14 (docs/prd-abislulus.md). --}}
@php
    $stats = [
        ['value' => '19,44%', 'label' => 'pemuda 15–24 tahun berstatus NEET secara nasional', 'source' => 'BPS 2025', 'color' => 'primary'],
        ['value' => '24,84%', 'label' => 'pemuda 15–24 tahun berstatus NEET di Jawa Barat', 'source' => 'BPS 2025', 'color' => 'warning'],
        ['value' => '80%', 'label' => 'responden menganggap hard skill & soft skill sama penting', 'source' => 'Kuesioner 33 responden', 'color' => 'success'],
    ];

    $problems = [
        ['icon' => 'grid-3x3-gap', 'problem' => 'Layanan belajar dan kegiatan karier tersebar di banyak sumber.', 'answer' => 'E-Learning dan Career Mentoring dalam satu platform.'],
        ['icon' => 'wallet2', 'problem' => 'Biaya menjadi hambatan untuk belajar dan berkembang.', 'answer' => 'Semua layanan utama gratis, tanpa transaksi pembayaran.'],
        ['icon' => 'clipboard-check', 'problem' => 'Sulit mengukur pemahaman setelah belajar daring.', 'answer' => 'Kuis dengan skor serta jumlah benar dan salah langsung setelah dikirim.'],
        ['icon' => 'chat-heart', 'problem' => 'Tidak ada masukan dari pengguna sebelumnya.', 'answer' => 'Rating 1–5, ulasan materi, dan testimoni pengguna.'],
    ];

    $services = [
        ['icon' => 'play-btn', 'color' => 'primary', 'title' => 'E-Learning & Kursus', 'text' => 'Video pembelajaran hard skill dan soft skill yang dikelompokkan dalam kursus dan dipelajari berurutan.', 'url' => route('materials.index')],
        ['icon' => 'patch-question', 'color' => 'warning', 'title' => 'Kuis', 'text' => 'Uji pemahamanmu setelah menonton video dan lihat hasilnya saat itu juga.', 'url' => route('materials.index')],
        ['icon' => 'people', 'color' => 'success', 'title' => 'Career Mentoring', 'text' => 'Webinar dan sesi mentoring daring bersama praktisi lewat Zoom atau Google Meet.', 'url' => route('events.index')],
        ['icon' => 'star', 'color' => 'danger', 'title' => 'Rating & Ulasan', 'text' => 'Bagikan pengalamanmu dan temukan materi yang direkomendasikan pengguna lain.', 'url' => route('materials.index')],
        ['icon' => 'diagram-3', 'color' => 'info', 'title' => 'Komunitas', 'text' => 'Temukan komunitas dan organisasi pengembangan karier, lalu bergabung bersama mereka.', 'url' => route('communities.index')],
        ['icon' => 'newspaper', 'color' => 'secondary', 'title' => 'Artikel', 'text' => 'Panduan dan wawasan karier untuk lulusan SMA/SMK dan fresh graduate.', 'url' => route('articles.index')],
    ];

    $team = [
        ['name' => 'Fulca Liya Rufaidah', 'focus' => ['Profil & Riwayat Pengguna', 'Karir Webinar']],
        ['name' => 'Oktavia Rosa Laili', 'focus' => ['Landing Page', 'Akun Admin']],
        ['name' => 'Muhammad Fakhri Abdullah', 'focus' => ['Profil & Riwayat Admin', 'Kuis']],
        ['name' => 'Muhammad Aqeel Jabbar', 'focus' => ['E-Learning', 'Testimoni & Ulasan', 'Jenis Kursus']],
    ];
@endphp

@section('content')
    {{-- Hero --}}
    <section class="hero landing-hero py-5" dusk="about-hero">
        <div class="container py-lg-4">
            <div class="row align-items-center g-5">
                <div class="col-lg-7">
                    <span class="badge bg-primary-subtle text-primary-emphasis border border-primary-subtle rounded-pill px-3 py-2 mb-3">
                        <i class="bi bi-info-circle me-1" aria-hidden="true"></i>Tentang Kami
                    </span>
                    <h1 class="display-6 fw-bold mb-3">E-Learning &amp; Career Mentoring untuk <span class="text-primary">lulusan baru</span></h1>
                    <p class="lead panel-muted mb-0">
                        AbisLulus membantu lulusan SMA/SMK dan fresh graduate usia 17–24 tahun menyiapkan karier:
                        belajar lewat video, menguji pemahaman dengan kuis, dan mengikuti mentoring bersama praktisi,
                        semuanya gratis dalam satu platform.
                    </p>
                </div>
                <div class="col-lg-5">
                    <div class="row g-3">
                        <div class="col-6">
                            <div class="about-highlight">
                                <i class="bi bi-cash-coin text-success" aria-hidden="true"></i>
                                <div class="fw-bold fs-4">100%</div>
                                <div class="small text-secondary">Gratis, tanpa pembayaran</div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="about-highlight">
                                <i class="bi bi-mortarboard text-primary" aria-hidden="true"></i>
                                <div class="fw-bold fs-4">17–24</div>
                                <div class="small text-secondary">Tahun, usia sasaran</div>
                            </div>
                        </div>
                        <div class="col-12">
                            <div class="about-highlight about-highlight-sdg d-flex align-items-center gap-3 text-start">
                                <span class="about-sdg-badge" aria-hidden="true">8</span>
                                <div>
                                    <div class="fw-bold">SDG 8 · Target 8.6</div>
                                    <div class="small text-secondary">Mendukung upaya mengurangi pemuda yang tidak bekerja, sekolah, atau mengikuti pelatihan (NEET).</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- Latar belakang --}}
    <section class="section bg-white" dusk="about-background">
        <div class="container">
            <div class="text-center mb-5">
                <span class="landing-eyebrow">Latar Belakang</span>
                <h2 class="section-title">Mengapa AbisLulus Hadir</h2>
                <p class="panel-muted mb-0 mx-auto" style="max-width: 640px;">
                    Banyak lulusan baru kesulitan mendapatkan pembelajaran dan kegiatan pengembangan karier setelah lulus.
                </p>
            </div>
            <div class="row g-4">
                @foreach ($stats as $stat)
                    <div class="col-md-4">
                        <div class="card about-stat h-100 p-4 text-center">
                            <div class="display-6 fw-bold text-{{ $stat['color'] }} mb-2">{{ $stat['value'] }}</div>
                            <p class="mb-2">{{ $stat['label'] }}</p>
                            <span class="small text-secondary"><i class="bi bi-bar-chart me-1" aria-hidden="true"></i>{{ $stat['source'] }}</span>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- Masalah & solusi --}}
    <section class="section" dusk="about-problems">
        <div class="container">
            <div class="text-center mb-5">
                <span class="landing-eyebrow">Masalah &amp; Solusi</span>
                <h2 class="section-title">Yang Kami Selesaikan</h2>
            </div>
            <div class="row g-4">
                @foreach ($problems as $item)
                    <div class="col-md-6">
                        <div class="card about-problem h-100 p-4">
                            <div class="d-flex gap-3">
                                <span class="icon-box bg-primary-subtle text-primary flex-shrink-0" aria-hidden="true"><i class="bi bi-{{ $item['icon'] }}"></i></span>
                                <div>
                                    <p class="small text-secondary mb-1"><i class="bi bi-exclamation-circle me-1" aria-hidden="true"></i>{{ $item['problem'] }}</p>
                                    <p class="fw-semibold mb-0"><i class="bi bi-check-circle-fill text-success me-1" aria-hidden="true"></i>{{ $item['answer'] }}</p>
                                </div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- Layanan --}}
    <section class="section bg-white" dusk="about-services">
        <div class="container">
            <div class="text-center mb-5">
                <span class="landing-eyebrow">Layanan</span>
                <h2 class="section-title">Apa yang Bisa Kamu Lakukan</h2>
                <p class="panel-muted mb-0">Semua layanan utama AbisLulus dapat digunakan tanpa biaya.</p>
            </div>
            <div class="row g-4">
                @foreach ($services as $service)
                    <div class="col-md-6 col-lg-4">
                        <a href="{{ $service['url'] }}" class="card landing-service about-service h-100 p-4 text-decoration-none text-body">
                            <span class="icon-box bg-{{ $service['color'] }}-subtle text-{{ $service['color'] }}-emphasis mb-3" aria-hidden="true"><i class="bi bi-{{ $service['icon'] }}"></i></span>
                            <h3 class="h6 fw-bold mb-2">{{ $service['title'] }}</h3>
                            <p class="small text-secondary mb-0">{{ $service['text'] }}</p>
                        </a>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- Tim --}}
    <section class="section" dusk="about-team">
        <div class="container">
            <div class="text-center mb-5">
                <span class="landing-eyebrow">Tim</span>
                <h2 class="section-title">Tim Ekstensi</h2>
                <p class="panel-muted mb-0">Dikembangkan oleh Tim Ekstensi (SI-48-06) dengan metode Scrum.</p>
            </div>
            <div class="row g-4">
                @foreach ($team as $member)
                    <div class="col-sm-6 col-lg-3">
                        <div class="card about-member h-100 p-4 text-center" dusk="about-member">
                            <span class="about-member-avatar mx-auto mb-3" aria-hidden="true">
                                {{ collect(explode(' ', $member['name']))->filter()->take(2)->map(fn ($part) => mb_substr($part, 0, 1))->implode('') }}
                            </span>
                            <h3 class="h6 fw-bold mb-2">{{ $member['name'] }}</h3>
                            <div class="d-flex flex-wrap justify-content-center gap-1">
                                @foreach ($member['focus'] as $focus)
                                    <span class="badge bg-light text-secondary border fw-normal">{{ $focus }}</span>
                                @endforeach
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- Ajakan --}}
    <section class="pb-5">
        <div class="container">
            <div class="about-cta p-4 p-lg-5 text-center text-lg-start">
                <div class="row align-items-center g-4">
                    <div class="col-lg-8">
                        <h2 class="h3 fw-bold text-white mb-2">Siap melangkah setelah lulus?</h2>
                        <p class="text-white-50 mb-0">Mulai belajar, ikuti kegiatan, dan bergabung dengan komunitas, semuanya gratis.</p>
                    </div>
                    <div class="col-lg-4 text-lg-end">
                        @guest
                            <a href="{{ route('register') }}" class="btn btn-light btn-lg fw-semibold" dusk="about-cta">Daftar Gratis</a>
                        @else
                            <a href="{{ route('materials.index') }}" class="btn btn-light btn-lg fw-semibold" dusk="about-cta">Jelajahi E-Learning</a>
                        @endguest
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection
