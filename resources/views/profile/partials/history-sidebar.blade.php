<aside class="col-lg-4 col-xl-3" dusk="sidebar">
    <div class="card profile-card profile-side border-0 shadow-sm rounded-4 text-center overflow-hidden">
        <div class="profile-side-cover" aria-hidden="true"></div>
        <div class="px-4 pb-4">
        @if ($user->profile?->avatar_path)
            <img src="{{ asset('storage/'.$user->profile->avatar_path) }}" class="profile-avatar profile-side-avatar mx-auto mb-3" dusk="sidebar-avatar" alt="Foto profil {{ $user->name }}">
        @else
            <span class="profile-avatar profile-avatar-default profile-side-avatar mx-auto mb-3" dusk="sidebar-avatar" aria-label="Avatar {{ $user->name }}">
                {{ filled($user->name) ? mb_strtoupper(mb_substr($user->name, 0, 1)) : '' }}
                @if (blank($user->name)) <i class="bi bi-person-fill"></i> @endif
            </span>
        @endif
        <h2 class="h5 fw-bold mb-1" dusk="sidebar-name">{{ $user->name }}</h2>
        <p class="text-secondary small mb-0 text-break">{{ $user->email }}</p>
        <hr class="my-4">
        <nav class="nav nav-pills profile-nav flex-column text-start gap-1">
            <a class="nav-link {{ request()->routeIs('profile.edit') ? 'active' : 'text-body' }}" href="{{ route('profile.edit') }}" dusk="nav-profile"><i class="bi bi-person me-2"></i>Profil</a>
            <a class="nav-link {{ request()->routeIs('profile.history.elearning') ? 'active' : 'text-body' }}" href="{{ route('profile.history.elearning') }}" dusk="nav-learning"><i class="bi bi-play-circle me-2"></i>Aktivitas E-Learning</a>
            <a class="nav-link {{ request()->routeIs('profile.history.events') ? 'active' : 'text-body' }}" href="{{ route('profile.history.events') }}" dusk="nav-events"><i class="bi bi-calendar-event me-2"></i>Aktivitas Kegiatan</a>
        </nav>
        </div>
    </div>
</aside>
