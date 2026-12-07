<?php

namespace Tests\Feature;

use App\Enums\EventCategory;
use App\Enums\EventPlatform;
use App\Enums\EventStatus;
use App\Enums\RegistrationStatus;
use App\Models\CareerEvent;
use App\Models\LearningMaterial;
use App\Models\MaterialProgress;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileHistoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_user_only_sees_their_own_learning_and_event_history(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $material = LearningMaterial::factory()->create(['title' => 'Materi Milik User']);
        $quiz = Quiz::factory()->create(['material_id' => $material->id, 'title' => 'Kuis Milik User']);
        MaterialProgress::factory()->create(['user_id' => $user->id, 'material_id' => $material->id]);
        MaterialProgress::factory()->create([
            'user_id' => $otherUser->id,
            'material_id' => LearningMaterial::factory()->create(['title' => 'Materi Orang Lain'])->id,
        ]);
        QuizAttempt::create([
            'user_id' => $user->id,
            'quiz_id' => $quiz->id,
            'score' => 85,
            'correct_count' => 4,
            'incorrect_count' => 1,
            'started_at' => now()->subHour(),
            'completed_at' => now()->subMinutes(30),
        ]);
        QuizAttempt::create([
            'user_id' => $otherUser->id,
            'quiz_id' => $quiz->id,
            'score' => 20,
            'correct_count' => 1,
            'incorrect_count' => 4,
            'started_at' => now()->subHour(),
            'completed_at' => now()->subMinutes(20),
        ]);

        $event = $this->event('Kegiatan User');
        $event->registrations()->create([
            'user_id' => $user->id,
            'status' => RegistrationStatus::Registered,
            'registered_at' => now(),
        ]);
        $otherEvent = $this->event('Kegiatan User Lain');
        $otherEvent->registrations()->create([
            'user_id' => $otherUser->id,
            'status' => RegistrationStatus::Registered,
            'registered_at' => now(),
        ]);

        $this->actingAs($user)->get(route('profile.history.elearning'))
            ->assertOk()
            ->assertSee('Kuis Milik User')
            ->assertSee('class="badge text-bg-success">85</span>', false)
            ->assertDontSee('Materi Orang Lain')
            ->assertDontSee('class="badge text-bg-danger">20</span>', false);
        $this->get(route('profile.history.events'))
            ->assertOk()
            ->assertSee('Kegiatan User')
            ->assertDontSee('Kegiatan User Lain');
    }

    public function test_empty_states_are_shown_on_both_history_pages(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('profile.history.elearning'))
            ->assertOk()
            ->assertSee('bi-journal-x')
            ->assertSee('Belum ada riwayat aktivitas')
            ->assertSee(route('materials.index'));

        $this->get(route('profile.history.events'))
            ->assertOk()
            ->assertSee('bi-calendar2-x')
            ->assertSee('Belum ada riwayat aktivitas')
            ->assertSee(route('events.index'));
    }

    public function test_cancelled_event_registration_does_not_show_meeting_link(): void
    {
        $user = User::factory()->create();
        $event = $this->event('Kegiatan Dibatalkan');
        $event->registrations()->create([
            'user_id' => $user->id,
            'status' => RegistrationStatus::Cancelled,
            'registered_at' => now(),
        ]);

        $this->actingAs($user)->get(route('profile.history.events'))
            ->assertOk()
            ->assertSee('Kegiatan Dibatalkan')
            ->assertSee('Dibatalkan')
            ->assertDontSee('Buka Link');
    }

    // Halaman kini berbasis material_progress: satu baris per materi, kuis menampilkan nilai TERAKHIR saja.
    public function test_only_latest_completed_score_per_material_is_displayed(): void
    {
        $user = User::factory()->create();
        $material = LearningMaterial::factory()->create(['title' => 'Materi Berulang']);
        $quiz = Quiz::factory()->create(['material_id' => $material->id, 'title' => 'Kuis Berulang']);
        MaterialProgress::factory()->create(['user_id' => $user->id, 'material_id' => $material->id]);
        foreach ([90, 60, 40] as $index => $score) {
            QuizAttempt::create([
                'user_id' => $user->id,
                'quiz_id' => $quiz->id,
                'score' => $score,
                'correct_count' => 3,
                'incorrect_count' => 2,
                'started_at' => now()->subDays(3 - $index),
                'completed_at' => now()->subDays(3 - $index),
            ]);
        }

        $this->actingAs($user)->get(route('profile.history.elearning'))
            ->assertOk()
            ->assertSee('Kuis Berulang')
            ->assertSee('class="badge text-bg-danger">40</span>', false)
            ->assertDontSee('class="badge text-bg-warning">60</span>', false)
            ->assertDontSee('class="badge text-bg-success">90</span>', false);
    }

    public function test_score_badge_colors_follow_thresholds(): void
    {
        $user = User::factory()->create();
        foreach ([['Materi A', 90, 3], ['Materi B', 60, 2], ['Materi C', 40, 1]] as [$title, $score, $hoursAgo]) {
            $material = LearningMaterial::factory()->create(['title' => $title]);
            $quiz = Quiz::factory()->create(['material_id' => $material->id]);
            MaterialProgress::factory()->create([
                'user_id' => $user->id,
                'material_id' => $material->id,
                'last_seen_at' => now()->subHours($hoursAgo),
            ]);
            QuizAttempt::create([
                'user_id' => $user->id,
                'quiz_id' => $quiz->id,
                'score' => $score,
                'correct_count' => 1,
                'incorrect_count' => 1,
                'started_at' => now()->subDay(),
                'completed_at' => now()->subDay(),
            ]);
        }

        // Urut berdasarkan materi yang terakhir dibuka (last_seen_at terbaru di atas).
        $this->actingAs($user)->get(route('profile.history.elearning'))
            ->assertOk()
            ->assertSeeInOrder([
                'class="badge text-bg-danger">40</span>',
                'class="badge text-bg-warning">60</span>',
                'class="badge text-bg-success">90</span>',
            ], false);
    }

    public function test_unfinished_attempts_are_not_displayed(): void
    {
        $user = User::factory()->create();
        $material = LearningMaterial::factory()->create(['title' => 'Materi Wawancara Kerja']);
        $quiz = Quiz::factory()->create(['material_id' => $material->id, 'title' => 'Kuis Belum Selesai']);
        MaterialProgress::factory()->create(['user_id' => $user->id, 'material_id' => $material->id]);
        QuizAttempt::create([
            'user_id' => $user->id,
            'quiz_id' => $quiz->id,
            'score' => 0,
            'correct_count' => 0,
            'incorrect_count' => 0,
            'started_at' => now(),
            'completed_at' => null,
        ]);

        $this->actingAs($user)->get(route('profile.history.elearning'))
            ->assertOk()
            ->assertSee('Materi Wawancara Kerja')
            ->assertDontSee('Kuis Belum Selesai')
            ->assertSee('Belum dikerjakan')
            ->assertDontSee('dusk="score-badge"', false);
    }

    public function test_learning_history_can_be_searched_by_quiz_or_material_title(): void
    {
        $user = User::factory()->create();
        $cv = LearningMaterial::factory()->create(['title' => 'Membuat CV Menarik']);
        $interview = LearningMaterial::factory()->create(['title' => 'Persiapan Wawancara']);
        foreach ([[$cv, 'Kuis Dokumen'], [$interview, 'Kuis Interview']] as [$material, $title]) {
            $quiz = Quiz::factory()->create(['material_id' => $material->id, 'title' => $title]);
            MaterialProgress::factory()->create(['user_id' => $user->id, 'material_id' => $material->id]);
            QuizAttempt::create([
                'user_id' => $user->id,
                'quiz_id' => $quiz->id,
                'score' => 80,
                'correct_count' => 4,
                'incorrect_count' => 1,
                'started_at' => now()->subHour(),
                'completed_at' => now(),
            ]);
        }

        $this->actingAs($user)->get(route('profile.history.elearning', ['q' => 'cv']))
            ->assertOk()
            ->assertSee('Kuis Dokumen')
            ->assertDontSee('Kuis Interview');

        $this->get(route('profile.history.elearning', ['q' => 'interview']))
            ->assertOk()
            ->assertSee('Kuis Interview')
            ->assertDontSee('Kuis Dokumen');

        $this->get(route('profile.history.elearning', ['q' => 'tidak-ada']))
            ->assertOk()
            ->assertSee('Tidak ada materi, kursus, atau kuis dengan judul');
    }

    public function test_event_history_can_be_searched_by_title(): void
    {
        $user = User::factory()->create();
        foreach (['Webinar BUMN', 'Workshop Excel'] as $title) {
            $this->event($title)->registrations()->create([
                'user_id' => $user->id,
                'status' => RegistrationStatus::Registered,
                'registered_at' => now(),
            ]);
        }

        $this->actingAs($user)->get(route('profile.history.events', ['q' => 'bumn']))
            ->assertOk()
            ->assertSee('Webinar BUMN')
            ->assertDontSee('Workshop Excel');

        $this->get(route('profile.history.events', ['q' => '%']))
            ->assertOk()
            ->assertSee('Tidak ada kegiatan dengan judul');
    }

    public function test_both_history_routes_require_user_role(): void
    {
        foreach ([
            [User::factory()->admin()->create(), 403],
            [User::factory()->superAdmin()->create(), 403],
        ] as [$staff, $status]) {
            $this->actingAs($staff)->get(route('profile.history.elearning'))->assertStatus($status);
            $this->get(route('profile.history.events'))->assertStatus($status);
        }

        auth()->logout();
        $this->get(route('profile.history.elearning'))->assertRedirect(route('login'));
        $this->get(route('profile.history.events'))->assertRedirect(route('login'));
    }

    public function test_both_history_routes_are_accessible_to_users_and_highlight_current_menu(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('profile.history.elearning'))
            ->assertOk()
            ->assertSee('Aktivitas E-Learning')
            ->assertSee('class="nav-link active" href="'.route('profile.history.elearning').'"', false);
        $this->get(route('profile.history.events'))
            ->assertOk()
            ->assertSee('Aktivitas Kegiatan')
            ->assertSee('class="nav-link active" href="'.route('profile.history.events').'"', false);
    }

    private function event(string $title): CareerEvent
    {
        return CareerEvent::factory()->create([
            'title' => $title,
            'start_at' => now()->addDays(3),
            'end_at' => now()->addDays(3)->addHours(2),
            'status' => EventStatus::Published,
            'category' => EventCategory::Hardskill,
            'platform' => EventPlatform::Zoom,
        ]);
    }
}
