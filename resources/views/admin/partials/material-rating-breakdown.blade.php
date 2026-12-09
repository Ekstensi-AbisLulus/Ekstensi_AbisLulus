@php
    $reviews = $material->reviews;
    $totalReviews = $reviews->count();

    // Hitung distribusi untuk setiap opsi aktif (urut skor tertinggi ke terendah).
    $distribution = $ratingQuestion->options
        ->sortByDesc('score')
        ->values()
        ->map(function ($option) use ($reviews) {
            $count = $reviews->filter(function ($review) use ($option) {
                if ($review->rating_option_id !== null) {
                    return (int) $review->rating_option_id === (int) $option->id;
                }

                return (int) $review->rating === (int) $option->score;
            })->count();

            return [
                'score' => $option->score,
                'label' => $option->label,
                'is_top' => (bool) $option->is_top_recommendation,
                'count' => $count,
                'archived' => false,
            ];
        })
        ->all();

    // Sertakan opsi lama (soft-deleted) yang masih memiliki data rating historis.
    $activeOptionIds = $ratingQuestion->options->pluck('id')->all();
    $archivedReviews = $reviews->filter(
        fn ($review) => $review->rating_option_id !== null && ! in_array((int) $review->rating_option_id, $activeOptionIds, true)
    );

    foreach ($archivedReviews->groupBy('rating_option_id') as $group) {
        $first = $group->first();
        $opt = $first->ratingOption;

        $distribution[] = [
            'score' => $opt?->score ?? $first->rating,
            'label' => $opt?->label ?? ('Skala '.$first->rating),
            'is_top' => (bool) ($opt?->is_top_recommendation ?? false),
            'count' => $group->count(),
            'archived' => true,
        ];
    }
@endphp

@if ($totalReviews === 0)
    <div class="text-center text-secondary small py-3">
        <i class="bi bi-star me-1" aria-hidden="true"></i>Belum ada rating rekomendasi dari pengguna untuk materi ini.
    </div>
@else
    <div class="mb-3">
        <div class="small fw-semibold text-secondary mb-2">
            Distribusi Jawaban · <span class="text-body">{{ $ratingQuestion->question_text }}</span>
        </div>
        <div class="d-flex flex-column gap-2">
            @foreach ($distribution as $row)
                @php
                    $percent = $totalReviews > 0 ? (int) round(($row['count'] / $totalReviews) * 100) : 0;
                @endphp
                <div>
                    <div class="d-flex align-items-center justify-content-between gap-2 small mb-1">
                        <span class="d-flex align-items-center gap-1 flex-wrap">
                            <span class="badge {{ $row['is_top'] ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $row['score'] }}</span>
                            <span>{{ $row['label'] }}</span>
                            @if ($row['is_top'])
                                <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle">Tertinggi</span>
                            @endif
                            @if ($row['archived'])
                                <span class="badge bg-light text-secondary border">Opsi lama</span>
                            @endif
                        </span>
                        <span class="text-secondary text-nowrap">
                            <strong class="text-body">{{ $row['count'] }}</strong> ({{ $percent }}%)
                        </span>
                    </div>
                    <div class="progress" style="height: 6px;">
                        <div
                            class="progress-bar {{ $row['is_top'] ? 'bg-success' : 'bg-primary' }}"
                            role="progressbar"
                            style="width: {{ $percent }}%;"
                            aria-valuenow="{{ $percent }}"
                            aria-valuemin="0"
                            aria-valuemax="100"
                        ></div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    <div class="border-top pt-3">
        <div class="small fw-semibold text-secondary mb-2">
            Daftar Pengguna Pemberi Rating ({{ $totalReviews }})
        </div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th scope="col">Pengguna</th>
                        <th scope="col">Pilihan Rating</th>
                        <th scope="col" class="text-end">Tanggal</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($reviews as $review)
                        <tr>
                            <td class="fw-medium">{{ $review->user?->name ?? 'Pengguna' }}</td>
                            <td>
                                @if ($review->ratingOption)
                                    <span class="badge {{ $review->ratingOption->is_top_recommendation ? 'bg-success-subtle text-success-emphasis border border-success-subtle' : 'bg-primary-subtle text-primary-emphasis border border-primary-subtle' }} fw-normal">
                                        {{ $review->ratingOption->score }} · {{ $review->ratingOption->label }}
                                    </span>
                                @else
                                    <span class="badge bg-primary-subtle text-primary-emphasis border border-primary-subtle fw-normal">
                                        Skala {{ $review->rating }}
                                    </span>
                                @endif
                            </td>
                            <td class="text-end text-secondary text-nowrap">
                                {{ $review->updated_at?->format('d M Y, H:i') ?? $review->created_at?->format('d M Y, H:i') }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif
