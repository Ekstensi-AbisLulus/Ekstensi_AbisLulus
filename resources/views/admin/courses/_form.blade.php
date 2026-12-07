{{-- Field bersama form tambah/ubah kursus. Variabel: $course (Course|null). --}}
@php
    $course = $course ?? null;
    $existingThumbnailUrl = $course && is_string($course->thumbnail_url)
        && (str_starts_with($course->thumbnail_url, 'http://') || str_starts_with($course->thumbnail_url, 'https://'))
        ? $course->thumbnail_url
        : '';
@endphp

<div class="mb-3">
    <label for="title" class="form-label fw-medium">
        Judul Kursus <span class="text-danger" aria-hidden="true">*</span>
    </label>
    <input
        type="text"
        id="title" dusk="course-title-input"
        name="title"
        value="{{ old('title', $course?->title) }}"
        maxlength="200"
        required
        placeholder="Contoh: Siap Kerja: CV & Wawancara"
        class="form-control @error('title') is-invalid @enderror"
    >
    @error('title')
        <div class="invalid-feedback d-block">{{ $message }}</div>
    @else
        <div class="form-text">Maksimal 200 karakter. Alamat halaman kursus dibuat otomatis dari judul.</div>
    @enderror
</div>

<div class="mb-3">
    <label for="description" class="form-label fw-medium">
        Deskripsi Kursus <span class="text-danger" aria-hidden="true">*</span>
    </label>
    <textarea
        id="description" dusk="course-description-input"
        name="description"
        rows="5"
        required
        placeholder="Jelaskan tujuan dan isi kursus ini..."
        class="form-control @error('description') is-invalid @enderror"
    >{{ old('description', $course?->description) }}</textarea>
    @error('description')
        <div class="invalid-feedback d-block">{{ $message }}</div>
    @enderror
</div>

@if ($course?->thumbnailSrc())
    <div class="mb-3">
        <span class="form-label fw-medium d-block">Thumbnail Saat Ini</span>
        <img src="{{ $course->thumbnailSrc() }}" alt="Thumbnail {{ $course->title }}" width="200" height="112" class="rounded border object-fit-cover">
    </div>
@endif

<div class="row g-3 mb-3">
    <div class="col-12 col-md-6">
        <label for="thumbnail" class="form-label fw-medium">Unggah Thumbnail (Opsional)</label>
        <input
            type="file"
            id="thumbnail" dusk="course-thumbnail-input"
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
        <label for="thumbnail_url" class="form-label fw-medium">Atau URL Thumbnail (Opsional)</label>
        <input
            type="url"
            id="thumbnail_url" dusk="course-thumbnail-url-input"
            name="thumbnail_url"
            value="{{ old('thumbnail_url', $existingThumbnailUrl) }}"
            maxlength="2048"
            placeholder="https://example.com/thumbnail.jpg"
            class="form-control @error('thumbnail_url') is-invalid @enderror"
        >
        @error('thumbnail_url')
            <div class="invalid-feedback d-block">{{ $message }}</div>
        @else
            <div class="form-text">Jika mengunggah file sekaligus mengisi URL, file unggahan yang akan dipakai.</div>
        @enderror
    </div>
</div>

<div class="mb-4">
    <input type="hidden" name="is_published" value="0">
    <div class="form-check form-switch">
        <input
            class="form-check-input"
            type="checkbox"
            role="switch"
            id="is_published" dusk="course-publish-switch"
            name="is_published"
            value="1"
            @checked((bool) old('is_published', $course?->is_published ?? true))
        >
        <label class="form-check-label fw-medium" for="is_published">Publikasikan kursus</label>
    </div>
    <div class="form-text">Kursus draf beserta seluruh videonya tidak tampil di halaman E-Learning pengguna.</div>
</div>
