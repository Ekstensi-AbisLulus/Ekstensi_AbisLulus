{{-- Field bersama form tambah/ubah kegiatan. Variabel: $event (CareerEvent|null). --}}
@php
    $event = $event ?? null;
    $existingThumbnailUrl = $event && is_string($event->thumbnail_url)
        && (str_starts_with($event->thumbnail_url, 'http://') || str_starts_with($event->thumbnail_url, 'https://'))
        ? $event->thumbnail_url
        : '';
    $dateValue = fn (string $field) => old($field, $event?->{$field}?->format('Y-m-d\TH:i'));
    $selectedCategory = old('category', $event?->category?->value);
    $selectedPlatform = old('platform', $event?->platform?->value);
    $selectedStatus = old('status', $event?->status?->value ?? \App\Enums\EventStatus::Draft->value);
    // Kegiatan baru hanya Draf/Dipublikasikan; saat mengubah, semua status tersedia.
    $statusOptions = $event
        ? \App\Enums\EventStatus::cases()
        : [\App\Enums\EventStatus::Draft, \App\Enums\EventStatus::Published];
@endphp

<div class="mb-3">
    <label for="title" class="form-label fw-medium">
        Judul Kegiatan <span class="text-danger" aria-hidden="true">*</span>
    </label>
    <input
        type="text"
        id="title" dusk="event-title-input"
        name="title"
        value="{{ old('title', $event?->title) }}"
        maxlength="200"
        required
        placeholder="Contoh: Webinar Persiapan Wawancara Kerja"
        class="form-control @error('title') is-invalid @enderror"
    >
    @error('title')
        <div class="invalid-feedback d-block">{{ $message }}</div>
    @else
        <div class="form-text">Maksimal 200 karakter.</div>
    @enderror
</div>

<div class="mb-3">
    <label for="description" class="form-label fw-medium">
        Deskripsi <span class="text-danger" aria-hidden="true">*</span>
    </label>
    <textarea
        id="description" dusk="event-description-input"
        name="description"
        rows="5"
        required
        placeholder="Jelaskan materi, pembicara, dan manfaat kegiatan ini..."
        class="form-control @error('description') is-invalid @enderror"
    >{{ old('description', $event?->description) }}</textarea>
    @error('description')
        <div class="invalid-feedback d-block">{{ $message }}</div>
    @enderror
</div>

<div class="mb-3">
    <label for="category" class="form-label fw-medium">
        Kategori <span class="text-danger" aria-hidden="true">*</span>
    </label>
    <select
        id="category" dusk="event-category-select"
        name="category"
        required
        class="form-select @error('category') is-invalid @enderror"
    >
        <option value="" disabled @selected(blank($selectedCategory))>Pilih kategori</option>
        @foreach (\App\Enums\EventCategory::cases() as $category)
            <option value="{{ $category->value }}" @selected($selectedCategory === $category->value)>{{ $category->label() }}</option>
        @endforeach
    </select>
    @error('category')
        <div class="invalid-feedback d-block">{{ $message }}</div>
    @enderror
</div>

@if ($event?->thumbnailSrc())
    <div class="mb-3">
        <span class="form-label fw-medium d-block">Sampul Saat Ini</span>
        <img src="{{ $event->thumbnailSrc() }}" alt="Sampul {{ $event->title }}" width="200" height="112" class="rounded border object-fit-cover">
    </div>
@endif

