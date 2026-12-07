{{-- Ringkasan aktivitas pengguna. Variabel: $summary (dari ProfileHistoryController::summary). --}}
@php
    $cards = [
        ['icon' => 'check2-circle', 'label' => 'Materi selesai', 'value' => $summary['materials_completed'], 'key' => 'materials-completed'],
        ['icon' => 'patch-question', 'label' => 'Kuis dikerjakan', 'value' => $summary['quizzes_done'], 'key' => 'quizzes-done'],
        ['icon' => 'graph-up', 'label' => 'Rata-rata nilai', 'value' => $summary['average_score'] === null ? '—' : rtrim(rtrim(number_format($summary['average_score'], 1, ',', ''), '0'), ','), 'key' => 'average-score'],
        ['icon' => 'calendar-check', 'label' => 'Kegiatan dihadiri', 'value' => $summary['events_attended'], 'key' => 'events-attended'],
    ];
@endphp

<div class="row g-3 mb-4" dusk="history-summary">
    @foreach ($cards as $card)
        <div class="col-6 col-xl-3">
            <div class="border rounded-3 p-3 h-100 bg-light-subtle">
                <div class="small text-secondary mb-1">
                    <i class="bi bi-{{ $card['icon'] }} me-1" aria-hidden="true"></i>{{ $card['label'] }}
                </div>
                <div class="h4 fw-bold mb-0" dusk="summary-{{ $card['key'] }}">{{ $card['value'] }}</div>
            </div>
        </div>
    @endforeach
</div>
