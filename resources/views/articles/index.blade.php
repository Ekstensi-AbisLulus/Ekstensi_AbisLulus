@extends('layouts.app')

@section('title', 'Artikel')

@section('content')
    <section class="hero learn-hero py-5">
        <div class="container">
            <div class="row align-items-center g-4">
                <div class="col-12 col-lg-7">
                    <span class="badge bg-primary-subtle text-primary-emphasis border border-primary-subtle fw-semibold px-3 py-2 rounded-pill mb-3">
                        <i class="bi bi-newspaper me-1" aria-hidden="true"></i>Wawasan Karier
                    </span>
                    <h1 class="display-6 fw-bold mb-2">Artikel &amp; Panduan Karier</h1>
                    <p class="text-secondary mb-3">
                        Temukan tips melamar kerja, penyusunan CV, persiapan wawancara, dan pengembangan diri untuk lulusan baru.
                    </p>
                    <div class="d-flex flex-wrap gap-3">
                        <span class="learn-perk"><i class="bi bi-file-earmark-person" aria-hidden="true"></i>CV &amp; lamaran</span>
                        <span class="learn-perk"><i class="bi bi-chat-dots" aria-hidden="true"></i>Wawancara</span>
                        <span class="learn-perk"><i class="bi bi-graph-up-arrow" aria-hidden="true"></i>Pengembangan diri</span>
                    </div>
                </div>
                <div class="col-12 col-lg-5">
                    <form method="GET" action="{{ route('articles.index') }}" class="card learn-search p-3 p-md-4" role="search">
                        <label for="search-article" class="form-label small fw-semibold text-secondary">Cari artikel</label>
                        <div class="input-group">
                            <span class="input-group-text bg-white border-end-0">
                                <i class="bi bi-search text-secondary" aria-hidden="true"></i>
                            </span>
                            <input
                                type="search"
                                id="search-article"
                                name="search"
                                value="{{ $search }}"
                                placeholder="Cari judul artikel..."
                                class="form-control border-start-0"
                            >
                            <button type="submit" class="btn btn-primary">Cari</button>
                            @if ($search !== '')
                                <a href="{{ route('articles.index') }}" class="btn btn-outline-secondary">Reset</a>
                            @endif
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </section>

    <section class="section pt-4">
        <div class="container">
            @if ($articles->isEmpty())
                <div class="card learn-card p-5 text-center text-secondary">
                    <span class="icon-box bg-primary-subtle text-primary mx-auto mb-3" aria-hidden="true"><i class="bi bi-journal-x"></i></span>
                    @if ($search !== '')
                        <h2 class="h5 fw-semibold text-body mb-1">Artikel tidak ditemukan</h2>
                        <p class="small mb-3">
                            Tidak ada artikel dengan judul yang memuat <strong>"{{ $search }}"</strong>.
                        </p>
                        <div>
                            <a href="{{ route('articles.index') }}" class="btn btn-outline-secondary">
                                Tampilkan Semua Artikel
                            </a>
                        </div>
                    @else
                        <h2 class="h5 fw-semibold text-body mb-1">Belum ada artikel</h2>
                        <p class="small mb-0">
                            Artikel panduan karier akan segera tersedia di halaman ini.
                        </p>
                    @endif
                </div>
            @else
                <div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-4">
                    <div>
                        <h2 class="h4 fw-bold mb-1">Daftar Artikel</h2>
                        <p class="text-secondary small mb-0">
                            @if ($search !== '')
                                Hasil pencarian untuk <strong class="text-body">"{{ $search }}"</strong>
                            @else
                                Diurutkan dari yang terbaru.
                            @endif
                        </p>
                    </div>
                    <span class="badge rounded-pill bg-light text-secondary border fw-normal px-3 py-2">{{ $articles->total() }} artikel</span>
                </div>

                <div class="row g-4">
                    @foreach ($articles as $article)
                        <div class="col-12 col-md-6 col-lg-4">
                            <article dusk="article-card" class="card learn-card h-100 d-flex flex-column overflow-hidden">
                                <a href="{{ route('articles.show', $article) }}" class="learn-thumb text-decoration-none" tabindex="-1" aria-hidden="true">
                                    <img
                                        src="{{ $article->coverImageSrc() ?? asset('images/placeholders/article-cover.svg') }}"
                                        alt=""
                                        width="800"
                                        height="450"
                                        @if ($loop->first) fetchpriority="high" @else loading="lazy" @endif
                                        class="article-card-cover"
                                    >
                                    <span class="learn-thumb-tag"><i class="bi bi-newspaper me-1"></i>Artikel</span>
                                </a>
                                <div class="card-body p-4 d-flex flex-column flex-grow-1">
                                    <div class="small text-primary fw-medium mb-1">
                                        <i class="bi bi-calendar3 me-1" aria-hidden="true"></i>{{ ($article->published_at ?? $article->created_at)?->format('d M Y') }}
                                    </div>
                                    <h2 class="card-title h6 fw-semibold mb-2">
                                        <a href="{{ route('articles.show', $article) }}" class="text-decoration-none text-body">{{ $article->title }}</a>
                                    </h2>
                                    <p class="text-secondary small mb-3 learn-desc">
                                        {{ $article->excerpt ?: \Illuminate\Support\Str::limit(strip_tags($article->content), 140) }}
                                    </p>
                                    <a href="{{ route('articles.show', $article) }}" class="btn btn-primary w-100 mt-auto">
                                        <i class="bi bi-book me-1" aria-hidden="true"></i>Baca Artikel
                                    </a>
                                </div>
                            </article>
                        </div>
                    @endforeach
                </div>

                @if ($articles->hasPages())
                    <div class="mt-5 d-flex justify-content-center" dusk="pagination">
                        {{ $articles->links() }}
                    </div>
                @endif
            @endif
        </div>
    </section>
@endsection
