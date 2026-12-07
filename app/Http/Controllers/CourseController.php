<?php

namespace App\Http\Controllers;

use App\Models\Course;
use Illuminate\View\View;

/**
 * Detail kursus publik: daftar video berurutan.
 * Kursus terhapus otomatis 404 lewat route model binding; kursus draf juga 404.
 */
class CourseController extends Controller
{
    public function show(Course $course): View
    {
        abort_unless($course->is_published, 404);

        $course->load(['admin.profile', 'visibleMaterials']);

        $totalSeconds = (int) $course->visibleMaterials->sum('duration_seconds');

        return view('courses.show', compact('course', 'totalSeconds'));
    }
}
