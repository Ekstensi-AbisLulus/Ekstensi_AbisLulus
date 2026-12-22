<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\RegistrationState;
use App\Enums\UserStatus;
use App\Models\Article;
use App\Models\CareerEvent;
use App\Models\Course;
use App\Models\EventRegistration;
use App\Models\LearningMaterial;
use App\Models\MaterialProgress;
use App\Models\Quiz;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoShowcaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Seeder demo: setiap fitur punya data yang memperlihatkan berbagai keadaannya.
 */
class DemoShowcaseSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    private function seedDemo(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DemoShowcaseSeeder::class);
    }

    private function user(string $key): User
    {
        return User::query()->where('email', $key.'@abislulus.test')->firstOrFail();
    }

    public function test_seeder_is_idempotent(): void
    {
        $this->seedDemo();

        $counts = fn () => [
            User::count(), Course::count(), LearningMaterial::withTrashed()->count(), Quiz::withTrashed()->count(),
            QuizAttempt::count(), QuizAnswer::count(), CareerEvent::count(), EventRegistration::count(),
            MaterialProgress::count(), Article::count(),
        ];
        $before = $counts();

        $this->seed(DemoShowcaseSeeder::class);

        $this->assertSame($before, $counts());
    }

    public function test_accounts_and_communities(): void
    {
        $this->seedDemo();

        $this->assertSame(UserStatus::Inactive, $this->user('admin4')->status);
        $this->assertTrue($this->user('admin3')->isCommunity());
        $this->assertNull($this->user('user9')->profile->phone);

        $this->get(route('communities.index'))
            ->assertOk()
            ->assertSee('Komunitas UI/UX Bandung')
            ->assertDontSee('Organisasi Karier Nusantara');

        $this->actingAs($this->user('user9'))
            ->get(route('profile.edit'))
            ->assertSee('Lengkapi profilmu untuk pengalaman yang lebih baik');
    }

    public function test_quiz_attempts_have_answers_and_correct_scores(): void
    {
        $this->seedDemo();

        $quiz = Quiz::query()->where('title', 'Kuis: Membuat CV yang Menarik')->firstOrFail();
        $attempts = $quiz->attempts()->withCount('answers')->get()->filter(fn ($attempt) => $attempt->answers_count > 0);

        $this->assertGreaterThanOrEqual(10, $attempts->count());
        $this->assertGreaterThanOrEqual(8, $attempts->pluck('user_id')->unique()->count());

        foreach ($attempts as $attempt) {
            $this->assertSame(5, $attempt->answers_count);
            $this->assertSame($attempt->correct_count, $attempt->answers()->where('is_correct', true)->count());
            $this->assertEquals(round($attempt->correct_count / 5 * 100, 2), (float) $attempt->score);
        }

        $this->assertSame(3, $quiz->attempts()->where('user_id', $this->user('user3')->id)->count());
    }

    public function test_deleted_quiz_keeps_attempts_and_new_quiz_exists(): void
    {
        $this->seedDemo();

        $old = Quiz::onlyTrashed()->where('title', 'Kuis Excel Dasar (Versi Lama)')->firstOrFail();
        $this->assertSame(2, $old->attempts()->count());
        $this->assertSame($old->material_id, Quiz::query()->where('title', 'Kuis: Dasar Microsoft Excel')->value('material_id'));

        $this->actingAs($this->user('user1'))
            ->get(route('profile.history.elearning'))
            ->assertOk()
            ->assertSee('dusk="deleted-badge"', false);
    }

    public function test_quiz_is_locked_for_user_without_progress(): void
    {
        $this->seedDemo();

        $material = LearningMaterial::query()->where('title', 'Cara Membuat CV yang Dilirik HRD')->firstOrFail();

        $this->actingAs($this->user('user9'))
            ->get(route('materials.show', $material))
            ->assertSee('Selesaikan video untuk membuka kuis.');

        $this->actingAs($this->user('user1'))
            ->get(route('materials.show', $material))
            ->assertDontSee('Selesaikan video untuk membuka kuis.');
    }

    public function test_course_states(): void
    {
        $this->seedDemo();

        $this->get(route('courses.show', Course::query()->where('title', 'Persiapan Psikotes Kerja')->firstOrFail()))
            ->assertNotFound();

        $this->get(route('courses.show', Course::query()->where('title', 'Karier Digital Kreatif')->firstOrFail()))
            ->assertOk()
            ->assertSee('Dasar UI/UX untuk Pemula')
            ->assertDontSee('Presentasi Karya di Depan Rekruter');

        $this->actingAs($this->user('user1'))
            ->get(route('courses.show', Course::query()->where('title', 'Siap Kerja: CV & Wawancara')->firstOrFail()))
            ->assertSee('dusk="course-done-badge"', false);
    }

    public function test_event_states_and_attendance(): void
    {
        $this->seedDemo();

        $event = fn (string $title) => CareerEvent::query()->where('title', $title)->firstOrFail();
        $user9 = $this->user('user9');

        $this->assertSame(RegistrationState::Started, $event('Live Q&A: Tanya Jawab Bersama HRD')->registrationState($user9));
        $this->assertSame(RegistrationState::Full, $event('Bootcamp Mini: Excel untuk Admin Kantor')->registrationState($user9));
        $this->assertSame(RegistrationState::Closed, $event('Webinar: Tips Lolos Seleksi Magang')->registrationState($user9));

        $statuses = $event('Kelas Karier: Membaca Peluang Kerja Digital')->registrations()->with('event')->get()
            ->map(fn (EventRegistration $registration) => $registration->attendanceStatus())
            ->unique()
            ->values();

        foreach ([AttendanceStatus::Full, AttendanceStatus::Partial, AttendanceStatus::Absent, AttendanceStatus::Cancelled] as $status) {
            $this->assertTrue($statuses->contains($status), $status->value.' harus ada');
        }
    }

    public function test_admin_pages_render_with_demo_data(): void
    {
        $this->seedDemo();

        $admin = $this->user('admin1');
        $quiz = Quiz::query()->where('title', 'Kuis: Membuat CV yang Menarik')->firstOrFail();
        $attempt = $quiz->attempts()->has('answers')->firstOrFail();
        $event = CareerEvent::query()->where('title', 'Kelas Karier: Membaca Peluang Kerja Digital')->firstOrFail();

        $this->actingAs($admin)->get(route('admin.quizzes.show', $quiz))->assertOk()->assertSee('Agus Firmansyah');
        $this->actingAs($admin)->get(route('admin.quizzes.attempts.show', [$quiz, $attempt]))->assertOk();
        $this->actingAs($admin)->get(route('admin.events.participants', $event))->assertOk()->assertSee('Agus Firmansyah');
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();
        $this->actingAs($this->user('superadmin'))->get(route('super-admin.dashboard'))->assertOk();
    }

    public function test_articles_have_second_page(): void
    {
        $this->seedDemo();

        $this->get(route('articles.index', ['page' => 2]))
            ->assertOk()
            ->assertSee('dusk="article-card"', false);
    }

    public function test_seeder_stops_safely_without_base_data(): void
    {
        $this->seed(DemoShowcaseSeeder::class);

        $this->assertSame(0, User::count());
    }
}
