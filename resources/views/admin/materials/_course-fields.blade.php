{{--
    Field Kursus (wajib), Urutan, dan Durasi pada form tambah/ubah materi.
    Variabel: $courses (kursus yang boleh dipilih), $material (LearningMaterial|null), $selectedCourseId (int|null).
--}}
@php
    $material = $material ?? null;
    $currentCourseId = old('course_id', $material?->course_id ?? ($selectedCourseId ?? null));
@endphp

@if ($courses->isEmpty())
    <div class="alert alert-warning d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-3" role="alert" dusk="no-course-alert">
        <div>
            <i class="bi bi-collection me-1" aria-hidden="true"></i>
            <strong>Buat kursus dulu.</strong> Setiap materi video wajib masuk ke salah satu kursus, dan kamu belum punya kursus.
        </div>
        <a href="{{ route('admin.courses.create') }}" class="btn btn-sm btn-warning flex-shrink-0" dusk="create-course-link">
            <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Buat Kursus
        </a>
    </div>
@endif

<div class="row g-3 mb-3">
    <div class="col-12 col-md-6">
        <label for="course_id" class="form-label fw-medium">
            Kursus <span class="text-danger" aria-hidden="true">*</span>
        </label>
        <select
            id="course_id" dusk="course-select"
            name="course_id"
            required
            @disabled($courses->isEmpty())
            class="form-select @error('course_id') is-invalid @enderror"
        >
            <option value="">— Pilih kursus —</option>
            @foreach ($courses as $courseOption)
                <option value="{{ $courseOption->id }}" @selected((string) $currentCourseId === (string) $courseOption->id)>
                    {{ $courseOption->title }}{{ $courseOption->is_published ? '' : ' (Draf)' }}
                </option>
            @endforeach
        </select>
        @error('course_id')
            <div class="invalid-feedback d-block">{{ $message }}</div>
        @else
            <div class="form-text">Materi akan tampil di dalam kursus ini.</div>
        @enderror
    </div>

    <div class="col-6 col-md-3">
        <label for="sort_order" class="form-label fw-medium">Urutan</label>
        <input
            type="number"
            id="sort_order" dusk="sort-order-input"
            name="sort_order"
            min="1"
            max="9999"
            value="{{ old('sort_order', $material?->sort_order ?: null) }}"
            placeholder="Otomatis"
            class="form-control @error('sort_order') is-invalid @enderror"
        >
        @error('sort_order')
            <div class="invalid-feedback d-block">{{ $message }}</div>
        @else
            <div class="form-text">Kosongkan agar ditaruh paling akhir.</div>
        @enderror
    </div>

    <div class="col-6 col-md-3">
        <label for="duration" class="form-label fw-medium">
            Durasi video (menit:detik) <span class="text-danger" aria-hidden="true">*</span>
        </label>
        <input
            type="text"
            id="duration" dusk="duration-input"
            name="duration"
            value="{{ old('duration', $material?->durationLabel()) }}"
            required
            inputmode="numeric"
            pattern="\d{1,3}:[0-5]\d"
            placeholder="12:30"
            class="form-control @error('duration') is-invalid @enderror"
        >
        @error('duration')
            <div class="invalid-feedback d-block">{{ $message }}</div>
        @else
            <div class="form-text">Contoh: 12:30 untuk 12 menit 30 detik.</div>
        @enderror
    </div>
</div>