<div class="row g-3 mb-3">
    <div class="col-12 col-md-6">
        <label for="thumbnail" class="form-label fw-medium">Unggah Sampul (Opsional)</label>
        <input
            type="file"
            id="thumbnail" dusk="event-thumbnail-input"
            name="thumbnail"
            accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
            class="form-control @error('thumbnail') is-invalid @enderror"
        >
        @error('thumbnail')
            <div class="invalid-feedback d-block">{{ $message }}</div>
        @else
            <div class="form-text">Format JPG, JPEG, PNG, atau WebP (maks. 2 MB).</div>
        @enderror
    </div>
    <div class="col-12 col-md-6">
        <label for="thumbnail_url" class="form-label fw-medium">Atau URL Sampul (Opsional)</label>
        <input
            type="url"
            id="thumbnail_url" dusk="event-thumbnail-url-input"
            name="thumbnail_url"
            value="{{ old('thumbnail_url', $existingThumbnailUrl) }}"
            maxlength="2048"
            placeholder="https://example.com/sampul.jpg"
            class="form-control @error('thumbnail_url') is-invalid @enderror"
        >
        @error('thumbnail_url')
            <div class="invalid-feedback d-block">{{ $message }}</div>
        @else
            <div class="form-text">Jika mengunggah file sekaligus mengisi URL, file unggahan yang akan dipakai.</div>
        @enderror
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-12 col-md-4">
        <label for="start_at" class="form-label fw-medium">
            Waktu Mulai <span class="text-danger" aria-hidden="true">*</span>
        </label>
        <input
            type="datetime-local"
            id="start_at" dusk="event-start-input"
            name="start_at"
            value="{{ $dateValue('start_at') }}"
            required
            class="form-control @error('start_at') is-invalid @enderror"
        >
        @error('start_at')
            <div class="invalid-feedback d-block">{{ $message }}</div>
        @else
            <div class="form-text">Waktu dalam WIB.</div>
        @enderror
    </div>
    <div class="col-12 col-md-4">
        <label for="end_at" class="form-label fw-medium">
            Waktu Selesai <span class="text-danger" aria-hidden="true">*</span>
        </label>
        <input
            type="datetime-local"
            id="end_at" dusk="event-end-input"
            name="end_at"
            value="{{ $dateValue('end_at') }}"
            required
            class="form-control @error('end_at') is-invalid @enderror"
        >
        @error('end_at')
            <div class="invalid-feedback d-block">{{ $message }}</div>
        @enderror
    </div>
    <div class="col-12 col-md-4">
        <label for="registration_closes_at" class="form-label fw-medium">Batas Pendaftaran (Opsional)</label>
        <input
            type="datetime-local"
            id="registration_closes_at" dusk="event-registration-closes-input"
            name="registration_closes_at"
            value="{{ $dateValue('registration_closes_at') }}"
            class="form-control @error('registration_closes_at') is-invalid @enderror"
        >
        @error('registration_closes_at')
            <div class="invalid-feedback d-block">{{ $message }}</div>
        @else
            <div class="form-text">Kosongkan agar pendaftaran dibuka sampai kegiatan dimulai.</div>
        @enderror
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-12 col-md-4">
        <label for="platform" class="form-label fw-medium">
            Platform <span class="text-danger" aria-hidden="true">*</span>
        </label>
        <select
            id="platform" dusk="event-platform-select"
            name="platform"
            required
            class="form-select @error('platform') is-invalid @enderror"
        >
            <option value="" disabled @selected(blank($selectedPlatform))>Pilih platform</option>
            @foreach (\App\Enums\EventPlatform::cases() as $platform)
                <option value="{{ $platform->value }}" @selected($selectedPlatform === $platform->value)>{{ $platform->label() }}</option>
            @endforeach
        </select>
        @error('platform')
            <div class="invalid-feedback d-block">{{ $message }}</div>
        @enderror
    </div>
    <div class="col-12 col-md-8">
        <label for="meeting_url" class="form-label fw-medium">
            Link Meeting <span class="text-danger" aria-hidden="true">*</span>
        </label>
        <input
            type="url"
            id="meeting_url" dusk="event-meeting-url-input"
            name="meeting_url"
            value="{{ old('meeting_url', $event?->meeting_url) }}"
            maxlength="2048"
            required
            placeholder="https://zoom.us/j/1234567890"
            class="form-control @error('meeting_url') is-invalid @enderror"
        >
        @error('meeting_url')
            <div class="invalid-feedback d-block">{{ $message }}</div>
        @enderror
        <div class="form-text" dusk="event-meeting-url-hint">
            <i class="bi bi-shield-lock me-1" aria-hidden="true"></i>Aktifkan Waiting Room dan passcode (Zoom) atau matikan akses cepat (Google Meet). Link hanya untuk peserta terdaftar.
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-12 col-md-4">
        <label for="capacity" class="form-label fw-medium">Kuota Peserta (Opsional)</label>
        <input
            type="number"
            id="capacity" dusk="event-capacity-input"
            name="capacity"
            value="{{ old('capacity', $event?->capacity) }}"
            min="1"
            step="1"
            placeholder="Tanpa batas"
            class="form-control @error('capacity') is-invalid @enderror"
        >
        @error('capacity')
            <div class="invalid-feedback d-block">{{ $message }}</div>
        @else
            <div class="form-text">Kosongkan bila kuota tanpa batas.</div>
        @enderror
    </div>
    <div class="col-12 col-md-4">
        <label for="status" class="form-label fw-medium">
            Status <span class="text-danger" aria-hidden="true">*</span>
        </label>
        <select
            id="status" dusk="event-status-select"
            name="status"
            required
            class="form-select @error('status') is-invalid @enderror"
        >
            @foreach ($statusOptions as $status)
                <option value="{{ $status->value }}" @selected($selectedStatus === $status->value)>{{ $status->label() }}</option>
            @endforeach
        </select>
        @error('status')
            <div class="invalid-feedback d-block">{{ $message }}</div>
        @else
            <div class="form-text">Kegiatan draf tidak tampil dan belum bisa didaftar pengguna.</div>
        @enderror
    </div>
</div>
