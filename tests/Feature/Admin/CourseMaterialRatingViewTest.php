<?php

namespace Tests\Feature\Admin;

use App\Models\Course;
use App\Models\LearningMaterial;
use App\Models\LearningReview;
use App\Models\RatingQuestion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Poin 5: Admin dapat melihat rating rekomendasi pada setiap video/materi
 * di halaman Manajemen Kursus (/admin/courses/{course}) dan Detail Materi Admin.
 */
class CourseMaterialRatingViewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_admin_can_view_recommendation_ratings_for_each_material_in_course_management(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Admin Pemilik']);
        $course = Course::factory()->for($admin, 'admin')->create(['title' => 'Kursus Karier']);
        $ratedVideo = LearningMaterial::factory()->forCourse($course, 1)->create(['title' => 'Video CV Menarik']);
        $unratedVideo = LearningMaterial::factory()->forCourse($course, 2)->create(['title' => 'Video Wawancara']);

        $question = RatingQuestion::activeConfig();
        $optFive = $question->options->firstWhere('score', 5);
        $optFour = $question->options->firstWhere('score', 4);

        $userA = User::factory()->create(['name' => 'Siti Pelajar']);
        $userB = User::factory()->create(['name' => 'Budi Santoso']);

        LearningReview::create([
            'user_id' => $userA->id,
            'material_id' => $ratedVideo->id,
            'rating' => $optFive->score,
            'rating_option_id' => $optFive->id,
        ]);

        LearningReview::create([
            'user_id' => $userB->id,
            'material_id' => $ratedVideo->id,
            'rating' => $optFour->score,
            'rating_option_id' => $optFour->id,
        ]);

        // Di halaman detail kursus (Manajemen Kursus), setiap video menampilkan ringkasan & rincian ratingnya
        $this->actingAs($admin)
            ->get(route('admin.courses.show', $course))
            ->assertOk()
            ->assertSee('Ringkasan Rating Kursus')
            ->assertSee('Video CV Menarik')
            ->assertSee('4.5 / 5.0')
            ->assertSee('1 Sangat Merekomendasikan')
            ->assertSee('(2 rating)')
            ->assertSee('dusk="course-material-rating-detail-'.$ratedVideo->id.'"', false)
            ->assertSee('Siti Pelajar')
            ->assertSee('Budi Santoso')
            ->assertSee('5 · Sangat Merekomendasikan')
            ->assertSee('4 · Merekomendasikan')
            ->assertSee('Video Wawancara')
            ->assertSee('Belum ada rating');

        // Di halaman detail materi admin juga menampilkan distribusi & daftar pemberi rating
        $this->actingAs($admin)
            ->get(route('admin.materials.show', $ratedVideo))
            ->assertOk()
            ->assertSee('dusk="admin-material-ratings"', false)
            ->assertSee('Rating Rekomendasi Pengguna')
            ->assertSee('1 Sangat Merekomendasikan')
            ->assertSee('Siti Pelajar')
            ->assertSee('Budi Santoso');
    }

    public function test_super_admin_can_view_any_course_ratings_while_other_admin_and_user_are_forbidden(): void
    {
        $owner = User::factory()->admin()->create();
        $otherAdmin = User::factory()->admin()->create();
        $superAdmin = User::factory()->superAdmin()->create();
        $regularUser = User::factory()->create();

        $course = Course::factory()->for($owner, 'admin')->create(['title' => 'Kursus Khusus']);
        $video = LearningMaterial::factory()->forCourse($course, 1)->create(['title' => 'Video Khusus']);
        $optFive = RatingQuestion::activeConfig()->options->firstWhere('score', 5);

        LearningReview::create([
            'user_id' => $regularUser->id,
            'material_id' => $video->id,
            'rating' => $optFive->score,
            'rating_option_id' => $optFive->id,
        ]);

        $this->actingAs($superAdmin)
            ->get(route('admin.courses.show', $course))
            ->assertOk()
            ->assertSee('1 Sangat Merekomendasikan')
            ->assertSee($regularUser->name);

        $this->actingAs($otherAdmin)
            ->get(route('admin.courses.show', $course))
            ->assertForbidden();

        $this->actingAs($regularUser)
            ->get(route('admin.courses.show', $course))
            ->assertForbidden();
    }

    public function test_course_show_queries_stay_constant_as_videos_and_ratings_grow(): void
    {
        $admin = User::factory()->admin()->create();
        $course = Course::factory()->for($admin, 'admin')->create();
        $optFive = RatingQuestion::activeConfig()->options->firstWhere('score', 5);

        $addVideoWithRatings = function (int $order) use ($course, $optFive): void {
            $material = LearningMaterial::factory()->forCourse($course, $order)->create();
            foreach (range(1, 2) as $unused) {
                LearningReview::create([
                    'user_id' => User::factory()->create()->id,
                    'material_id' => $material->id,
                    'rating' => $optFive->score,
                    'rating_option_id' => $optFive->id,
                ]);
            }
        };

        $addVideoWithRatings(1);
        $this->actingAs($admin)->get(route('admin.courses.show', $course))->assertOk();

        DB::enableQueryLog();
        $this->actingAs($admin)->get(route('admin.courses.show', $course))->assertOk();
        $few = count(DB::getQueryLog());

        foreach (range(2, 6) as $order) {
            $addVideoWithRatings($order);
        }

        DB::flushQueryLog();
        $this->actingAs($admin)->get(route('admin.courses.show', $course))->assertOk();
        $many = count(DB::getQueryLog());

        $this->assertSame($few, $many);
    }
}
