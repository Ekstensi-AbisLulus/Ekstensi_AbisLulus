<?php

namespace Tests\Feature\SuperAdmin;

use App\Models\CareerEvent;
use App\Models\Course;
use App\Models\LearningMaterial;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Super Admin hanya dapat melihat kursus, materi E-Learning, kuis, dan kegiatan milik Admin:
 * tombol tambah, ubah, dan hapus tidak ditampilkan dan route-nya mengembalikan 403.
 */
class ContentViewOnlyTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_sees_lists_and_details_without_create_edit_delete_buttons(): void
    {
        $admin = User::factory()->admin()->create();
        $superAdmin = User::factory()->superAdmin()->create();
        $course = Course::factory()->for($admin, 'admin')->create(['title' => 'Kursus Milik Admin']);
        $material = LearningMaterial::factory()->forCourse($course, 1)->create(['title' => 'Materi Milik Admin']);
        $quiz = Quiz::factory()->create(['material_id' => $material->id, 'created_by' => $admin->id, 'title' => 'Kuis Milik Admin']);
        $event = CareerEvent::factory()->for($admin, 'admin')->create(['title' => 'Kegiatan Milik Admin']);

        $pages = [
            [route('admin.courses.index'), 'Kursus Milik Admin', [route('admin.courses.create'), route('admin.courses.edit', $course), 'course-delete-'.$course->id]],
            [route('admin.courses.show', $course), 'Kursus Milik Admin', [route('admin.materials.create', ['course' => $course->id]), route('admin.courses.edit', $course), 'deleteCourseModal']],
            [route('admin.materials.index'), 'Materi Milik Admin', [route('admin.materials.create'), route('admin.materials.edit', $material), 'deleteMaterialModal-'.$material->id]],
            [route('admin.materials.show', $material), 'Materi Milik Admin', [route('admin.materials.edit', $material), 'deleteMaterialModal', route('admin.quizzes.create')]],
            [route('admin.quizzes.index'), 'Kuis Milik Admin', [route('admin.quizzes.create'), route('admin.quizzes.edit', $quiz), 'deleteQuizModal-'.$quiz->id]],
            [route('admin.quizzes.show', $quiz), 'Kuis Milik Admin', [route('admin.quizzes.edit', $quiz), 'deleteQuizModal']],
            [route('admin.events.index'), 'Kegiatan Milik Admin', [route('admin.events.create'), route('admin.events.edit', $event), 'deleteEventModal-'.$event->id]],
            [route('admin.events.show', $event), 'Kegiatan Milik Admin', [route('admin.events.edit', $event), 'deleteEventModal']],
        ];

        foreach ($pages as [$url, $title, $hidden]) {
            $response = $this->actingAs($superAdmin)->get($url)->assertOk()->assertSee($title);

            foreach ($hidden as $needle) {
                $response->assertDontSee($needle, false);
            }
        }
    }

    public function test_super_admin_cannot_open_create_and_edit_forms(): void
    {
        $admin = User::factory()->admin()->create();
        $superAdmin = User::factory()->superAdmin()->create();
        $course = Course::factory()->for($admin, 'admin')->create();
        $material = LearningMaterial::factory()->forCourse($course, 1)->create();
        $quiz = Quiz::factory()->create(['material_id' => $material->id, 'created_by' => $admin->id]);
        $event = CareerEvent::factory()->for($admin, 'admin')->create();

        foreach ([
            route('admin.courses.create'),
            route('admin.courses.edit', $course),
            route('admin.materials.create'),
            route('admin.materials.edit', $material),
            route('admin.quizzes.create'),
            route('admin.quizzes.edit', $quiz),
            route('admin.events.create'),
            route('admin.events.edit', $event),
        ] as $url) {
            $this->actingAs($superAdmin)->get($url)->assertForbidden();
        }
    }
}
