<?php

namespace Tests\Feature;

use App\Models\LearningMaterial;
use App\Models\LearningReview;
use App\Models\MaterialProgress;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\RatingOption;
use App\Models\RatingQuestion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MaterialRatingSubmissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    private function completeVideo(User $user, LearningMaterial $material): void
    {
        MaterialProgress::factory()->completed()->create([
            'user_id' => $user->id,
            'material_id' => $material->id,
        ]);
    }

    private function createQuizForMaterial(LearningMaterial $material): Quiz
    {
        return Quiz::factory()
            ->withQuestions(2, 2)
            ->create([
                'material_id' => $material->id,
                'created_by' => $material->admin_id,
            ]);
    }

    private function recordAttempt(User $user, Quiz $quiz, float $score): QuizAttempt
    {
        return QuizAttempt::create([
            'user_id' => $user->id,
            'quiz_id' => $quiz->id,
            'score' => $score,
            'correct_count' => $score >= 50 ? 2 : 0,
            'incorrect_count' => $score >= 50 ? 0 : 2,
            'started_at' => now()->subMinutes(5),
            'completed_at' => now(),
        ]);
    }

    public function test_rating_is_locked_until_video_is_completed(): void
    {
        $user = User::factory()->create();
        $material = LearningMaterial::factory()->create(['is_published' => true]);
        $optionFive = RatingQuestion::activeConfig()->options->firstWhere('score', 5);

        // Belum menonton video sama sekali
        $this->actingAs($user)
            ->get(route('materials.show', $material))
            ->assertOk()
            ->assertSee('dusk="rating-locked"', false)
            ->assertSee('Tonton video hingga selesai untuk membuka form rating.')
            ->assertDontSee('dusk="rating-form"', false);

        $this->actingAs($user)
            ->post(route('reviews.store', $material), [
                'rating_option_id' => $optionFive->id,
            ])
            ->assertRedirect(route('materials.show', $material))
            ->assertSessionHas('error');

        // Baru menonton sebagian (completed_at = null) tetap terkunci
        MaterialProgress::factory()->create([
            'user_id' => $user->id,
            'material_id' => $material->id,
            'completed_at' => null,
        ]);

        $this->actingAs($user)
            ->get(route('materials.show', $material))
            ->assertOk()
            ->assertSee('dusk="rating-locked"', false)
            ->assertDontSee('dusk="rating-form"', false);

        $this->actingAs($user)
            ->post(route('reviews.store', $material), [
                'rating_option_id' => $optionFive->id,
            ])
            ->assertRedirect(route('materials.show', $material))
            ->assertSessionHas('error');

        $this->assertSame(0, LearningReview::count());
    }

    public function test_regular_user_can_submit_and_update_rating_after_completing_video_without_quiz(): void
    {
        $user = User::factory()->create(['name' => 'Siti Pelajar']);
        $material = LearningMaterial::factory()->create(['is_published' => true]);
        $this->completeVideo($user, $material);

        $question = RatingQuestion::activeConfig();
        $optionFive = $question->options->firstWhere('score', 5);
        $optionFour = $question->options->firstWhere('score', 4);

        $this->actingAs($user)
            ->get(route('materials.show', $material))
            ->assertOk()
            ->assertSee('dusk="rating-modal"', false)
            ->assertSee('data-auto-open-modal="true"', false)
            ->assertSee('dusk="open-rating-modal"', false)
            ->assertSee(RatingQuestion::DEFAULT_QUESTION)
            ->assertSee('Sangat Tidak Merekomendasikan')
            ->assertSee('Sangat Merekomendasikan')
            ->assertSee('Kirim Rating')
            ->assertDontSee('Ulasan Tambahan')
            ->assertDontSee('name="review_text"', false);

        // Input review_text diabaikan meski dikirim secara manual
        $this->actingAs($user)
            ->post(route('reviews.store', $material), [
                'rating_option_id' => $optionFive->id,
                'review_text' => 'Seharusnya tidak disimpan.',
            ])
            ->assertRedirect(route('materials.show', $material))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('learning_reviews', [
            'user_id' => $user->id,
            'material_id' => $material->id,
            'rating' => 5,
            'rating_option_id' => $optionFive->id,
            'review_text' => null,
        ]);

        // User memperbarui rating miliknya (tetap 1 baris per user per materi)
        $this->actingAs($user)
            ->put(route('reviews.update', $material), [
                'rating_option_id' => $optionFour->id,
                'review_text' => 'Tetap diabaikan saat update.',
            ])
            ->assertRedirect(route('materials.show', $material))
            ->assertSessionHas('success');

        $this->assertSame(1, LearningReview::where('user_id', $user->id)->where('material_id', $material->id)->count());
        $this->assertDatabaseHas('learning_reviews', [
            'user_id' => $user->id,
            'material_id' => $material->id,
            'rating' => 4,
            'rating_option_id' => $optionFour->id,
            'review_text' => null,
        ]);

        $this->actingAs($user)
            ->get(route('materials.show', $material))
            ->assertOk()
            ->assertSee('dusk="rating-modal"', false)
            ->assertSee('data-auto-open-modal="false"', false)
            ->assertSee('Ubah Rating Saya')
            ->assertSee('Perbarui Rating')
            ->assertSee('4 · Merekomendasikan')
            ->assertDontSee('Tetap diabaikan saat update.');
    }

    public function test_material_with_quiz_requires_quiz_score_at_or_above_minimum_and_shows_form_on_result_page(): void
    {
        $user = User::factory()->create();
        $material = LearningMaterial::factory()->create(['is_published' => true]);
        $quiz = $this->createQuizForMaterial($material);
        $optionFive = RatingQuestion::activeConfig()->options->firstWhere('score', 5);

        $this->completeVideo($user, $material);

        // Video selesai, tapi kuis belum dikerjakan -> tetap terkunci
        $this->actingAs($user)
            ->get(route('materials.show', $material))
            ->assertOk()
            ->assertSee('dusk="rating-locked"', false)
            ->assertSee('Selesaikan kuis dengan skor minimal 70 untuk membuka form rating.')
            ->assertDontSee('dusk="rating-form"', false);

        $this->actingAs($user)
            ->post(route('reviews.store', $material), [
                'rating_option_id' => $optionFive->id,
            ])
            ->assertRedirect(route('materials.show', $material))
            ->assertSessionHas('error');

        // Kuis selesai tapi skor di bawah batas minimum (50 < 70) -> tetap terkunci di detail & hasil kuis
        $lowAttempt = $this->recordAttempt($user, $quiz, 50);

        $this->actingAs($user)
            ->get(route('quizzes.result', $lowAttempt))
            ->assertOk()
            ->assertSee('dusk="quiz-result-rating-locked"', false)
            ->assertSee('belum mencapai batas minimal 70')
            ->assertDontSee('dusk="rating-form"', false);

        $this->actingAs($user)
            ->get(route('materials.show', $material))
            ->assertOk()
            ->assertSee('dusk="rating-locked"', false)
            ->assertDontSee('dusk="rating-form"', false);

        $this->actingAs($user)
            ->post(route('reviews.store', $material), [
                'rating_option_id' => $optionFive->id,
            ])
            ->assertRedirect(route('materials.show', $material))
            ->assertSessionHas('error');

        $this->assertSame(0, LearningReview::count());

        // Kuis selesai dengan skor >= 70 -> pop-up modal rating wajib muncul otomatis setelah meninjau hasil kuis hingga akhir
        $passedAttempt = $this->recordAttempt($user, $quiz, 70);

        $this->actingAs($user)
            ->get(route('quizzes.result', $passedAttempt))
            ->assertOk()
            ->assertSee('dusk="rating-modal"', false)
            ->assertSee('data-bs-backdrop="static"', false)
            ->assertSee('data-bs-keyboard="false"', false)
            ->assertSee('data-mandatory-modal="true"', false)
            ->assertSee('data-auto-open-modal="false"', false)
            ->assertSee('data-open-on-scroll-end="true"', false)
            ->assertSee('dusk="quiz-result-end-sentinel"', false)
            ->assertSee('dusk="quiz-result-scroll-hint"', false)
            ->assertSee('dusk="rating-mandatory-badge"', false)
            ->assertDontSee('data-bs-dismiss="modal"', false)
            ->assertSee('dusk="rating-form"', false)
            ->assertSee(RatingQuestion::DEFAULT_QUESTION);

        // Tidak dapat melewati rating untuk membuka halaman/aktivitas lain sebelum rating disubmit
        $otherMaterial = LearningMaterial::factory()->create(['is_published' => true]);

        foreach ([
            route('home'),
            route('materials.index'),
            route('materials.show', $otherMaterial),
            route('events.index'),
            route('profile.edit'),
            route('quizzes.show', $quiz),
        ] as $blockedUrl) {
            $this->actingAs($user)
                ->get($blockedUrl)
                ->assertRedirect(route('quizzes.result', $passedAttempt))
                ->assertSessionHas('error')
                ->assertSessionHas('force_open_rating_modal', true);
        }

        // Saat diarahkan kembali karena mencoba melewati rating, modal langsung auto-open
        $this->actingAs($user)
            ->get(route('quizzes.result', $passedAttempt))
            ->assertOk()
            ->assertSee('data-auto-open-modal="true"', false)
            ->assertSee('data-open-on-scroll-end="false"', false);

        // Submit langsung dari halaman hasil kuis membuka kunci & kembali ke halaman hasil kuis
        $this->actingAs($user)
            ->post(route('reviews.store', $material), [
                'rating_option_id' => $optionFive->id,
                'from_attempt' => $passedAttempt->id,
            ])
            ->assertRedirect(route('quizzes.result', $passedAttempt))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('learning_reviews', [
            'user_id' => $user->id,
            'material_id' => $material->id,
            'rating' => 5,
            'rating_option_id' => $optionFive->id,
        ]);

        // Setelah rating disubmit, aktivitas lain terbuka kembali
        $this->actingAs($user)->get(route('home'))->assertOk();
        $this->actingAs($user)->get(route('materials.index'))->assertOk();
        $this->actingAs($user)->get(route('materials.show', $otherMaterial))->assertOk();

        // Setelah rating tersimpan, modal ubah rating tidak lagi mandatory dan dapat ditutup
        $this->actingAs($user)
            ->get(route('quizzes.result', $passedAttempt))
            ->assertOk()
            ->assertSee('dusk="rating-modal"', false)
            ->assertSee('data-auto-open-modal="false"', false)
            ->assertSee('data-open-on-scroll-end="false"', false)
            ->assertDontSee('dusk="quiz-result-scroll-hint"', false)
            ->assertDontSee('data-mandatory-modal="true"', false)
            ->assertSee('data-bs-dismiss="modal"', false)
            ->assertSee('Ubah Rating');

        // Di halaman detail materi juga terbuka lewat pop-up modal untuk diperbarui
        $this->actingAs($user)
            ->get(route('materials.show', $material))
            ->assertOk()
            ->assertSee('dusk="rating-modal"', false)
            ->assertSee('data-auto-open-modal="false"', false)
            ->assertDontSee('data-mandatory-modal="true"', false)
            ->assertSee('Perbarui Rating');
    }

    public function test_mandatory_rating_lock_blocks_other_activities_after_passing_quiz_result_is_shown(): void
    {
        $user = User::factory()->create();
        $material = LearningMaterial::factory()->create(['is_published' => true]);
        $quiz = $this->createQuizForMaterial($material);
        $this->completeVideo($user, $material);

        // Jawab semua soal dengan benar agar skor = 100 (>= 70)
        $answers = [];
        foreach ($quiz->questions()->with('options')->get() as $question) {
            $answers[$question->id] = $question->options->firstWhere('is_correct', true)->id;
        }

        $submitResponse = $this->actingAs($user)
            ->post(route('quizzes.submit', $quiz), ['answers' => $answers]);

        $attempt = QuizAttempt::latest('id')->firstOrFail();
        $submitResponse->assertRedirect(route('quizzes.result', $attempt));

        // Setelah redirect ke halaman hasil kuis tampil, pop-up mandatory aktif & mengunci sesi
        $this->actingAs($user)
            ->get(route('quizzes.result', $attempt))
            ->assertOk()
            ->assertSee('data-mandatory-modal="true"', false)
            ->assertDontSee('data-bs-dismiss="modal"', false);

        // Mencoba pindah ke beranda atau submit ulang kuis sebelum isi rating langsung ditolak & diarahkan balik
        $this->actingAs($user)
            ->get(route('home'))
            ->assertRedirect(route('quizzes.result', $attempt))
            ->assertSessionHas('error');

        $this->actingAs($user)
            ->post(route('quizzes.submit', $quiz), ['answers' => $answers])
            ->assertRedirect(route('quizzes.result', $attempt))
            ->assertSessionHas('error');
    }

    public function test_user_form_reflects_custom_question_extra_option_and_custom_min_quiz_score(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $user = User::factory()->create();
        $material = LearningMaterial::factory()->create(['is_published' => true]);
        $quiz = $this->createQuizForMaterial($material);
        $question = RatingQuestion::activeConfig();

        $options = $question->options->map(fn (RatingOption $option) => [
            'id' => $option->id,
            'score' => $option->score,
            'label' => $option->label,
        ])->values()->all();

        $options[] = [
            'id' => null,
            'score' => 6,
            'label' => 'Sangat Istimewa',
        ];

        $this->actingAs($superAdmin)->put(route('super-admin.rating-config.update'), [
            'question_text' => 'Apakah video ini layak direkomendasikan ke rekan kampus?',
            'min_quiz_score' => 80,
            'options' => $options,
            'top_recommendation_index' => 5,
        ])->assertRedirect(route('super-admin.rating-config.edit'));

        $extraOption = RatingQuestion::activeConfig()->options->firstWhere('score', 6);
        $this->completeVideo($user, $material);

        // Skor 75 belum memenuhi batas baru 80
        $this->recordAttempt($user, $quiz, 75);
        $this->actingAs($user)
            ->post(route('reviews.store', $material), [
                'rating_option_id' => $extraOption->id,
            ])
            ->assertRedirect(route('materials.show', $material))
            ->assertSessionHas('error');

        // Skor 80 memenuhi batas baru 80
        $this->recordAttempt($user, $quiz, 80);

        $this->actingAs($user)
            ->get(route('materials.show', $material))
            ->assertOk()
            ->assertSee('Apakah video ini layak direkomendasikan ke rekan kampus?')
            ->assertSee('Sangat Istimewa');

        $this->actingAs($user)
            ->post(route('reviews.store', $material), [
                'rating_option_id' => $extraOption->id,
            ])
            ->assertRedirect(route('materials.show', $material));

        $this->assertDatabaseHas('learning_reviews', [
            'user_id' => $user->id,
            'material_id' => $material->id,
            'rating' => 6,
            'rating_option_id' => $extraOption->id,
        ]);
    }

    public function test_admin_super_admin_and_guest_cannot_submit_material_rating(): void
    {
        $admin = User::factory()->admin()->create();
        $superAdmin = User::factory()->superAdmin()->create();
        $material = LearningMaterial::factory()->create(['is_published' => true]);
        $option = RatingQuestion::activeConfig()->options->first();

        // Guest diarahkan ke login
        $this->post(route('reviews.store', $material), [
            'rating_option_id' => $option->id,
        ])->assertRedirect(route('login'));

        $this->get(route('materials.show', $material))
            ->assertOk()
            ->assertSee('Masuk sebagai Pengguna untuk Memberi Rating')
            ->assertDontSee('Kirim Rating');

        // Admin ditolak (403) dan tidak melihat form rating
        $this->actingAs($admin)
            ->post(route('reviews.store', $material), [
                'rating_option_id' => $option->id,
            ])
            ->assertForbidden();

        $this->actingAs($admin)
            ->put(route('reviews.update', $material), [
                'rating_option_id' => $option->id,
            ])
            ->assertForbidden();

        $this->actingAs($admin)
            ->get(route('materials.show', $material))
            ->assertOk()
            ->assertSee('Rating materi hanya dapat diisi oleh akun')
            ->assertDontSee('Kirim Rating');

        // Super Admin juga ditolak (403) dan tidak melihat form rating
        $this->actingAs($superAdmin)
            ->post(route('reviews.store', $material), [
                'rating_option_id' => $option->id,
            ])
            ->assertForbidden();

        $this->actingAs($superAdmin)
            ->put(route('reviews.update', $material), [
                'rating_option_id' => $option->id,
            ])
            ->assertForbidden();

        $this->actingAs($superAdmin)
            ->get(route('materials.show', $material))
            ->assertOk()
            ->assertSee('Rating materi hanya dapat diisi oleh akun')
            ->assertDontSee('Kirim Rating');

        $this->assertSame(0, LearningReview::count());
    }

    public function test_rating_submission_validates_option_and_material_visibility(): void
    {
        $user = User::factory()->create();
        $published = LearningMaterial::factory()->create(['is_published' => true]);
        $unpublished = LearningMaterial::factory()->unpublished()->create();
        $this->completeVideo($user, $published);

        $question = RatingQuestion::activeConfig();
        $deletedOption = $question->options->first();
        $deletedOption->delete();

        $this->actingAs($user)
            ->post(route('reviews.store', $published), [
                'rating_option_id' => '',
            ])
            ->assertSessionHasErrors(['rating_option_id']);

        // Opsi yang sudah dihapus tidak boleh dipilih
        $this->actingAs($user)
            ->post(route('reviews.store', $published), [
                'rating_option_id' => $deletedOption->id,
            ])
            ->assertSessionHasErrors(['rating_option_id']);

        $activeOption = $question->options()->first();

        // Materi draf tidak bisa diberi rating (404)
        $this->actingAs($user)
            ->post(route('reviews.store', $unpublished), [
                'rating_option_id' => $activeOption->id,
            ])
            ->assertNotFound();
    }
}
