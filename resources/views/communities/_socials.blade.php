{{-- Ikon media sosial komunitas. Param: $profile (UserProfile|null), $class (opsional). --}}
@php
    $links = array_filter([
        ['url' => $profile?->instagram_url, 'icon' => 'instagram', 'label' => 'Instagram'],
        ['url' => $profile?->linkedin_url, 'icon' => 'linkedin', 'label' => 'LinkedIn'],
        ['url' => $profile?->website_url, 'icon' => 'globe', 'label' => 'Website'],
    ], fn (array $link) => filled($link['url']));
@endphp

@if ($links)
    <div class="d-flex flex-wrap gap-2 {{ $class ?? '' }}" dusk="community-socials">
        @foreach ($links as $link)
            <a href="{{ $link['url'] }}" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-light border"
                title="{{ $link['label'] }}" aria-label="{{ $link['label'] }} {{ $profile->organization_name }}" dusk="social-{{ $link['icon'] }}">
                <i class="bi bi-{{ $link['icon'] }}" aria-hidden="true"></i>
            </a>
        @endforeach
    </div>
@endif
