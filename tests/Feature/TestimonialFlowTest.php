<?php

namespace Tests\Feature;

use App\Enums\EventStatus;
use App\Enums\RegistrationStatus;
use App\Http\Controllers\MaterialProgressController;
use App\Models\CareerEvent;
use App\Models\LearningMaterial;
use App\Models\MaterialProgress;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\Testimonial;
use App\Models\TestimonialQuestion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TestimonialFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    private function addCompletedVideo(User $user): void
    {
        $material = LearningMaterial::factory()->create(['is_published' => true]);
        MaterialProgress::factory()->completed()->create([
            'user_id' => $user->id,
            'material_id' => $material->id,
        ]);
    }

    private function addCompletedQuiz(User $user): void
    {
        $quiz = Quiz::factory()->create();
        QuizAttempt::create([
            'user_id' => $user->id,
            'quiz_id' => $quiz->id,
            'score' => 85,
            'correct_count' => 4,
            'incorrect_count' => 1,
            'started_at' => now()->subMinutes(5),
            'completed_at' => now(),
        ]);
    }

    private function addAttendedEvent(User $user): void
    {
        $past = now()->subDays(2);
        $event = CareerEvent::factory()->create([
            'status' => EventStatus::Completed,
            'start_at' => $past,
            'end_at' => $past->copy()->addHours(2),
        ]);

        $event->registrations()->create([
            'user_id' => $user->id,
            'status' => RegistrationStatus::Attended,
            'registered_at' => $past->copy()->subDay(),
        ]);
    }

    public function test_prompt_requires_three_activities_reprompts_every_three_on_dismiss_and_submits_once(): void
    {
        $user = User::factory()->create(['name' => 'Siti Pembelajar']);

        // 2 aktivitas gabungan (1 video + 1 kuis) -> belum muncul pop-up & submit ditolak
        $this->addCompletedVideo($user);
        $this->addCompletedQuiz($user);

        $this->assertSame(2, $user->completedActivityCount());

        $this->actingAs($user)
            ->get(route('home'))
            ->assertOk()
            ->assertDontSee('dusk="testimonial-prompt-modal"', false);

        $this->actingAs($user)
            ->from(route('home'))
            ->post(route('testimonials.store'), [
                'content' => 'Pengalaman belajar bersama AbisLulus sangat bermanfaat dan mudah diikuti.',
            ])
            ->assertRedirect(route('home'))
            ->assertSessionHas('error');

        $this->assertSame(0, Testimonial::count());

        // Tambah aktivitas ke-3 (1 kegiatan -> akumulasi 1 video + 1 kuis + 1 kegiatan = 3) -> pop-up muncul otomatis
        $this->addAttendedEvent($user);
        $this->assertSame(3, $user->completedActivityCount());

        $this->actingAs($user)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('dusk="testimonial-prompt-modal"', false)
            ->assertSee('3 riwayat aktivitas')
            ->assertSee(TestimonialQuestion::DEFAULT_QUESTION);

        // User menunda ("Nanti Saja") di aktivitas ke-3 -> tidak muncul di 3, 4, 5
        $this->actingAs($user)
            ->postJson(route('testimonials.dismiss'))
            ->assertOk()
            ->assertJson([
                'dismissed_at_count' => 3,
                'next_prompt_at_count' => 6,
            ]);

        $this->actingAs($user->fresh())
            ->get(route('home'))
            ->assertOk()
            ->assertDontSee('dusk="testimonial-prompt-modal"', false);

        $this->addCompletedQuiz($user);
        $this->addAttendedEvent($user);
        $this->assertSame(5, $user->completedActivityCount());

        $this->actingAs($user->fresh())
            ->get(route('home'))
            ->assertOk()
            ->assertDontSee('dusk="testimonial-prompt-modal"', false);

        // Aktivitas ke-6 (3 + 3) -> pop-up muncul kembali!
        $this->addCompletedVideo($user);
        $this->assertSame(6, $user->completedActivityCount());

        $this->actingAs($user->fresh())
            ->get(route('home'))
            ->assertOk()
            ->assertSee('dusk="testimonial-prompt-modal"', false)
            ->assertSee('6 riwayat aktivitas');

        // Kirim testimoni (hanya esai, tanpa bintang rating, default is_visible = false menunggu kurasi)
        $content = 'AbisLulus membantu saya menyusun CV, berlatih kuis, dan percaya diri menghadapi wawancara kerja.';

        $this->actingAs($user->fresh())
            ->from(route('home'))
            ->post(route('testimonials.store'), ['content' => $content])
            ->assertRedirect(route('home'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('testimonials', [
            'user_id' => $user->id,
            'content' => $content,
            'rating' => null,
            'is_visible' => false,
        ]);

        // Setelah diisi, pop-up berhenti permanen meskipun aktivitas bertambah
        $this->addCompletedVideo($user);
        $this->addCompletedVideo($user);
        $this->addCompletedVideo($user);

        $this->actingAs($user->fresh())
            ->get(route('home'))
            ->assertOk()
            ->assertDontSee('dusk="testimonial-prompt-modal"', false);

        // Pengisian kedua ditolak (hanya 1x) dan PUT ditolak 403 (tidak bisa diubah)
        $this->actingAs($user->fresh())
            ->from(route('home'))
            ->post(route('testimonials.store'), ['content' => 'Mencoba mengirim testimoni kedua yang seharusnya ditolak.'])
            ->assertRedirect(route('home'))
            ->assertSessionHas('error');

        $this->actingAs($user->fresh())
            ->put(route('testimonials.update'), ['content' => 'Mencoba mengubah testimoni yang sudah dikirim.'])
            ->assertForbidden();

        $this->assertSame(1, Testimonial::count());
    }

    public function test_prompt_appears_automatically_for_any_combination_of_three_activities(): void
    {
        // Kasus 1: 3 riwayat E-Learning (video) saja
        $elearningUser = User::factory()->create();
        foreach (range(1, 3) as $unused) {
            MaterialProgress::factory()->create([
                'user_id' => $elearningUser->id,
                'material_id' => LearningMaterial::factory()->create(['is_published' => true])->id,
                'completed_at' => null,
            ]);
        }

        $this->actingAs($elearningUser)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('dusk="testimonial-prompt-modal"', false)
            ->assertSee('3 riwayat aktivitas');

        // Kasus 2: 3 riwayat Kuis saja
        $quizUser = User::factory()->create();
        $singleQuiz = Quiz::factory()->create();
        foreach (range(1, 3) as $unused) {
            QuizAttempt::create([
                'user_id' => $quizUser->id,
                'quiz_id' => $singleQuiz->id,
                'score' => 80,
                'correct_count' => 4,
                'incorrect_count' => 1,
                'started_at' => now()->subMinutes(5),
                'completed_at' => now(),
            ]);
        }

        $this->actingAs($quizUser)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('dusk="testimonial-prompt-modal"', false)
            ->assertSee('3 riwayat aktivitas');

        // Kasus 3: 3 riwayat Kegiatan saja (status terdaftar aktif)
        $eventUser = User::factory()->create();
        foreach (range(1, 3) as $i) {
            $event = CareerEvent::factory()->create([
                'status' => EventStatus::Published,
                'start_at' => now()->addDays($i),
                'end_at' => now()->addDays($i)->addHours(2),
            ]);
            $event->registrations()->create([
                'user_id' => $eventUser->id,
                'status' => RegistrationStatus::Registered,
                'registered_at' => now(),
            ]);
        }

        $this->actingAs($eventUser)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('dusk="testimonial-prompt-modal"', false)
            ->assertSee('3 riwayat aktivitas');

        // Kasus 4: 2 Kegiatan + 1 Kuis
        $eventQuizUser = User::factory()->create();
        $this->addAttendedEvent($eventQuizUser);
        $this->addAttendedEvent($eventQuizUser);
        $this->addCompletedQuiz($eventQuizUser);

        $this->actingAs($eventQuizUser)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('dusk="testimonial-prompt-modal"', false)
            ->assertSee('3 riwayat aktivitas');

        // Kasus 5: 2 Video + 1 Kuis
        $videoQuizUser = User::factory()->create();
        $this->addCompletedVideo($videoQuizUser);
        $this->addCompletedVideo($videoQuizUser);
        $this->addCompletedQuiz($videoQuizUser);

        $this->actingAs($videoQuizUser)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('dusk="testimonial-prompt-modal"', false)
            ->assertSee('3 riwayat aktivitas');

        // Kasus 6: 1 Video + 1 Kuis + 1 Kegiatan
        $mixedUser = User::factory()->create();
        $this->addCompletedVideo($mixedUser);
        $this->addCompletedQuiz($mixedUser);
        $this->addAttendedEvent($mixedUser);

        $this->actingAs($mixedUser)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('dusk="testimonial-prompt-modal"', false)
            ->assertSee('3 riwayat aktivitas');

        // Kegiatan dibatalkan tidak dihitung ke ambang
        $cancelledOnlyUser = User::factory()->create();
        foreach (range(1, 3) as $i) {
            $event = CareerEvent::factory()->create(['status' => EventStatus::Published]);
            $event->registrations()->create([
                'user_id' => $cancelledOnlyUser->id,
                'status' => RegistrationStatus::Cancelled,
                'registered_at' => now(),
                'cancelled_at' => now(),
            ]);
        }

        $this->actingAs($cancelledOnlyUser)
            ->get(route('home'))
            ->assertOk()
            ->assertDontSee('dusk="testimonial-prompt-modal"', false);
    }

    public function test_completing_third_activity_via_video_progress_signals_testimonial_ready(): void
    {
        $user = User::factory()->create();
        $this->addCompletedVideo($user);
        $this->addCompletedVideo($user);

        // Video ke-3 memiliki kuis aktif sehingga rating wajib belum langsung terbuka saat video selesai
        $thirdMaterial = LearningMaterial::factory()->create([
            'is_published' => true,
            'duration_seconds' => 100,
        ]);
        $quiz = Quiz::factory()->create(['material_id' => $thirdMaterial->id]);
        $quiz->questions()->create([
            'question_text' => 'Pertanyaan contoh?',
            'option_a' => 'A',
            'option_b' => 'B',
            'option_c' => 'C',
            'option_d' => 'D',
            'correct_option' => 'a',
        ]);

        $this->actingAs($user)
            ->withSession([
                MaterialProgressController::watchStartedSessionKey($thirdMaterial->id) => now()->subSeconds(120)->timestamp,
            ])
            ->postJson(route('materials.progress.update', $thirdMaterial), [
                'watched_seconds' => 100,
                'duration_seconds' => 100,
                'ended' => true,
            ])
            ->assertOk()
            ->assertJson([
                'completed' => true,
                'just_completed' => true,
                'quiz_unlocked' => true,
                'rating_unlocked' => false,
                'testimonial_ready' => true,
            ]);
    }

    public function test_admin_super_admin_and_guest_cannot_submit_or_see_testimonial_prompt(): void
    {
        $admin = User::factory()->admin()->create();
        $superAdmin = User::factory()->superAdmin()->create();
        $payload = ['content' => 'Testimoni ini tidak boleh bisa dikirim oleh admin maupun super admin.'];

        $this->post(route('testimonials.store'), $payload)->assertRedirect(route('login'));
        $this->post(route('testimonials.dismiss'))->assertRedirect(route('login'));

        foreach ([$admin, $superAdmin] as $staff) {
            $this->actingAs($staff)
                ->get(route('home'))
                ->assertOk()
                ->assertDontSee('dusk="testimonial-prompt-modal"', false);

            $this->actingAs($staff)->post(route('testimonials.store'), $payload)->assertForbidden();
            $this->actingAs($staff)->post(route('testimonials.dismiss'))->assertForbidden();
        }
    }

    public function test_testimonial_submission_validates_content_length(): void
    {
        $user = User::factory()->create();
        foreach (range(1, 3) as $unused) {
            $this->addCompletedVideo($user);
        }

        $this->actingAs($user)
            ->from(route('home'))
            ->post(route('testimonials.store'), ['content' => 'Terlalu pendek'])
            ->assertRedirect(route('home'))
            ->assertSessionHasErrors('content');

        $this->actingAs($user)
            ->from(route('home'))
            ->post(route('testimonials.store'), ['content' => str_repeat('a', 501)])
            ->assertRedirect(route('home'))
            ->assertSessionHasErrors('content');

        // Pengguna dengan < 3 aktivitas yang memaksa POST invalid tidak boleh memicu pop-up modal
        $underThresholdUser = User::factory()->create();
        $this->actingAs($underThresholdUser)
            ->from(route('home'))
            ->post(route('testimonials.store'), ['content' => 'pendek'])
            ->assertRedirect(route('home'))
            ->assertSessionHasErrors('content');

        $this->actingAs($underThresholdUser)
            ->get(route('home'))
            ->assertOk()
            ->assertDontSee('dusk="testimonial-prompt-modal"', false);
    }

    public function test_landing_page_renders_visible_testimonials_in_multi_card_slider(): void
    {
        // Tanpa testimoni tampil -> empty state
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('dusk="testimonials-empty"', false)
            ->assertSee('Belum ada testimoni pengguna.');

        $question = TestimonialQuestion::activeConfig();

        // Buat 4 testimoni visible (2 slide: 3 + 1) dan 1 hidden
        foreach (range(1, 4) as $i) {
            Testimonial::create([
                'user_id' => User::factory()->create(['name' => 'Alumni '.$i])->id,
                'testimonial_question_id' => $question->id,
                'content' => 'Cerita inspiratif peserta AbisLulus nomor '.$i.' dalam mempersiapkan karier.',
                'is_visible' => true,
            ]);
        }

        Testimonial::create([
            'user_id' => User::factory()->create(['name' => 'Peserta Tersembunyi'])->id,
            'testimonial_question_id' => $question->id,
            'content' => 'Testimoni ini disembunyikan dan tidak boleh tampil di landing page.',
            'is_visible' => false,
        ]);

        $response = $this->get(route('home'))
            ->assertOk()
            ->assertDontSee('dusk="testimonials-empty"', false)
            ->assertSee('dusk="testimonial-carousel"', false)
            ->assertSee('dusk="testimonial-carousel-controls"', false)
            ->assertSee('dusk="testimonial-slide-0"', false)
            ->assertSee('dusk="testimonial-slide-1"', false)
            ->assertSee('Alumni 1')
            ->assertSee('Alumni 4')
            ->assertDontSee('Peserta Tersembunyi');

        $this->assertSame(4, substr_count($response->getContent(), 'dusk="landing-testimonial-card"'));
    }
}
