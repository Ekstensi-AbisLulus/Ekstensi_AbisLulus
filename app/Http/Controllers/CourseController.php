<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\MaterialProgress;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Detail kursus publik: daftar video berurutan.
 * Kursus terhapus otomatis 404 lewat route model binding; kursus draf juga 404.
 */
class CourseController extends Controller
{
    public function show(Request $request, Course $course): View
    {
        abort_unless($course->is_published, 404);

        $course->load([
            'admin.profile',
            'visibleMaterials' => fn ($query) => $query->withCount('quizzes'),
        ]);

        $materials = $course->visibleMaterials;
        $totalSeconds = (int) $materials->sum('duration_seconds');

        // Progres hanya untuk role user (admin tidak menonton sebagai peserta).
        $user = $request->user();
        $tracksProgress = $user !== null && $user->isUser();

        $progress = $tracksProgress && $materials->isNotEmpty()
            ? MaterialProgress::query()
                ->where('user_id', $user->id)
                ->whereIn('material_id', $materials->modelKeys())
                ->get()
                ->each(fn (MaterialProgress $row) => $row->setRelation('material', $materials->find($row->material_id)))
                ->keyBy('material_id')
            : collect();

        $completedCount = $progress->filter(fn (MaterialProgress $row) => $row->isCompleted())->count();
        $coursePercent = $materials->isEmpty() ? 0 : (int) floor($completedCount / $materials->count() * 100);

        // Video tujuan tombol utama: video pertama yang belum selesai, atau video pertama.
        $nextMaterial = $materials->first(fn ($material) => ! $progress->get($material->id)?->isCompleted())
            ?? $materials->first();

        return view('courses.show', compact(
            'course', 'totalSeconds', 'tracksProgress', 'progress', 'completedCount', 'coursePercent', 'nextMaterial',
        ));
    }
}
