{{-- Ringkasan empat kartu statistik platform (dipakai ulang oleh Dashboard Super Admin & Admin). --}}
@php
    $detailed = $detailed ?? true;
    $showAdminLink = $showAdminLink ?? true;

    $cards = [
        [
            'key' => 'users',
            'icon' => 'people',
            'color' => 'primary',
            'label' => 'Pengguna',
            'value' => $stats['users']['total'],
            'details' => [
                $stats['users']['active'].' aktif',
                $stats['users']['inactive'].' nonaktif',
            ],
            'link' => null,
            'link_label' => null,
        ],
        [
            'key' => 'admins',
            'icon' => 'person-badge',
            'color' => 'success',
            'label' => 'Admin',
            'value' => $stats['admins']['total'],
            'details' => [
                $stats['admins']['active'].' aktif',
                $stats['admins']['inactive'].' nonaktif',
            ],
            'link' => $detailed && $showAdminLink ? route('super-admin.admins.index') : null,
            'link_label' => 'Kelola Admin',
        ],
        [
            'key' => 'elearning',
            'icon' => 'play-btn',
            'color' => 'info',
            'label' => 'E-Learning',
            'value' => $stats['elearning']['total'],
            'details' => [
                $stats['elearning']['published'].' dipublikasikan',
                $stats['elearning']['draft'].' draf',
                $stats['elearning']['courses'].' kursus',
            ],
            'link' => $detailed ? route('admin.materials.index') : null,
            'link_label' => 'Kelola E-Learning',
        ],
        [
            'key' => 'events',
            'icon' => 'calendar-event',
            'color' => 'warning',
            'label' => 'Kegiatan Karir Webinar',
            'value' => $stats['events']['total'],
            'details' => [
                $stats['events']['upcoming'].' mendatang',
                $stats['events']['completed'].' selesai',
            ],
            'link' => $detailed ? route('admin.events.index') : null,
            'link_label' => 'Kelola Kegiatan',
        ],
    ];
@endphp

<div class="row g-3 mb-4" dusk="platform-stats">
    @foreach ($cards as $card)
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="panel-card dash-stat dash-stat-{{ $card['color'] }} p-3 p-md-4 h-100 d-flex flex-column" dusk="stat-{{ $card['key'] }}">
                <div class="d-flex align-items-center gap-3 {{ $detailed ? 'mb-3' : 'mb-0' }}">
                    <span class="history-stat-icon dash-stat-icon bg-{{ $card['color'] }}-subtle text-{{ $card['color'] }}-emphasis" aria-hidden="true">
                        <i class="bi bi-{{ $card['icon'] }}"></i>
                    </span>
                    <div style="min-width: 0;">
                        <div class="small panel-muted fw-medium">{{ $card['label'] }}</div>
                        <div class="h3 fw-bold mb-0" dusk="stat-{{ $card['key'] }}-total">{{ $card['value'] }}</div>
                    </div>
                </div>

                @if ($detailed)
                    <div class="small panel-muted {{ $card['link'] ? 'mb-3' : 'mb-0' }}" dusk="stat-{{ $card['key'] }}-details">
                        {{ implode(' · ', $card['details']) }}
                    </div>
                @endif

                @if ($card['link'])
                    <div class="mt-auto pt-3 border-top">
                        <a
                            href="{{ $card['link'] }}"
                            class="link-primary small fw-semibold text-decoration-none d-inline-flex align-items-center gap-1 py-2"
                            dusk="stat-{{ $card['key'] }}-link"
                        >
                            <span>{{ $card['link_label'] }}</span>
                            <i class="bi bi-arrow-right" aria-hidden="true"></i>
                        </a>
                    </div>
                @endif
            </div>
        </div>
    @endforeach
</div>
