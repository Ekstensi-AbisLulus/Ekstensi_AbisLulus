<?php

namespace Tests\Feature\Admin;

use App\Models\Course;
use App\Models\LearningMaterial;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Form materi: kursus wajib, urutan, durasi (menit:detik), serta kolom & filter kursus.
 */
class MaterialCourseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Course $course, array $overrides = []): array
    {
        return array_merge([
            'course_id' => $course->id,
            'duration' => '12:30',
            'title' => 'Materi Baru',
            'description' => 'Deskripsi materi.',
            'video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'is_published' => '1',
        ], $overrides);
    }

    public function test_admin_without_course_sees_create_course_prompt(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('admin.materials.create'))
            ->assertOk()
            ->assertSee('Buat kursus dulu.')
            ->assertSee(route('admin.courses.create'), false);
    }

    public function test_create_form_only_lists_own_courses_for_admin(): void
    {
        $admin = User::factory()->admin()->create();
        Course::factory()->for($admin, 'admin')->create(['title' => 'Kursus Milikku']);
        Course::factory()->for(User::factory()->admin(), 'admin')->unpublished()->create(['title' => 'Kursus Admin Lain']);

        $this->actingAs($admin)
            ->get(route('admin.materials.create'))
            ->assertOk()
            ->assertSee('Kursus Milikku')
            ->assertDontSee('Kursus Admin Lain')
            ->assertDontSee('Buat kursus dulu.');

        $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('admin.materials.create'))
            ->assertOk()
            ->assertSee('Kursus Milikku')
            ->assertSee('Kursus Admin Lain (Draf)');
    }

    public function test_course_is_required_when_creating_material(): void
    {
        $admin = User::factory()->admin()->create();
        $course = Course::factory()->for($admin, 'admin')->create();

        $this->actingAs($admin)
            ->from(route('admin.materials.create'))
            ->post(route('admin.materials.store'), $this->payload($course, ['course_id' => '']))
            ->assertRedirect(route('admin.materials.create'))
            ->assertSessionHasErrors(['course_id' => 'Kursus wajib dipilih.']);

        $this->assertDatabaseCount('learning_materials', 0);
    }

    public function test_admin_cannot_put_material_into_another_admins_or_deleted_course(): void
    {
        $admin = User::factory()->admin()->create();
        $otherCourse = Course::factory()->create();
        $deletedCourse = Course::factory()->for($admin, 'admin')->create();
        $deletedCourse->delete();

        foreach ([$otherCourse, $deletedCourse] as $course) {
            $this->actingAs($admin)
                ->post(route('admin.materials.store'), $this->payload($course))
                ->assertSessionHasErrors(['course_id' => 'Kursus tidak valid.']);
        }

        $this->assertDatabaseCount('learning_materials', 0);
    }

    public function test_super_admin_can_put_material_into_any_course(): void
    {
        $course = Course::factory()->create();
        $superAdmin = User::factory()->superAdmin()->create();

        $this->actingAs($superAdmin)
            ->post(route('admin.materials.store'), $this->payload($course))
            ->assertRedirect(route('admin.materials.index'));

        $this->assertDatabaseHas('learning_materials', ['course_id' => $course->id, 'admin_id' => $superAdmin->id]);
    }

    public function test_duration_is_converted_and_empty_sort_order_goes_last(): void
    {
        $admin = User::factory()->admin()->create();
        $course = Course::factory()->for($admin, 'admin')->create();
        LearningMaterial::factory()->forCourse($course, 4)->create();

        $this->actingAs($admin)
            ->post(route('admin.materials.store'), $this->payload($course, ['title' => 'Video Akhir', 'duration' => '12:30', 'sort_order' => '']))
            ->assertRedirect(route('admin.materials.index'));

        $this->actingAs($admin)
            ->post(route('admin.materials.store'), $this->payload($course, ['title' => 'Video Pertama', 'duration' => '0:45', 'sort_order' => '1']))
            ->assertRedirect(route('admin.materials.index'));

        $this->assertDatabaseHas('learning_materials', ['title' => 'Video Akhir', 'sort_order' => 5, 'duration_seconds' => 750]);
        $this->assertDatabaseHas('learning_materials', ['title' => 'Video Pertama', 'sort_order' => 1, 'duration_seconds' => 45]);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidDurationProvider(): array
    {
        return [
            'kosong' => ['', 'Durasi video wajib diisi.'],
            'tanpa titik dua' => ['1230', 'Durasi video harus berformat menit:detik, misalnya 12:30.'],
            'detik lebih dari 59' => ['12:75', 'Durasi video harus berformat menit:detik, misalnya 12:30.'],
            'nol' => ['0:00', 'Durasi video minimal 0:01.'],
        ];
    }

    #[DataProvider('invalidDurationProvider')]
    public function test_invalid_duration_is_rejected(string $duration, string $message): void
    {
        $admin = User::factory()->admin()->create();
        $course = Course::factory()->for($admin, 'admin')->create();

        $this->actingAs($admin)
            ->post(route('admin.materials.store'), $this->payload($course, ['duration' => $duration]))
            ->assertSessionHasErrors(['duration' => $message]);
    }

    public function test_course_is_required_when_updating_and_edit_form_shows_existing_values(): void
    {
        $admin = User::factory()->admin()->create();
        $course = Course::factory()->for($admin, 'admin')->create(['title' => 'Kursus Edit']);
        $material = LearningMaterial::factory()->forCourse($course, 3)->create(['duration_seconds' => 754]);

        $this->actingAs($admin)
            ->get(route('admin.materials.edit', $material))
            ->assertOk()
            ->assertSee('value="12:34"', false)
            ->assertSee('value="3"', false)
            ->assertSee('Kursus Edit');

        $this->actingAs($admin)
            ->put(route('admin.materials.update', $material), $this->payload($course, ['course_id' => '']))
            ->assertSessionHasErrors(['course_id' => 'Kursus wajib dipilih.']);
    }

    public function test_moving_material_to_another_course_without_order_puts_it_last(): void
    {
        $admin = User::factory()->admin()->create();
        $from = Course::factory()->for($admin, 'admin')->create();
        $to = Course::factory()->for($admin, 'admin')->create();
        LearningMaterial::factory()->forCourse($to, 2)->create();
        $material = LearningMaterial::factory()->forCourse($from, 1)->create();

        $this->actingAs($admin)
            ->put(route('admin.materials.update', $material), $this->payload($to, ['sort_order' => '']))
            ->assertRedirect(route('admin.materials.index'));

        $material->refresh();
        $this->assertSame($to->id, $material->course_id);
        $this->assertSame(3, $material->sort_order);
    }

    public function test_material_index_shows_course_column_and_filters_by_course(): void
    {
        $admin = User::factory()->admin()->create();
        $cv = Course::factory()->for($admin, 'admin')->create(['title' => 'Kursus CV']);
        $excel = Course::factory()->for($admin, 'admin')->create(['title' => 'Kursus Excel']);
        LearningMaterial::factory()->forCourse($cv, 1)->create(['title' => 'Video Menyusun CV']);
        LearningMaterial::factory()->forCourse($excel, 1)->create(['title' => 'Video Rumus VLOOKUP']);

        $this->actingAs($admin)
            ->get(route('admin.materials.index'))
            ->assertOk()
            ->assertSee('Semua Kursus')
            ->assertSee('Video Menyusun CV')
            ->assertSee('Video Rumus VLOOKUP');

        $this->actingAs($admin)
            ->get(route('admin.materials.index', ['course' => $cv->id]))
            ->assertOk()
            ->assertSee('Video Menyusun CV')
            ->assertDontSee('Video Rumus VLOOKUP');
    }
}
