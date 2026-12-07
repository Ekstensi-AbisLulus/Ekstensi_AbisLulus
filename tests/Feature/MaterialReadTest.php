<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\LearningMaterial;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MaterialReadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_admin_can_view_created_materials_in_index_and_detail(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Admin Aqeel']);
        $course = Course::factory()->for($admin, 'admin')->create(['title' => 'Kursus Siap Kerja']);

        $this->actingAs($admin)->post(route('admin.materials.store'), [
            'course_id' => $course->id,
            'duration' => '9:45',
            'title' => 'Materi Video Pembuatan CV',
            'description' => 'Panduan menyusun CV profesional untuk fresh graduate.',
            'video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'is_published' => '1',
        ])->assertRedirect(route('admin.materials.index'));

        $material = LearningMaterial::firstOrFail();

        $this->actingAs($admin)
            ->get(route('admin.materials.index'))
            ->assertOk()
            ->assertSee('Materi Video Pembuatan CV')
            ->assertSee('Kursus Siap Kerja')
            ->assertSee('Admin Aqeel')
            ->assertSee('Dipublikasikan');

        $this->actingAs($admin)
            ->get(route('admin.materials.show', $material))
            ->assertOk()
            ->assertSee('Materi Video Pembuatan CV')
            ->assertSee('Panduan menyusun CV profesional untuk fresh graduate.')
            ->assertSee('https://www.youtube.com/embed/dQw4w9WgXcQ');
    }

    public function test_admin_can_search_materials_by_title(): void
    {
        $admin = User::factory()->admin()->create();

        LearningMaterial::factory()->for($admin, 'admin')->create(['title' => 'Belajar Microsoft Excel']);
        LearningMaterial::factory()->for($admin, 'admin')->create(['title' => 'Teknik Wawancara Kerja']);

        $this->actingAs($admin)
            ->get(route('admin.materials.index', ['search' => 'Excel']))
            ->assertOk()
            ->assertSee('Belajar Microsoft Excel')
            ->assertDontSee('Teknik Wawancara Kerja');
    }

    public function test_regular_user_and_guest_can_read_published_materials_created_by_admin(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Mentor Karir']);
        $user = User::factory()->create();
        $course = Course::factory()->for($admin, 'admin')->create(['title' => 'Kursus Wawancara Kerja']);

        $published = LearningMaterial::factory()->forCourse($course, 1)->create([
            'title' => 'Strategi Lolos Interview HRD',
            'description' => 'Tips dan trik menjawab pertanyaan interview HRD.',
            'video_url' => 'https://youtu.be/dQw4w9WgXcQ',
            'is_published' => true,
        ]);

        $unpublished = LearningMaterial::factory()->forCourse($course, 2)->unpublished()->create([
            'title' => 'Materi Draf Rahasia',
        ]);

        Quiz::factory()->create([
            'material_id' => $published->id,
            'created_by' => $admin->id,
            'title' => 'Kuis Interview HRD',
        ]);

        // Sprint 2: /e-learning menampilkan daftar kursus; video dibuka lewat halaman kursus.
        $this->get(route('materials.index'))
            ->assertOk()
            ->assertSee('Kursus Wawancara Kerja')
            ->assertSee('1 video')
            ->assertSee('Lihat Kursus');

        // Guest dapat melihat video published di halaman kursus, draf tidak tampil
        $this->get(route('courses.show', $course))
            ->assertOk()
            ->assertSee('Strategi Lolos Interview HRD')
            ->assertDontSee('Materi Draf Rahasia');

        // User biasa dapat mencari kursus
        $this->actingAs($user)
            ->get(route('materials.index', ['search' => 'Wawancara']))
            ->assertOk()
            ->assertSee('Kursus Wawancara Kerja');

        // User biasa dapat melihat halaman detail materi beserta video embed & tombol Mulai Kuis
        $this->actingAs($user)
            ->get(route('materials.show', $published))
            ->assertOk()
            ->assertSee('Strategi Lolos Interview HRD')
            ->assertSee('Tips dan trik menjawab pertanyaan interview HRD.')
            ->assertSee('https://www.youtube.com/embed/dQw4w9WgXcQ')
            ->assertSee('Mulai Kuis');

        // Materi yang belum dipublikasikan (draf) tidak bisa diakses user biasa (404)
        $this->actingAs($user)
            ->get(route('materials.show', $unpublished))
            ->assertNotFound();
    }
}
