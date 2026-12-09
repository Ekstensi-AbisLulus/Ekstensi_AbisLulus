<?php

namespace Tests\Feature;

use App\Enums\EventStatus;
use App\Enums\RegistrationStatus;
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

    public function test_prompt_requires_five_completed_activities_reprompts_every_three_on_dismiss_and_submits_once(): void
    {
        $user = User::factory()->create(['name' => 'Siti Pembelajar']);

        // 4 aktivitas gabungan (2 video + 1 kuis + 1 kegiatan) -> belum muncul pop-up & submit ditolak
        $this->addCompletedVideo($user);
        $this->addCompletedVideo($user);
        $this->addCompletedQuiz($user);
        $this->addAttendedEvent($user);

        $this->assertSame(4, $user->completedActivityCount());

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

        // Tambah aktivitas ke-5 -> pop-up muncul otomatis dengan pertanyaan default
        $this->addCompletedVideo($user);
        $this->assertSame(5, $user->completedActivityCount());

        $this->actingAs($user)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('dusk="testimonial-prompt-modal"', false)
            ->assertSee('5 riwayat aktivitas')
            ->assertSee(TestimonialQuestion::DEFAULT_QUESTION);

        // User menunda ("Nanti Saja") di aktivitas ke-5 -> tidak muncul di 5, 6, 7
        $this->actingAs($user)
            ->postJson(route('testimonials.dismiss'))
            ->assertOk()
            ->assertJson([
                'dismissed_at_count' => 5,
                'next_prompt_at_count' => 8,
            ]);

        $this->actingAs($user->fresh())
            ->get(route('home'))
            ->assertOk()
            ->assertDontSee('dusk="testimonial-prompt-modal"', false);

        $this->addCompletedQuiz($user);
        $this->addAttendedEvent($user);
        $this->assertSame(7, $user->completedActivityCount());

        $this->actingAs($user->fresh())
            ->get(route('home'))
            ->assertOk()
            ->assertDontSee('dusk="testimonial-prompt-modal"', false);

        // Aktivitas ke-8 (5 + 3) -> pop-up muncul kembali!
        $this->addCompletedVideo($user);
        $this->assertSame(8, $user->completedActivityCount());

        $this->actingAs($user->fresh())
            ->get(route('home'))
            ->assertOk()
            ->assertSee('dusk="testimonial-prompt-modal"', false)
            ->assertSee('8 riwayat aktivitas');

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

    public function test_prompt_appears_immediately_for_five_elearning_only_five_quizzes_only_or_five_events_only(): void
    {
        // Kasus 1: 5 riwayat E-Learning saja (termasuk yang sedang ditonton)
        $elearningUser = User::factory()->create();
        foreach (range(1, 5) as $unused) {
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
            ->assertSee('5 riwayat aktivitas');

        // Kasus 2: 5 riwayat Kuis saja (bahkan pada kuis yang sama dikerjakan 5 kali)
        $quizUser = User::factory()->create();
        $singleQuiz = Quiz::factory()->create();
        foreach (range(1, 5) as $unused) {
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
            ->assertSee('5 riwayat aktivitas');

        // Kasus 3: 5 riwayat Kegiatan saja (status terdaftar aktif; yang dibatalkan tidak dihitung)
        $eventUser = User::factory()->create();
        foreach (range(1, 5) as $i) {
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

        // Kegiatan dibatalkan tidak dihitung ke ambang
        $cancelledOnlyUser = User::factory()->create();
        foreach (range(1, 5) as $i) {
            $event = CareerEvent::factory()->create(['status' => EventStatus::Published]);
            $event->registrations()->create([
                'user_id' => $cancelledOnlyUser->id,
                'status' => RegistrationStatus::Cancelled,
                'registered_at' => now(),
                'cancelled_at' => now(),
            ]);
        }

        $this->actingAs($eventUser)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('dusk="testimonial-prompt-modal"', false)
            ->assertSee('5 riwayat aktivitas');

        $this->actingAs($cancelledOnlyUser)
            ->get(route('home'))
            ->assertOk()
            ->assertDontSee('dusk="testimonial-prompt-modal"', false);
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
        foreach (range(1, 5) as $unused) {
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

        // Pengguna dengan < 5 aktivitas yang memaksa POST invalid tidak boleh memicu pop-up modal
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
