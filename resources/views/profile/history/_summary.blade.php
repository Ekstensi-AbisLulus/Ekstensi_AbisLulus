{{-- Ringkasan aktivitas pengguna. Variabel: $summary (dari ProfileHistoryController::summary). --}}
@php
    $cards = [
        ['icon' => 'check2-circle', 'color' => 'success', 'label' => 'Materi selesai', 'value' => $summary['materials_completed'], 'key' => 'materials-completed'],
        ['icon' => 'patch-question', 'color' => 'primary', 'label' => 'Kuis dikerjakan', 'value' => $summary['quizzes_done'], 'key' => 'quizzes-done'],
        ['icon' => 'graph-up', 'color' => 'warning', 'label' => 'Rata-rata nilai', 'value' => $summary['average_score'] === null ? '—' : rtrim(rtrim(number_format($summary['average_score'], 1, ',', ''), '0'), ','), 'key' => 'average-score'],
        ['icon' => 'calendar-check', 'color' => 'info', 'label' => 'Kegiatan dihadiri', 'value' => $summary['events_attended'], 'key' => 'events-attended'],
    ];
@endphp

<div class="row g-3 mb-4" dusk="history-summary">
    @foreach ($cards as $card)
        <div class="col-6 col-xl-3">
            <div class="history-stat">
                <span class="history-stat-icon bg-{{ $card['color'] }}-subtle text-{{ $card['color'] }}-emphasis" aria-hidden="true">
                    <i class="bi bi-{{ $card['icon'] }}"></i>
                </span>
                <div style="min-width: 0">
                    <div class="small text-secondary text-truncate">{{ $card['label'] }}</div>
                    <div class="h5 fw-bold mb-0" dusk="summary-{{ $card['key'] }}">{{ $card['value'] }}</div>
                </div>
            </div>
        </div>
    @endforeach
</div>
