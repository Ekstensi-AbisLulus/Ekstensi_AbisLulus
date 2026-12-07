<?php

namespace Tests\Feature;

use App\Models\AnswerOption;
use App\Models\Course;
use App\Models\LearningMaterial;
use App\Models\MaterialProgress;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * F1: pengguna mengerjakan kuis, terkunci sampai video selesai (PRD §7 F5 sisi user, §10.3).
 */
class QuizAttemptTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private LearningMaterial $material;

    private Quiz $quiz;

    /** @var list<Question> */
    private array $questions = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        $this->user = User::factory()->create(['name' => 'Budi Peserta']);
        $course = Course::factory()->create(['title' => 'Siap Kerja']);
        $this->material = LearningMaterial::factory()->forCourse($course, 1)->create(['title' => 'Menyusun CV']);
        $this->quiz = Quiz::factory()->create([
            'material_id' => $this->material->id,
            'created_by' => $course->admin_id,
            'title' => 'Kuis Menyusun CV',
        ]);

        foreach ([
            ['Bagian pertama CV?', ['Hobi', 'Data diri', 'Gaji'], 1],
            ['Panjang CV ideal?', ['1 halaman', '5 halaman'], 0],
            ['Format file CV?', ['PDF', 'EXE', 'MP3'], 0],
        ] as $i => [$text, $options, $correct]) {
            $question = $this->quiz->questions()->create(['question_text' => $text, 'sort_order' => $i + 1]);
            foreach ($options as $j => $option) {
                $question->options()->create(['option_text' => $option, 'is_correct' => $j === $correct, 'sort_order' => $j + 1]);
            }
            $this->questions[] = $question->load('options');
        }
    }

    private function completeVideo(?User $user = null): void
    {
        MaterialProgress::factory()->completed()->create([
            'user_id' => ($user ?? $this->user)->id,
            'material_id' => $this->material->id,
        ]);
    }

    private function option(int $question, string $text): AnswerOption
    {
        return $this->questions[$question]->options->firstWhere('option_text', $text);
    }

    /**
     * @return array<int, int>
     */
    private function answers(array $choices): array
    {
        $answers = [];
        foreach ($choices as $question => $text) {
            $answers[$this->questions[$question]->id] = $this->option($question, $text)->id;
        }

        return $answers;
    }

    // --- Kunci ---

    public function test_quiz_is_locked_until_video_is_completed(): void
    {
        $this->actingAs($this->user)
            ->get(route('quizzes.show', $this->quiz))
            ->assertRedirect(route('materials.show', $this->material))
            ->assertSessionHas('error', 'Tonton video sampai selesai untuk membuka kuis.');

        $this->actingAs($this->user)
            ->post(route('quizzes.submit', $this->quiz), ['answers' => $this->answers([0 => 'Data diri'])])
            ->assertRedirect(route('materials.show', $this->material));

        $this->assertSame(0, QuizAttempt::count());

        // Progres yang belum selesai tetap terkunci.
        MaterialProgress::factory()->create(['user_id' => $this->user->id, 'material_id' => $this->material->id]);
        $this->actingAs($this->user)->get(route('quizzes.show', $this->quiz))->assertRedirect();
    }

    public function test_quiz_page_shows_all_questions_after_video_completed(): void
    {
        $this->completeVideo();

        $this->actingAs($this->user)
            ->get(route('quizzes.show', $this->quiz))
            ->assertOk()
            ->assertSee('Kuis Menyusun CV')
            ->assertSee('3 soal')
            ->assertSeeInOrder([
                'Soal 1', 'Bagian pertama CV?', 'Hobi', 'Data diri', 'Gaji',
                'Soal 2', 'Panjang CV ideal?', '1 halaman', '5 halaman',
                'Soal 3', 'Format file CV?', 'PDF', 'EXE', 'MP3',
            ])
            ->assertSee('name="answers['.$this->questions[0]->id.']"', false)
            ->assertSee('Kembali ke Materi')
            ->assertSee(route('materials.show', $this->material), false)
            ->assertSee('Submit Quiz')
            ->assertSessionHas('quiz_started.'.$this->quiz->id);
    }

    // --- Submit ---

    public function test_submit_saves_attempt_answers_and_score(): void
    {
        $this->completeVideo();
        $this->actingAs($this->user)->get(route('quizzes.show', $this->quiz));

        $response = $this->actingAs($this->user)
            ->post(route('quizzes.submit', $this->quiz), [
                'answers' => $this->answers([0 => 'Data diri', 1 => '5 halaman', 2 => 'PDF']),
            ]);

        $attempt = QuizAttempt::sole();
        $response->assertRedirect(route('quizzes.result', $attempt))
            ->assertSessionHas('success', 'Jawaban berhasil dikirim.')
            ->assertSessionMissing('quiz_started.'.$this->quiz->id);

        $this->assertSame($this->user->id, $attempt->user_id);
        $this->assertSame('66.67', $attempt->score);
        $this->assertSame(2, $attempt->correct_count);
        $this->assertSame(1, $attempt->incorrect_count);
        $this->assertNotNull($attempt->started_at);
        $this->assertNotNull($attempt->completed_at);

        $this->assertSame(3, $attempt->answers()->count());
        $this->assertDatabaseHas('quiz_answers', [
            'attempt_id' => $attempt->id,
            'question_id' => $this->questions[1]->id,
            'selected_option_id' => $this->option(1, '5 halaman')->id,
            'is_correct' => false,
        ]);
    }

    public function test_unanswered_questions_count_as_wrong(): void
    {
        $this->completeVideo();

        $this->actingAs($this->user)
            ->post(route('quizzes.submit', $this->quiz), ['answers' => $this->answers([0 => 'Data diri'])])
            ->assertSessionHasNoErrors();

        $attempt = QuizAttempt::sole();
        $this->assertSame('33.33', $attempt->score);
        $this->assertSame(1, $attempt->correct_count);
        $this->assertSame(2, $attempt->incorrect_count);
        $this->assertSame(2, QuizAnswer::whereNull('selected_option_id')->where('is_correct', false)->count());

        // Tanpa jawaban sama sekali tetap tersimpan dengan nilai 0.
        $this->actingAs($this->user)->post(route('quizzes.submit', $this->quiz))->assertSessionHasNoErrors();
        $this->assertSame('0.00', QuizAttempt::latest('id')->first()->score);
    }

    public function test_manipulated_answers_are_rejected(): void
    {
        $this->completeVideo();
        $otherQuiz = Quiz::factory()->withQuestions(1, 2)->create();
        $otherQuestion = $otherQuiz->questions()->with('options')->first();

        $cases = [
            'opsi milik soal lain' => [$this->questions[0]->id => $this->option(1, '1 halaman')->id],
            'soal milik kuis lain' => [$otherQuestion->id => $otherQuestion->options->first()->id],
            'bukan angka' => [$this->questions[0]->id => 'abc'],
        ];

        foreach ($cases as $name => $answers) {
            $this->actingAs($this->user)
                ->from(route('quizzes.show', $this->quiz))
                ->post(route('quizzes.submit', $this->quiz), ['answers' => $answers])
                ->assertRedirect(route('quizzes.show', $this->quiz))
                ->assertSessionHasErrors('answers');

            $this->assertSame(0, QuizAttempt::count(), $name);
        }
    }

    public function test_quiz_can_be_retaken(): void
    {
        $this->completeVideo();

        $this->actingAs($this->user)->post(route('quizzes.submit', $this->quiz), ['answers' => $this->answers([0 => 'Hobi'])]);
        $this->actingAs($this->user)->post(route('quizzes.submit', $this->quiz), [
            'answers' => $this->answers([0 => 'Data diri', 1 => '1 halaman', 2 => 'PDF']),
        ]);

        $this->assertSame(['0.00', '100.00'], QuizAttempt::orderBy('id')->pluck('score')->all());
    }

    // --- Hasil ---

    public function test_result_page_shows_score_and_summary(): void
    {
        $this->completeVideo();
        $this->actingAs($this->user)->post(route('quizzes.submit', $this->quiz), [
            'answers' => $this->answers([0 => 'Data diri', 1 => '5 halaman']),
        ]);

        $attempt = QuizAttempt::sole();

        $this->actingAs($this->user)
            ->get(route('quizzes.result', $attempt))
            ->assertOk()
            ->assertSee('Hasil Kuis')
            ->assertSee('Kuis Menyusun CV')
            ->assertSee('<div class="display-4 fw-bold text-primary" dusk="result-score">33,33</div>', false)
            ->assertSee('<strong dusk="result-correct">1</strong>', false)
            ->assertSee('<strong dusk="result-incorrect">2</strong>', false)
            ->assertSeeInOrder([
                'Soal 1', 'Benar', 'Bagian pertama CV?', 'Jawabanmu', 'Data diri', 'Jawaban benar', 'Data diri',
                'Soal 2', 'Salah', 'Panjang CV ideal?', 'Jawabanmu', '5 halaman', 'Jawaban benar', '1 halaman',
                'Soal 3', 'Salah', 'Format file CV?', 'Jawabanmu', 'Tidak dijawab', 'Jawaban benar', 'PDF',
            ])
            ->assertSee(route('quizzes.show', $this->quiz), false)
            ->assertSee('Ulangi Kuis')
            ->assertSee(route('materials.show', $this->material), false);
    }

    public function test_result_without_answer_details_shows_note(): void
    {
        $attempt = QuizAttempt::create([
            'user_id' => $this->user->id,
            'quiz_id' => $this->quiz->id,
            'score' => 80,
            'correct_count' => 4,
            'incorrect_count' => 1,
            'started_at' => now()->subMinutes(10),
            'completed_at' => now(),
        ]);

        $this->actingAs($this->user)
            ->get(route('quizzes.result', $attempt))
            ->assertOk()
            ->assertSee('80')
            ->assertSee('Rincian jawaban tidak tersedia untuk percobaan ini.');
    }

    // --- Akses ---

    public function test_result_of_other_user_is_forbidden(): void
    {
        $this->completeVideo();
        $this->actingAs($this->user)->post(route('quizzes.submit', $this->quiz));
        $attempt = QuizAttempt::sole();

        $this->actingAs(User::factory()->create())
            ->get(route('quizzes.result', $attempt))
            ->assertForbidden();
    }

    public function test_guest_is_redirected_and_admin_is_forbidden(): void
    {
        $this->completeVideo();
        $this->actingAs($this->user)->post(route('quizzes.submit', $this->quiz));
        $attempt = QuizAttempt::sole();
        $this->post('/logout');

        $this->get(route('quizzes.show', $this->quiz))->assertRedirect('/login');
        $this->post(route('quizzes.submit', $this->quiz))->assertRedirect('/login');
        $this->get(route('quizzes.result', $attempt))->assertRedirect('/login');

        foreach ([User::factory()->admin()->create(), User::factory()->superAdmin()->create()] as $staff) {
            $this->actingAs($staff)->get(route('quizzes.show', $this->quiz))->assertForbidden();
            $this->actingAs($staff)->post(route('quizzes.submit', $this->quiz))->assertForbidden();
            $this->actingAs($staff)->get(route('quizzes.result', $attempt))->assertForbidden();
        }

        $this->assertSame(1, QuizAttempt::count());
    }

    public function test_unavailable_quiz_returns_404(): void
    {
        $this->completeVideo();

        $this->material->update(['is_published' => false]);
        $this->actingAs($this->user)->get(route('quizzes.show', $this->quiz))->assertNotFound();
        $this->actingAs($this->user)->post(route('quizzes.submit', $this->quiz))->assertNotFound();

        $this->material->update(['is_published' => true]);
        $this->material->course->update(['is_published' => false]);
        $this->actingAs($this->user)->get(route('quizzes.show', $this->quiz))->assertNotFound();

        $this->material->course->update(['is_published' => true]);
        $this->material->delete();
        $this->actingAs($this->user)->get(route('quizzes.show', $this->quiz))->assertNotFound();

        $this->material->restore();
        $this->quiz->delete();
        $this->actingAs($this->user)->get(route('quizzes.show', $this->quiz))->assertNotFound();

        $empty = Quiz::factory()->create(['material_id' => null]);
        $this->actingAs($this->user)->get(route('quizzes.show', $empty))->assertNotFound();

        $this->assertSame(0, QuizAttempt::count());
    }

    public function test_legacy_quiz_without_material_is_not_locked(): void
    {
        $legacy = Quiz::factory()->withQuestions(2, 2)->create(['material_id' => null, 'title' => 'Kuis Lama']);

        $this->actingAs($this->user)
            ->get(route('quizzes.show', $legacy))
            ->assertOk()
            ->assertSee('Kuis Lama');
    }

    // --- Tombol di detail materi ---

    public function test_material_page_shows_locked_button_until_video_completed(): void
    {
        $this->actingAs($this->user)
            ->get(route('materials.show', $this->material))
            ->assertOk()
            ->assertSee('Mulai Kuis')
            ->assertSee('Selesaikan video untuk membuka kuis.')
            ->assertSee('disabled aria-describedby="quizLockedHelp" dusk="quiz-button"', false)
            ->assertDontSee('href="'.route('quizzes.show', $this->quiz).'"', false);
    }

    public function test_material_page_links_to_quiz_and_shows_last_score(): void
    {
        $this->completeVideo();

        $this->actingAs($this->user)
            ->get(route('materials.show', $this->material))
            ->assertOk()
            ->assertSee('href="'.route('quizzes.show', $this->quiz).'"', false)
            ->assertDontSee('Selesaikan video untuk membuka kuis.')
            ->assertDontSee('Nilai terakhir');

        $this->actingAs($this->user)->post(route('quizzes.submit', $this->quiz), ['answers' => $this->answers([0 => 'Hobi'])]);
        $this->actingAs($this->user)->post(route('quizzes.submit', $this->quiz), [
            'answers' => $this->answers([0 => 'Data diri', 1 => '1 halaman', 2 => 'PDF']),
        ]);
        $latest = QuizAttempt::latest('id')->first();

        $this->actingAs($this->user)
            ->get(route('materials.show', $this->material))
            ->assertSee('Nilai terakhir: <strong class="text-body">100</strong>', false)
            ->assertSee(route('quizzes.result', $latest), false);
    }

    public function test_guest_sees_quiz_button_and_admin_does_not(): void
    {
        $this->get(route('materials.show', $this->material))
            ->assertOk()
            ->assertSee('dusk="quiz-button"', false)
            ->assertSee('href="'.route('quizzes.show', $this->quiz).'"', false);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('materials.show', $this->material))
            ->assertOk()
            ->assertDontSee('dusk="quiz-button"', false);
    }
}
