{{-- Jadwal kegiatan berformat Indonesia (WIB). Variabel: $event. --}}
@php
    $start = $event->start_at?->locale('id');
    $end = $event->end_at?->locale('id');
@endphp
@if ($start)
    {{ $start->translatedFormat('d M Y, H:i') }}–{{ $end && $end->isSameDay($start) ? $end->translatedFormat('H:i') : $end?->translatedFormat('d M Y, H:i') }} WIB
@endif
