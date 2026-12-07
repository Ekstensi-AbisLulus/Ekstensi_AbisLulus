<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\LearningMaterial;
use App\Models\LearningReview;
use App\Models\MaterialProgress;
use App\Models\User;
use Database\Seeders\PopularMaterialSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Section "Materi Populer" di landing: materi yang paling banyak dibuka pengguna.
 */
class LandingPopularMaterialTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    private function material(string $title, int $learners, array $attributes = []): LearningMaterial
    {
        $material = LearningMaterial::factory()->create(['title' => $title] + $attributes);

        if ($learners > 0) {
            MaterialProgress::factory()->count($learners)->create(['material_id' => $material->id]);
        }

        return $material;
    }

    public function test_popular_materials_are_ordered_by_learner_count(): void
    {
        $this->material('Materi Dua Pemilih', 2);
        $this->material('Materi Empat Pemilih', 4);
        $this->material('Materi Satu Pemilih', 1);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Materi Populer')
            ->assertSeeInOrder(['Materi Empat Pemilih', 'Materi Dua Pemilih', 'Materi Satu Pemilih'])
            ->assertSee('4 pengguna belajar')
            ->assertSee('#1')
            ->assertDontSee('dusk="popular-empty"', false);
    }

    public function test_at_most_six_materials_are_shown(): void
    {
        foreach (range(1, 7) as $i) {
            $this->material('Materi Urut '.$i, 8 - $i);
        }

        $response = $this->get(route('home'))->assertOk();

        $this->assertSame(6, substr_count($response->getContent(), 'dusk="popular-material-card"'));
        $response->assertSee('Materi Urut 6')->assertDontSee('Materi Urut 7');
    }

    public function test_hidden_and_unpicked_materials_are_excluded(): void
    {
        $this->material('Materi Publik Ramai', 1);
        $this->material('Materi Draf Populer', 3, ['is_published' => false]);
        $this->material('Materi Belum Dipilih', 0);
        $this->material('Materi Terhapus Populer', 3)->delete();

        $draftCourse = Course::factory()->unpublished()->create();
        $this->material('Materi Kursus Draf', 3, ['course_id' => $draftCourse->id]);

        $deletedCourse = Course::factory()->create();
        $this->material('Materi Kursus Terhapus', 3, ['course_id' => $deletedCourse->id]);
        $deletedCourse->delete();

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Materi Publik Ramai')
            ->assertDontSee('Materi Draf Populer')
            ->assertDontSee('Materi Belum Dipilih')
            ->assertDontSee('Materi Terhapus Populer')
            ->assertDontSee('Materi Kursus Draf')
            ->assertDontSee('Materi Kursus Terhapus');
    }

    public function test_tie_is_broken_by_average_rating(): void
    {
        $low = $this->material('Materi Rating Rendah', 2);
        $high = $this->material('Materi Rating Tinggi', 2);

        LearningReview::factory()->create(['material_id' => $low->id, 'rating' => 2]);
        LearningReview::factory()->create(['material_id' => $high->id, 'rating' => 5]);

        $this->get(route('home'))
            ->assertSeeInOrder(['Materi Rating Tinggi', 'Materi Rating Rendah'])
            ->assertSee('5.0');
    }

    public function test_empty_state_is_shown_without_data(): void
    {
        LearningMaterial::factory()->create(['title' => 'Materi Sepi']);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('dusk="popular-empty"', false)
            ->assertSee('Belum ada materi populer.')
            ->assertDontSee('Materi Sepi');
    }

    public function test_query_count_does_not_grow_with_materials(): void
    {
        // Materi berkursus + ulasan agar eager load course & reviews sudah ikut terhitung.
        $first = $this->material('Materi A', 1, ['course_id' => Course::factory()->create()->id]);
        LearningReview::factory()->create(['material_id' => $first->id]);
        $this->get(route('home'));

        DB::enableQueryLog();
        $this->get(route('home'));
        $few = count(DB::getQueryLog());

        foreach (range(1, 5) as $i) {
            $course = Course::factory()->create();
            $material = $this->material('Materi Tambahan '.$i, 2, ['course_id' => $course->id]);
            LearningReview::factory()->create(['material_id' => $material->id]);
        }

        DB::flushQueryLog();
        $this->get(route('home'));
        $many = count(DB::getQueryLog());

        $this->assertSame($few, $many);
    }

    public function test_seeder_creates_ranked_demo_data_and_is_idempotent(): void
    {
        User::factory()->count(5)->create();
        $materials = LearningMaterial::factory()->count(7)->create();

        $this->seed(PopularMaterialSeeder::class);
        $this->seed(PopularMaterialSeeder::class);

        $this->assertSame(21, MaterialProgress::count());
        $this->assertSame(5, $materials[0]->progress()->count());
        $this->assertSame(1, $materials[6]->progress()->count());

        $this->get(route('home'))
            ->assertSee('5 pengguna belajar')
            ->assertSeeInOrder([$materials[0]->title, $materials[1]->title]);
    }
}
