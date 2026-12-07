{{-- Label materi terkait kuis. Variabel: $quiz (material.course sudah dimuat), $link (bool). --}}
@php($material = $quiz->material)
@if (! $material)
    <span class="text-secondary">—</span>
@else
    @php($label = ($material->course?->title ?? 'Tanpa kursus').' — '.$material->title)
    @if ($material->trashed())
        <span class="text-secondary">{{ $label }}</span>
        <span class="badge bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle ms-1" dusk="material-deleted-badge">
            <i class="bi bi-archive me-1" aria-hidden="true"></i>Materi dihapus
        </span>
    @elseif ($link ?? false)
        <a href="{{ route('admin.materials.show', $material) }}" class="text-decoration-none" dusk="quiz-material-link">{{ $label }}</a>
    @else
        <span>{{ $label }}</span>
    @endif
@endif
