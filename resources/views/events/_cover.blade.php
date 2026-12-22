{{-- Gambar sampul kegiatan dengan fallback lokal. Variabel: $event, $class, $style, $lazy (opsional). --}}
@php($fallback = asset('images/placeholders/event-cover.svg'))
<img
    src="{{ $event->thumbnailSrc() ?? $fallback }}"
    alt="Sampul {{ $event->title }}"
    class="{{ $class ?? '' }}"
    @isset($style) style="{{ $style }}" @endisset
    @if ($lazy ?? true) loading="lazy" @endif
    onerror="this.onerror=null;this.src='{{ $fallback }}';"
>
