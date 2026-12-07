<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\LearningMaterial;
use App\Models\MaterialProgress;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Panel progres & status per video di detail kursus.
 */
class CourseProgressViewTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    /** @var list<LearningMaterial> */
    private array $videos;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        $this->course = Course::factory()->create(['title' => 'Kursus Progres']);
        $this->videos = [
            LearningMaterial::factory()->forCourse($this->course, 1)->create(['title' => 'Video Pertama', 'duration_seconds' => 600]),
            LearningMaterial::factory()->forCourse($this->course, 2)->create(['title' => 'Video Kedua', 'duration_seconds' => 600]),
            LearningMaterial::factory()->forCourse($this->course, 3)->create(['title' => 'Video Ketiga', 'duration_seconds' => 600]),
            LearningMaterial::factory()->forCourse($this->course, 4)->create(['title' => 'Video Keempat', 'duration_seconds' => 600]),
        ];
    }

    private function page(?User $user = null)
    {
        return ($user ? $this->actingAs($user) : $this)->get(route('courses.show', $this->course));
    }

    public function test_user_sees_course_progress_and_video_states(): void
    {
        $user = User::factory()->create();
        MaterialProgress::factory()->completed()->create(['user_id' => $user->id, 'material_id' => $this->videos[0]->id, 'duration_seconds' => 600]);
        MaterialProgress::factory()->create([
            'user_id' => $user->id, 'material_id' => $this->videos[1]->id,
            'max_watched_seconds' => 300, 'duration_seconds' => 600,
        ]);
        // Progres user lain tidak ikut dihitung.
        MaterialProgress::factory()->completed()->create(['material_id' => $this->videos[2]->id]);

        $this->page($user)
            ->assertOk()
            ->assertSee('Progres Kursus')
            ->assertSee('dusk="course-percent">25%</span>', false)
            ->assertSee('1 dari 4 video selesai ditonton')
            ->assertSee('Lanjutkan Belajar')
            ->assertSee(route('materials.show', $this->videos[1]), false)
            ->assertSee('dusk="video-state-done"', false)
            ->assertSee('dusk="video-state-progress"', false)
            ->assertSee('50%')
            ->assertSee('dusk="video-next-badge"', false)
            ->assertDontSee('dusk="course-done-badge"', false);
    }

    public function test_new_user_starts_from_first_video(): void
    {
        $this->page(User::factory()->create())
            ->assertOk()
            ->assertSee('dusk="course-percent">0%</span>', false)
            ->assertSee('0 dari 4 video selesai ditonton')
            ->assertSee('Mulai Belajar')
            ->assertDontSee('Lanjutkan Belajar')
            ->assertDontSee('dusk="video-state-done"', false);
    }

    public function test_completed_course_shows_done_badge(): void
    {
        $user = User::factory()->create();
        foreach ($this->videos as $video) {
            MaterialProgress::factory()->completed()->create(['user_id' => $user->id, 'material_id' => $video->id]);
        }

        $this->page($user)
            ->assertSee('dusk="course-percent">100%</span>', false)
            ->assertSee('dusk="course-done-badge"', false)
            ->assertSee('Tonton Ulang')
            ->assertDontSee('dusk="video-next-badge"', false);
    }

    public function test_guest_and_admin_see_no_personal_progress(): void
    {
        $this->page()
            ->assertOk()
            ->assertSee('Pantau progres belajarmu')
            ->assertSee('dusk="course-login-button"', false)
            ->assertDontSee('Progres Kursus');

        $this->page(User::factory()->admin()->create())
            ->assertOk()
            ->assertSee('Progres belajar dicatat untuk akun peserta.')
            ->assertDontSee('dusk="course-login-button"', false)
            ->assertDontSee('Progres Kursus');
    }

    public function test_quiz_badge_and_count_are_shown(): void
    {
        Quiz::factory()->create(['material_id' => $this->videos[0]->id]);
        Quiz::factory()->create(['material_id' => $this->videos[2]->id])->delete();

        // Kuis yang sudah dihapus tidak dihitung.
        $this->page()
            ->assertSee('1 kuis')
            ->assertDontSee('2 kuis')
            ->assertSee('bi-patch-question me-1', false);
    }

    public function test_query_count_is_constant(): void
    {
        $user = User::factory()->create();
        MaterialProgress::factory()->create(['user_id' => $user->id, 'material_id' => $this->videos[0]->id]);
        $this->page($user);

        DB::enableQueryLog();
        $this->page($user);
        $few = count(DB::getQueryLog());

        foreach ($this->videos as $video) {
            MaterialProgress::query()->updateOrCreate(
                ['user_id' => $user->id, 'material_id' => $video->id],
                ['max_watched_seconds' => 100, 'duration_seconds' => null],
            );
        }

        DB::flushQueryLog();
        $this->page($user);

        $this->assertSame($few, count(DB::getQueryLog()));
    }
}
