<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\LearningMaterial;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Halaman publik E-Learning berbasis kursus.
 */
class CoursePublicViewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_display_uploader_name_prefers_organization_name(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Rina Pratiwi']);
        $this->assertSame('Rina Pratiwi', $admin->displayUploaderName());

        UserProfile::factory()->for($admin)->create(['organization_name' => 'Komunitas Digital Talent']);
        $this->assertSame('Komunitas Digital Talent', $admin->fresh()->displayUploaderName());
    }

    public function test_elearning_index_lists_published_courses_with_video_count_and_uploader(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Rina Pratiwi']);
        UserProfile::factory()->for($admin)->create(['organization_name' => 'Komunitas Digital Talent']);

        $course = Course::factory()->for($admin, 'admin')->create(['title' => 'Kursus Siap Kerja']);
        LearningMaterial::factory()->forCourse($course, 1)->create();
        LearningMaterial::factory()->forCourse($course, 2)->create();
        LearningMaterial::factory()->forCourse($course, 3)->unpublished()->create();

        Course::factory()->for($admin, 'admin')->unpublished()->create(['title' => 'Kursus Draf Rahasia']);
        Course::factory()->for($admin, 'admin')->create(['title' => 'Kursus Terhapus'])->delete();

        $this->get(route('materials.index'))
            ->assertOk()
            ->assertSee('Kursus Siap Kerja')
            ->assertSee('2 video')
            ->assertSee('Komunitas Digital Talent')
            ->assertDontSee('Kursus Draf Rahasia')
            ->assertDontSee('Kursus Terhapus')
            ->assertDontSee('Materi Lainnya');
    }

    public function test_elearning_index_shows_standalone_materials_section(): void
    {
        LearningMaterial::factory()->create(['title' => 'Materi Lama Tanpa Kursus']);
        LearningMaterial::factory()->unpublished()->create(['title' => 'Materi Lama Draf']);

        $this->get(route('materials.index'))
            ->assertOk()
            ->assertSee('Materi Lainnya')
            ->assertSee('Materi Lama Tanpa Kursus')
            ->assertDontSee('Materi Lama Draf');

        $this->get(route('materials.index', ['search' => 'Tanpa Kursus']))
            ->assertOk()
            ->assertSee('Materi Lama Tanpa Kursus');
    }

    public function test_elearning_index_search_by_course_title(): void
    {
        Course::factory()->create(['title' => 'Kursus Excel Dasar']);
        Course::factory()->create(['title' => 'Kursus Public Speaking']);

        $this->get(route('materials.index', ['search' => 'Excel']))
            ->assertOk()
            ->assertSee('Kursus Excel Dasar')
            ->assertDontSee('Kursus Public Speaking');

        $this->get(route('materials.index', ['search' => 'Tidak Ada']))
            ->assertOk()
            ->assertSee('Kursus tidak ditemukan');
    }

    public function test_course_detail_lists_videos_in_order_by_slug(): void
    {
        $course = Course::factory()->create(['title' => 'Kursus Wawancara']);
        LearningMaterial::factory()->forCourse($course, 2)->create(['title' => 'Video Dua', 'duration_seconds' => 600]);
        LearningMaterial::factory()->forCourse($course, 1)->create(['title' => 'Video Satu', 'duration_seconds' => 90]);
        LearningMaterial::factory()->forCourse($course, 3)->unpublished()->create(['title' => 'Video Draf']);

        $this->assertSame('/e-learning/kursus/kursus-wawancara', route('courses.show', $course, false));

        $this->get('/e-learning/kursus/kursus-wawancara')
            ->assertOk()
            ->assertSee('Kursus Wawancara')
            ->assertSeeInOrder(['Video Satu', 'Video Dua'])
            ->assertSee('1:30')
            ->assertSee('Total 11:30')
            ->assertDontSee('Video Draf');
    }

    public function test_draft_or_deleted_course_returns_404(): void
    {
        $draft = Course::factory()->unpublished()->create();
        $deleted = Course::factory()->create();
        $deleted->delete();

        $this->get(route('courses.show', $draft))->assertNotFound();
        $this->get('/e-learning/kursus/'.$deleted->slug)->assertNotFound();
        $this->get('/e-learning/kursus/tidak-ada')->assertNotFound();
    }

    public function test_material_in_draft_or_deleted_course_returns_404(): void
    {
        $draftCourse = Course::factory()->unpublished()->create();
        $inDraft = LearningMaterial::factory()->forCourse($draftCourse, 1)->create();

        $deletedCourse = Course::factory()->create();
        $inDeleted = LearningMaterial::factory()->forCourse($deletedCourse, 1)->create();
        $deletedCourse->delete();

        $deletedMaterial = LearningMaterial::factory()->forCourse(Course::factory()->create(), 1)->create();
        $deletedMaterial->delete();

        $this->get(route('materials.show', $inDraft))->assertNotFound();
        $this->get(route('materials.show', $inDeleted))->assertNotFound();
        $this->get('/e-learning/'.$deletedMaterial->id)->assertNotFound();
    }

    public function test_material_detail_has_previous_and_next_navigation_within_course(): void
    {
        $course = Course::factory()->create(['title' => 'Kursus Navigasi']);
        $first = LearningMaterial::factory()->forCourse($course, 1)->create(['title' => 'Video Pertama']);
        $draft = LearningMaterial::factory()->forCourse($course, 2)->unpublished()->create(['title' => 'Video Draf']);
        $second = LearningMaterial::factory()->forCourse($course, 3)->create(['title' => 'Video Kedua']);
        $third = LearningMaterial::factory()->forCourse($course, 4)->create(['title' => 'Video Ketiga']);
        LearningMaterial::factory()->forCourse(Course::factory()->create(), 1)->create(['title' => 'Video Kursus Lain']);

        $this->get(route('materials.show', $first))
            ->assertOk()
            ->assertSee('Kursus Navigasi')
            ->assertDontSee('Video sebelumnya')
            ->assertSee('Video berikutnya')
            ->assertSee(route('materials.show', $second), false);

        $this->get(route('materials.show', $second))
            ->assertOk()
            ->assertSee(route('materials.show', $first), false)
            ->assertSee(route('materials.show', $third), false)
            ->assertDontSee(route('materials.show', $draft), false);

        $this->get(route('materials.show', $third))
            ->assertOk()
            ->assertSee('Video sebelumnya')
            ->assertDontSee('Video berikutnya');
    }

    public function test_standalone_material_detail_still_works_without_navigation(): void
    {
        $material = LearningMaterial::factory()->create(['title' => 'Materi Mandiri']);

        $this->get(route('materials.show', $material))
            ->assertOk()
            ->assertSee('Materi Mandiri')
            ->assertSee('Kembali ke Daftar Materi')
            ->assertDontSee('Video berikutnya');
    }
}
