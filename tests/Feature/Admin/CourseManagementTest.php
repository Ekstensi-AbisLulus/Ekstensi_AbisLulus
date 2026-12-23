<?php

namespace Tests\Feature\Admin;

use App\Models\Course;
use App\Models\LearningMaterial;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Manajemen Kursus (/admin/courses): CRUD, otorisasi, dan aturan hapus.
 */
class CourseManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_guest_and_regular_user_cannot_access_course_management(): void
    {
        $this->get(route('admin.courses.index'))->assertRedirect('/login');

        $user = User::factory()->create();

        $this->actingAs($user)->get(route('admin.courses.index'))->assertForbidden();
        $this->actingAs($user)->post(route('admin.courses.store'), ['title' => 'X', 'description' => 'Y'])->assertForbidden();
    }

    public function test_sidebar_shows_course_management_menu(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('admin.courses.index'))
            ->assertOk()
            ->assertSee('Manajemen Kursus')
            ->assertSee(route('admin.courses.index'), false);
    }

    public function test_admin_can_create_course_with_uploaded_thumbnail(): void
    {
        Storage::fake('public');

        $admin = User::factory()->admin()->create();
        $pngBytes = (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

        $this->actingAs($admin)
            ->get(route('admin.courses.create'))
            ->assertOk()
            ->assertSee('Tambah Kursus Baru');

        $this->actingAs($admin)
            ->post(route('admin.courses.store'), [
                'title' => 'Siap Kerja: CV & Wawancara',
                'description' => 'Kelas persiapan kerja.',
                'thumbnail' => UploadedFile::fake()->createWithContent('kursus.png', $pngBytes),
                'is_published' => '0',
            ])
            ->assertRedirect(route('admin.courses.index'))
            ->assertSessionHas('success', 'Kursus berhasil ditambahkan.');

        $course = Course::firstOrFail();

        $this->assertSame($admin->id, $course->admin_id);
        $this->assertSame('siap-kerja-cv-wawancara', $course->slug);
        $this->assertFalse($course->is_published);
        Storage::disk('public')->assertExists($course->thumbnail_url);
    }

    public function test_store_course_validation_errors(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->from(route('admin.courses.create'))
            ->post(route('admin.courses.store'), [
                'title' => '',
                'description' => '',
                'thumbnail_url' => 'bukan-url',
            ])
            ->assertRedirect(route('admin.courses.create'))
            ->assertSessionHasErrors([
                'title' => 'Judul kursus wajib diisi.',
                'description' => 'Deskripsi kursus wajib diisi.',
                'thumbnail_url' => 'URL thumbnail harus berupa URL yang valid (http/https).',
            ]);

        $this->assertDatabaseCount('courses', 0);
    }

    public function test_admin_index_lists_only_own_courses_while_super_admin_sees_all(): void
    {
        $admin = User::factory()->admin()->create();
        $otherAdmin = User::factory()->admin()->create();
        $superAdmin = User::factory()->superAdmin()->create();

        Course::factory()->for($admin, 'admin')->create(['title' => 'Kursus Milikku']);
        Course::factory()->for($otherAdmin, 'admin')->create(['title' => 'Kursus Admin Lain']);

        $this->actingAs($admin)
            ->get(route('admin.courses.index'))
            ->assertOk()
            ->assertSee('Kursus Milikku')
            ->assertDontSee('Kursus Admin Lain');

        $this->actingAs($superAdmin)
            ->get(route('admin.courses.index'))
            ->assertOk()
            ->assertSee('Kursus Milikku')
            ->assertSee('Kursus Admin Lain');
    }

    public function test_admin_can_update_own_course_and_slug_stays_stable(): void
    {
        $admin = User::factory()->admin()->create();
        $course = Course::factory()->for($admin, 'admin')->create(['title' => 'Judul Lama']);
        $slug = $course->slug;

        $this->actingAs($admin)
            ->get(route('admin.courses.edit', $course))
            ->assertOk()
            ->assertSee('Judul Lama');

        $this->actingAs($admin)
            ->put(route('admin.courses.update', $course), [
                'title' => 'Judul Baru',
                'description' => 'Deskripsi baru.',
                'is_published' => '0',
            ])
            ->assertRedirect(route('admin.courses.index'))
            ->assertSessionHas('success', 'Kursus berhasil diperbarui.');

        $course->refresh();
        $this->assertSame('Judul Baru', $course->title);
        $this->assertFalse($course->is_published);
        $this->assertSame($slug, $course->slug);
    }

    public function test_other_admin_and_super_admin_cannot_manage_course(): void
    {
        $owner = User::factory()->admin()->create();
        $otherAdmin = User::factory()->admin()->create();
        $superAdmin = User::factory()->superAdmin()->create();
        $course = Course::factory()->for($owner, 'admin')->create();

        $this->actingAs($otherAdmin)->get(route('admin.courses.show', $course))->assertForbidden();
        $this->actingAs($otherAdmin)->get(route('admin.courses.edit', $course))->assertForbidden();
        $this->actingAs($otherAdmin)
            ->put(route('admin.courses.update', $course), ['title' => 'Dibajak', 'description' => 'X'])
            ->assertForbidden();
        $this->actingAs($otherAdmin)->delete(route('admin.courses.destroy', $course))->assertForbidden();
        $this->assertNotSoftDeleted($course);

        // Super Admin hanya dapat melihat (view-only).
        $this->actingAs($superAdmin)->get(route('admin.courses.show', $course))->assertOk();
        $this->actingAs($superAdmin)->get(route('admin.courses.edit', $course))->assertForbidden();
        $this->actingAs($superAdmin)
            ->put(route('admin.courses.update', $course), ['title' => 'Diubah Super Admin', 'description' => 'X', 'is_published' => '1'])
            ->assertForbidden();
        $this->assertNotSame('Diubah Super Admin', $course->fresh()->title);

        $this->actingAs($superAdmin)->delete(route('admin.courses.destroy', $course))->assertForbidden();
        $this->assertNotSoftDeleted($course);
    }

    public function test_course_with_active_materials_cannot_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $course = Course::factory()->for($admin, 'admin')->create(['title' => 'Kursus Berisi']);
        $material = LearningMaterial::factory()->forCourse($course, 1)->create();

        $this->actingAs($admin)
            ->get(route('admin.courses.index'))
            ->assertOk()
            ->assertSee('Kursus ini masih memiliki 1 materi aktif.');

        $this->actingAs($admin)
            ->from(route('admin.courses.index'))
            ->delete(route('admin.courses.destroy', $course))
            ->assertRedirect(route('admin.courses.index'))
            ->assertSessionHas('error', 'Kursus tidak dapat dihapus karena masih memiliki 1 materi aktif. Pindahkan atau hapus materinya terlebih dahulu.');

        $this->assertNotSoftDeleted($course);

        // Setelah materinya dihapus (soft delete), kursus boleh dihapus.
        $material->delete();

        $this->actingAs($admin)
            ->delete(route('admin.courses.destroy', $course))
            ->assertRedirect(route('admin.courses.index'))
            ->assertSessionHas('success', 'Kursus berhasil dihapus.');

        $this->assertSoftDeleted($course);
    }

    public function test_course_detail_lists_materials_in_order(): void
    {
        $admin = User::factory()->admin()->create();
        $course = Course::factory()->for($admin, 'admin')->create();
        LearningMaterial::factory()->forCourse($course, 2)->create(['title' => 'Video Kedua', 'duration_seconds' => 125]);
        LearningMaterial::factory()->forCourse($course, 1)->create(['title' => 'Video Pertama']);

        $this->actingAs($admin)
            ->get(route('admin.courses.show', $course))
            ->assertOk()
            ->assertSeeInOrder(['Video Pertama', 'Video Kedua'])
            ->assertSee('2:05');
    }
}
