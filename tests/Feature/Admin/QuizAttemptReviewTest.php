<?php

namespace Tests\Feature\Admin;

use App\Models\Course;
use App\Models\LearningMaterial;
use App\Models\MaterialProgress;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * PBI-41 Lihat jawaban peserta kuis (hanya baca).
 */
class QuizAttemptReviewTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private LearningMaterial $material;

    private Quiz $quiz;

    /** @var list<Question> */
    private array $questions = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        $this->admin = User::factory()->admin()->create();
        $course = Course::factory()->create(['admin_id' => $this->admin->id]);
        $this->material = LearningMaterial::factory()->forCourse($course, 1)->create();
        $this->quiz = Quiz::factory()->create([
            'material_id' => $this->material->id,
            'created_by' => $this->admin->id,
            'title' => 'Kuis Menyusun CV',
        ]);

        foreach ([
            ['Bagian pertama CV?', ['Hobi', 'Data diri', 'Gaji'], 1],
            ['Panjang CV ideal?', ['1 halaman', '5 halaman'], 0],
            ['Format file CV?', ['PDF', 'EXE'], 0],
        ] as $i => [$text, $options, $correct]) {
            $question = $this->quiz->questions()->create(['question_text' => $text, 'sort_order' => $i + 1]);
            foreach ($options as $j => $option) {
                $question->options()->create(['option_text' => $option, 'is_correct' => $j === $correct, 'sort_order' => $j + 1]);
            }
            $this->questions[] = $question->load('options');
        }
    }

    /**
     * Peserta mengerjakan lewat alur F1. $choices: indeks soal => teks opsi yang dipilih.
     *
     * @param  array<int, string>  $choices
     */
    private function attempt(User $user, array $choices): QuizAttempt
    {
        if (! $user->hasCompletedMaterial($this->material)) {
            MaterialProgress::factory()->completed()->create(['user_id' => $user->id, 'material_id' => $this->material->id]);
        }

        $answers = [];
        foreach ($choices as $index => $text) {
            $answers[$this->questions[$index]->id] = $this->questions[$index]->options->firstWhere('option_text', $text)->id;
        }

        $this->actingAs($user)->post(route('quizzes.submit', $this->quiz), ['answers' => $answers])->assertSessionHasNoErrors();

        return QuizAttempt::latest('id')->firstOrFail();
    }

    private function participant(string $name): User
    {
        return User::factory()->create(['name' => $name]);
    }

    // --- Daftar percobaan di detail kuis ---

    public function test_attempt_list_shows_participants_numbers_and_scores(): void
    {
        $budi = $this->participant('Budi Santoso');
        $first = $this->attempt($budi, [0 => 'Hobi']);
        $second = $this->attempt($budi, [0 => 'Data diri', 1 => '1 halaman', 2 => 'PDF']);
        $sari = $this->participant('Sari Wulan');
        $sariAttempt = $this->attempt($sari, [0 => 'Data diri', 1 => '5 halaman']);
        QuizAttempt::create([
            'user_id' => $this->participant('Belum Selesai')->id, 'quiz_id' => $this->quiz->id,
            'score' => 0, 'correct_count' => 0, 'incorrect_count' => 0, 'started_at' => now(),
        ]);

        $response = $this->actingAs($this->admin)
            ->get(route('admin.quizzes.show', $this->quiz))
            ->assertOk()
            ->assertSee('Daftar Percobaan')
            ->assertSeeInOrder(['Sari Wulan', 'ke-1', '33,33', '1 benar', '2 salah'])
            ->assertSeeInOrder(['Budi Santoso', 'ke-2', '100', '3 benar', '0 salah'])
            ->assertSeeInOrder(['Budi Santoso', 'ke-1', '0', '0 benar', '3 salah'])
            ->assertSee(route('admin.quizzes.attempts.show', [$this->quiz, $second]), false)
            ->assertSee(route('admin.quizzes.attempts.show', [$this->quiz, $first]), false)
            ->assertSee('Lihat Jawaban')
            ->assertDontSee('Belum Selesai')
            ->assertDontSee($budi->email);

        $this->assertNotNull($sariAttempt);
        $this->assertSame(3, substr_count($response->getContent(), 'dusk="attempt-row-'));
    }

    public function test_attempt_list_search_and_empty_states(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.quizzes.show', $this->quiz))
            ->assertSee('Belum ada percobaan')
            ->assertDontSee('dusk="attempts-table"', false);

        $this->attempt($this->participant('Budi Santoso'), [0 => 'Hobi']);
        $this->attempt($this->participant('Sari Wulan'), [0 => 'Hobi']);

        $this->actingAs($this->admin)
            ->get(route('admin.quizzes.show', [$this->quiz, 'search' => 'sari']))
            ->assertSee('Sari Wulan')
            ->assertDontSee('Budi Santoso');

        $this->actingAs($this->admin)
            ->get(route('admin.quizzes.show', [$this->quiz, 'search' => 'tidak-ada']))
            ->assertSee('Peserta tidak ditemukan')
            ->assertSee('tidak-ada');
    }

    public function test_attempt_list_is_paginated_and_keeps_search(): void
    {
        $user = $this->participant('Peserta Rajin');
        MaterialProgress::factory()->completed()->create(['user_id' => $user->id, 'material_id' => $this->material->id]);
        for ($i = 0; $i < 12; $i++) {
            QuizAttempt::create([
                'user_id' => $user->id, 'quiz_id' => $this->quiz->id, 'score' => $i, 'correct_count' => 0,
                'incorrect_count' => 3, 'started_at' => now()->subMinutes(30 - $i), 'completed_at' => now()->subMinutes(20 - $i),
            ]);
        }

        $response = $this->actingAs($this->admin)
            ->get(route('admin.quizzes.show', [$this->quiz, 'search' => 'Rajin']))
            ->assertOk()
            ->assertSee('ke-12')
            ->assertDontSee('ke-2<', false)
            ->assertSee('search=Rajin&amp;page=2', false);

        $this->assertSame(10, substr_count($response->getContent(), 'dusk="attempt-row-'));

        $this->actingAs($this->admin)
            ->get(route('admin.quizzes.show', [$this->quiz, 'search' => 'Rajin', 'page' => 2]))
            ->assertSee('ke-1<', false)
            ->assertSee('ke-2<', false);
    }

    public function test_attempt_list_has_no_n_plus_one(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->admin)->get(route('admin.quizzes.show', $this->quiz))->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        foreach (range(1, 3) as $i) {
            $this->attempt($this->participant("Peserta {$i}"), [0 => 'Hobi']);
        }
        $count(); // pemanasan: profil pengguna login dimuat sekali untuk sidebar
        $few = $count();

        foreach (range(4, 8) as $i) {
            $this->attempt($this->participant("Peserta {$i}"), [0 => 'Hobi']);
        }

        $this->assertSame($few, $count());
    }

    // --- Detail jawaban ---

    public function test_attempt_detail_shows_choices_keys_and_unanswered(): void
    {
        $budi = $this->participant('Budi Santoso');
        $this->attempt($budi, [0 => 'Hobi']);
        $attempt = $this->attempt($budi, [0 => 'Data diri', 1 => '5 halaman']);

        $response = $this->actingAs($this->admin)
            ->get(route('admin.quizzes.attempts.show', [$this->quiz, $attempt]))
            ->assertOk()
            ->assertSee('Jawaban Peserta')
            ->assertSee('Budi Santoso')
            ->assertSee('Percobaan ke-2')
            ->assertSee('dusk="attempt-score">33,33</span>', false)
            ->assertSee('dusk="attempt-correct">1</span>', false)
            ->assertSee('dusk="attempt-incorrect">2</span>', false)
            ->assertSee($attempt->completed_at->format('d M Y, H:i'))
            ->assertSeeInOrder([
                'Soal 1', 'Benar', 'Bagian pertama CV?', 'Hobi', 'Data diri', 'Pilihan peserta', 'Kunci', 'Gaji',
                'Soal 2', 'Salah', 'Panjang CV ideal?', '1 halaman', 'Kunci', '5 halaman', 'Pilihan peserta',
                'Soal 3', 'Tidak dijawab', 'Salah', 'Format file CV?', 'PDF', 'Kunci', 'EXE',
            ])
            ->assertDontSee($budi->email);

        $html = $response->getContent();
        $this->assertSame(2, substr_count($html, 'dusk="chosen-option"'));
        $this->assertSame(3, substr_count($html, 'dusk="key-option"'));
        $this->assertSame(1, substr_count($html, 'Tidak dijawab'));
    }

    public function test_attempt_detail_uses_stored_score(): void
    {
        $attempt = $this->attempt($this->participant('Budi'), [0 => 'Data diri']);
        $attempt->forceFill(['score' => 55.5, 'correct_count' => 7, 'incorrect_count' => 9])->save();

        $this->actingAs($this->admin)
            ->get(route('admin.quizzes.attempts.show', [$this->quiz, $attempt]))
            ->assertSee('dusk="attempt-score">55,5</span>', false)
            ->assertSee('dusk="attempt-correct">7</span>', false)
            ->assertSee('dusk="attempt-incorrect">9</span>', false);

        $this->assertSame('55.50', $attempt->fresh()->score);
    }

    public function test_question_edited_after_attempt_shows_old_version(): void
    {
        $attempt = $this->attempt($this->participant('Budi'), [0 => 'Data diri', 1 => '1 halaman', 2 => 'PDF']);

        // Admin mengubah soal 1 (teks & opsi) dan menghapus soal 2 lewat PBI-16.
        $this->actingAs($this->admin)->put(route('admin.quizzes.update', $this->quiz), [
            'material_id' => $this->material->id,
            'title' => $this->quiz->title,
            'questions' => [
                ['id' => $this->questions[0]->id, 'text' => 'Versi baru soal pertama?', 'options' => [['text' => 'Opsi baru A'], ['text' => 'Opsi baru B']], 'correct' => '0'],
                ['id' => $this->questions[2]->id, 'text' => 'Format file CV?', 'options' => [['text' => 'PDF'], ['text' => 'EXE']], 'correct' => '0'],
            ],
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->admin)
            ->get(route('admin.quizzes.attempts.show', [$this->quiz, $attempt]))
            ->assertOk()
            ->assertSeeInOrder(['Bagian pertama CV?', 'Hobi', 'Data diri', 'Gaji', 'Panjang CV ideal?', 'Format file CV?'])
            ->assertSee('Soal ini sudah diubah atau dihapus setelah percobaan.')
            ->assertDontSee('Versi baru soal pertama?')
            ->assertDontSee('Opsi baru A')
            ->assertSee('dusk="attempt-score">100</span>', false);
    }

    public function test_attempt_without_answer_rows_does_not_error(): void
    {
        $attempt = QuizAttempt::create([
            'user_id' => $this->participant('Peserta Seed')->id, 'quiz_id' => $this->quiz->id, 'score' => 80,
            'correct_count' => 4, 'incorrect_count' => 1, 'started_at' => now()->subMinutes(15), 'completed_at' => now()->subMinutes(5),
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.quizzes.attempts.show', [$this->quiz, $attempt]))
            ->assertOk()
            ->assertSee('Peserta Seed')
            ->assertSee('dusk="attempt-score">80</span>', false)
            ->assertSee('Rincian jawaban tidak tersedia untuk percobaan ini.');
    }

    // --- Akses ---

    public function test_owner_and_super_admin_can_view(): void
    {
        $attempt = $this->attempt($this->participant('Budi'), [0 => 'Hobi']);

        $this->actingAs($this->admin)->get(route('admin.quizzes.attempts.show', [$this->quiz, $attempt]))->assertOk();
        $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('admin.quizzes.attempts.show', [$this->quiz, $attempt]))
            ->assertOk()
            ->assertSee('Budi');
    }

    public function test_other_admin_user_and_guest_are_blocked(): void
    {
        $participant = $this->participant('Budi');
        $attempt = $this->attempt($participant, [0 => 'Hobi']);
        $url = route('admin.quizzes.attempts.show', [$this->quiz, $attempt]);

        $this->actingAs(User::factory()->admin()->create())->get($url)->assertForbidden();
        $this->actingAs($participant)->get($url)->assertForbidden();

        $this->post('/logout');
        $this->get($url)->assertRedirect('/login');
    }

    public function test_attempt_from_other_quiz_or_unfinished_returns_404(): void
    {
        $otherQuiz = Quiz::factory()->withQuestions(1, 2)->create(['created_by' => $this->admin->id]);
        $foreign = QuizAttempt::create([
            'user_id' => $this->participant('Lain')->id, 'quiz_id' => $otherQuiz->id, 'score' => 50,
            'correct_count' => 1, 'incorrect_count' => 1, 'started_at' => now(), 'completed_at' => now(),
        ]);
        $unfinished = QuizAttempt::create([
            'user_id' => $this->participant('Belum')->id, 'quiz_id' => $this->quiz->id, 'score' => 0,
            'correct_count' => 0, 'incorrect_count' => 0, 'started_at' => now(),
        ]);

        $this->actingAs($this->admin)->get(route('admin.quizzes.attempts.show', [$this->quiz, $foreign]))->assertNotFound();
        $this->actingAs($this->admin)->get(route('admin.quizzes.attempts.show', [$this->quiz, $unfinished]))->assertNotFound();
        $this->actingAs($this->admin)->get(route('admin.quizzes.attempts.show', [$otherQuiz, $foreign]))->assertOk();
    }
}
