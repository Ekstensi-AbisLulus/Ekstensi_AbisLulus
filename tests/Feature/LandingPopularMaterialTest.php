<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\LearningMaterial;
use App\Models\LearningReview;
use App\Models\MaterialProgress;
use App\Models\RatingOption;
use App\Models\RatingQuestion;
use App\Models\User;
use Database\Seeders\PopularMaterialSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Section video pembelajaran di landing page (PBI-32):
 * diurutkan berdasarkan jumlah "Sangat Merekomendasikan" terbanyak -> rata-rata rating -> terbaru.
 */
class LandingPopularMaterialTest extends TestCase
{
    use RefreshDatabase;

    private RatingQuestion $ratingQuestion;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->ratingQuestion = RatingQuestion::activeConfig();
    }

    private function optionByScore(int $score): RatingOption
    {
        return $this->ratingQuestion->options->firstWhere('score', $score);
    }

    /**
     * @param  list<int>  $scores
     */
    private function materialWithRatings(string $title, array $scores, array $attributes = []): LearningMaterial
    {
        $material = LearningMaterial::factory()->create(['title' => $title] + $attributes);

        foreach ($scores as $score) {
            $option = $this->optionByScore($score);

            LearningReview::create([
                'user_id' => User::factory()->create()->id,
                'material_id' => $material->id,
                'rating' => $option->score,
                'rating_option_id' => $option->id,
            ]);
        }

        return $material;
    }

    public function test_landing_materials_are_ordered_by_top_recommendation_count(): void
    {
        // Materi A: 3 rating skor 4 (0 sangat merekomendasikan)
        $this->materialWithRatings('Materi Banyak Skor Empat', [4, 4, 4]);
        // Materi B: 3 sangat merekomendasikan (posisi #1)
        $this->materialWithRatings('Materi Paling Direkomendasikan', [5, 5, 5]);
        // Materi C: 1 sangat merekomendasikan (posisi #2)
        $this->materialWithRatings('Materi Satu Rekomendasi Tinggi', [5, 3]);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Materi Paling Direkomendasikan')
            ->assertSeeInOrder([
                'Materi Paling Direkomendasikan',
                'Materi Satu Rekomendasi Tinggi',
                'Materi Banyak Skor Empat',
            ])
            ->assertSee('3 sangat merekomendasikan')
            ->assertSee('#1')
            ->assertDontSee('dusk="recommended-empty"', false);
    }

    public function test_at_most_six_materials_are_shown(): void
    {
        foreach (range(1, 7) as $i) {
            $this->materialWithRatings('Materi Urut '.$i, array_fill(0, 8 - $i, 5));
        }

        $response = $this->get(route('home'))->assertOk();

        $this->assertSame(6, substr_count($response->getContent(), 'dusk="recommended-material-card"'));
        $response->assertSee('Materi Urut 6')->assertDontSee('Materi Urut 7');
    }

    public function test_hidden_and_unrated_materials_are_excluded(): void
    {
        $this->materialWithRatings('Materi Publik Direkomendasikan', [5]);
        $this->materialWithRatings('Materi Draf Ramai', [5, 5, 5], ['is_published' => false]);
        LearningMaterial::factory()->create(['title' => 'Materi Belum Ada Rating']);
        $this->materialWithRatings('Materi Terhapus Ramai', [5, 5, 5])->delete();

        $draftCourse = Course::factory()->unpublished()->create();
        $this->materialWithRatings('Materi Kursus Draf', [5, 5, 5], ['course_id' => $draftCourse->id]);

        $deletedCourse = Course::factory()->create();
        $this->materialWithRatings('Materi Kursus Terhapus', [5, 5, 5], ['course_id' => $deletedCourse->id]);
        $deletedCourse->delete();

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Materi Publik Direkomendasikan')
            ->assertDontSee('Materi Draf Ramai')
            ->assertDontSee('Materi Belum Ada Rating')
            ->assertDontSee('Materi Terhapus Ramai')
            ->assertDontSee('Materi Kursus Draf')
            ->assertDontSee('Materi Kursus Terhapus');
    }

    public function test_tie_in_top_recommendations_is_broken_by_average_rating(): void
    {
        // Sama-sama punya 1 "Sangat Merekomendasikan", tapi rata-rata berbeda (3.0 vs 4.5).
        $this->materialWithRatings('Materi Rata Rendah', [5, 1]);
        $this->materialWithRatings('Materi Rata Tinggi', [5, 4]);

        $this->get(route('home'))
            ->assertOk()
            ->assertSeeInOrder(['Materi Rata Tinggi', 'Materi Rata Rendah'])
            ->assertSee('4.5');
    }

    public function test_custom_top_recommendation_option_from_super_admin_controls_landing_order(): void
    {
        // Super Admin menambah opsi skala 6 sebagai rekomendasi tertinggi.
        $this->ratingQuestion->options()->update(['is_top_recommendation' => false]);
        $topSix = $this->ratingQuestion->options()->create([
            'score' => 6,
            'label' => 'Wajib Tonton',
            'is_top_recommendation' => true,
            'sort_order' => 6,
        ]);

        $onlyFives = $this->materialWithRatings('Materi Skor Lima', [5, 5, 5]);
        $hasSix = LearningMaterial::factory()->create(['title' => 'Materi Wajib Tonton']);
        LearningReview::create([
            'user_id' => User::factory()->create()->id,
            'material_id' => $hasSix->id,
            'rating' => $topSix->score,
            'rating_option_id' => $topSix->id,
        ]);

        $this->get(route('home'))
            ->assertOk()
            ->assertSeeInOrder([$hasSix->title, $onlyFives->title])
            ->assertSee('1 wajib tonton');
    }

    public function test_empty_state_is_shown_without_rated_materials(): void
    {
        LearningMaterial::factory()->create(['title' => 'Materi Sepi']);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('dusk="recommended-empty"', false)
            ->assertSee('Belum ada materi yang direkomendasikan.')
            ->assertDontSee('Materi Sepi');
    }

    public function test_query_count_does_not_grow_with_materials(): void
    {
        $this->materialWithRatings('Materi A', [5], ['course_id' => Course::factory()->create()->id]);
        $this->get(route('home'));

        DB::enableQueryLog();
        $this->get(route('home'));
        $few = count(DB::getQueryLog());

        foreach (range(1, 5) as $i) {
            $course = Course::factory()->create();
            $this->materialWithRatings('Materi Tambahan '.$i, [5, 4], ['course_id' => $course->id]);
        }

        DB::flushQueryLog();
        $this->get(route('home'));
        $many = count(DB::getQueryLog());

        $this->assertSame($few, $many);
    }

    public function test_popular_material_seeder_remains_idempotent(): void
    {
        User::factory()->count(5)->create();
        $materials = LearningMaterial::factory()->count(7)->create();

        $this->seed(PopularMaterialSeeder::class);
        $this->seed(PopularMaterialSeeder::class);

        $this->assertSame(21, MaterialProgress::count());
        $this->assertSame(5, $materials[0]->progress()->count());
        $this->assertSame(1, $materials[6]->progress()->count());
    }
}
