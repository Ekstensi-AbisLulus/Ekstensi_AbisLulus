<?php

namespace Tests\Feature\Admin;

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
 * PBI-16 Update kuis (PRD §7 F5). Riwayat nilai tidak boleh rusak.
 */
class QuizUpdateTest extends TestCase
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
        $course = Course::factory()->create(['admin_id' => $this->admin->id, 'title' => 'Siap Kerja']);
        $this->material = LearningMaterial::factory()->forCourse($course, 1)->create(['title' => 'Menyusun CV']);
        $this->quiz = Quiz::factory()->create([
            'material_id' => $this->material->id,
            'created_by' => $this->admin->id,
            'title' => 'Kuis Lama',
            'description' => 'Deskripsi lama.',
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
     * Payload yang mencerminkan isi kuis saat ini (tanpa perubahan).
     *
     * @return array<string, mixed>
     */
    private function currentPayload(): array
    {
        return [
            'material_id' => $this->quiz->material_id,
            'title' => $this->quiz->title,
            'description' => $this->quiz->description,
            'questions' => array_map(fn (Question $question) => [
                'id' => $question->id,
                'text' => $question->question_text,
                'options' => $question->options->map(fn ($option) => ['text' => $option->option_text])->all(),
                'correct' => (string) $question->options->search(fn ($option) => $option->is_correct),
            ], $this->questions),
        ];
    }

    private function update(array $payload, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->admin)
            ->from(route('admin.quizzes.edit', $this->quiz))
            ->put(route('admin.quizzes.update', $this->quiz), $payload);
    }

    /**
     * Pengguna mengerjakan kuis lewat alur F1 (jawab soal 1 benar, soal 2 salah, soal 3 benar).
     */
    private function attemptQuiz(): QuizAttempt
    {
        $user = User::factory()->create();
        MaterialProgress::factory()->completed()->create(['user_id' => $user->id, 'material_id' => $this->material->id]);

        $this->actingAs($user)->post(route('quizzes.submit', $this->quiz), ['answers' => [
            $this->questions[0]->id => $this->questions[0]->options[1]->id,
            $this->questions[1]->id => $this->questions[1]->options[1]->id,
            $this->questions[2]->id => $this->questions[2]->options[0]->id,
        ]]);

        return QuizAttempt::latest('id')->firstOrFail();
    }

    // --- Form edit ---

    public function test_edit_form_is_prefilled(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.quizzes.edit', $this->quiz))
            ->assertOk()
            ->assertSee('Ubah Kuis')
            ->assertSee('value="Kuis Lama"', false)
            ->assertSee('Deskripsi lama.')
            ->assertSee('<option value="'.$this->material->id.'" selected>Siap Kerja — Menyusun CV</option>', false)
            ->assertSee('name="questions[0][id]" value="'.$this->questions[0]->id.'"', false)
            ->assertSee('name="questions[2][id]" value="'.$this->questions[2]->id.'"', false)
            ->assertSee('Bagian pertama CV?')
            ->assertSee('value="Data diri"', false)
            ->assertSee('name="questions[0][correct]" value="1" checked', false)
            ->assertSee('name="questions[1][correct]" value="0" checked', false)
            ->assertSee('Simpan Perubahan')
            ->assertSee(route('admin.quizzes.update', $this->quiz), false)
            ->assertSee('name="_method" value="PUT"', false)
            ->assertDontSee('dusk="quiz-attempts-info"', false);
    }

    public function test_edit_form_shows_attempts_info(): void
    {
        $this->attemptQuiz();
        $this->attemptQuiz();

        $this->actingAs($this->admin)
            ->get(route('admin.quizzes.edit', $this->quiz))
            ->assertOk()
            ->assertSee('Kuis ini sudah dikerjakan 2 kali. Perubahan hanya berlaku untuk percobaan berikutnya.');
    }

    // --- Perubahan dasar ---

    public function test_title_and_description_can_be_updated(): void
    {
        $payload = ['title' => 'Kuis Baru', 'description' => 'Deskripsi baru.'] + $this->currentPayload();

        $this->update($payload)
            ->assertRedirect(route('admin.quizzes.show', $this->quiz))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Kuis berhasil diperbarui.');

        $this->quiz->refresh();
        $this->assertSame('Kuis Baru', $this->quiz->title);
        $this->assertSame('Deskripsi baru.', $this->quiz->description);
        // Soal yang tidak berubah tetap baris yang sama.
        $this->assertSame(collect($this->questions)->pluck('id')->all(), $this->quiz->questions()->pluck('id')->all());
    }

    public function test_question_can_be_added(): void
    {
        $payload = $this->currentPayload();
        $payload['questions'][] = [
            'text' => 'Soal tambahan?',
            'options' => [['text' => 'Ya'], ['text' => 'Tidak']],
            'correct' => '1',
        ];

        $this->update($payload)->assertSessionHasNoErrors();

        $questions = $this->quiz->questions()->with('options')->get();
        $this->assertCount(4, $questions);
        $this->assertSame('Soal tambahan?', $questions[3]->question_text);
        $this->assertSame(4, $questions[3]->sort_order);
        $this->assertSame(['Tidak'], $questions[3]->options->where('is_correct', true)->pluck('option_text')->values()->all());
    }

    public function test_unanswered_question_removed_from_form_is_deleted_permanently(): void
    {
        $payload = $this->currentPayload();
        unset($payload['questions'][1]);
        $payload['questions'] = array_values($payload['questions']);

        $this->update($payload)->assertSessionHasNoErrors();

        $this->assertNull(Question::withTrashed()->find($this->questions[1]->id));
        $this->assertSame(0, AnswerOption::where('question_id', $this->questions[1]->id)->count());
        $this->assertSame(
            [[$this->questions[0]->id, 1], [$this->questions[2]->id, 2]],
            $this->quiz->questions()->get()->map(fn ($q) => [$q->id, $q->sort_order])->all(),
        );
    }

    public function test_answer_key_of_unanswered_question_is_updated_in_place(): void
    {
        $payload = $this->currentPayload();
        $payload['questions'][0]['correct'] = '2';
        $payload['questions'][0]['text'] = 'Bagian pertama CV adalah?';

        $this->update($payload)->assertSessionHasNoErrors();

        $question = Question::with('options')->find($this->questions[0]->id);
        $this->assertNotNull($question, 'id soal tetap sama');
        $this->assertSame('Bagian pertama CV adalah?', $question->question_text);
        $this->assertSame(['Gaji'], $question->options->where('is_correct', true)->pluck('option_text')->values()->all());
        $this->assertSame(1, $question->options->where('is_correct', true)->count());
        $this->assertSame(0, Question::onlyTrashed()->count());
    }

    public function test_reordering_only_updates_sort_order(): void
    {
        $payload = $this->currentPayload();
        $payload['questions'] = array_reverse($payload['questions']);
        $optionIds = AnswerOption::orderBy('id')->pluck('id')->all();

        $this->update($payload)->assertSessionHasNoErrors();

        $this->assertSame(
            [$this->questions[2]->id, $this->questions[1]->id, $this->questions[0]->id],
            $this->quiz->questions()->pluck('id')->all(),
        );
        $this->assertSame($optionIds, AnswerOption::orderBy('id')->pluck('id')->all(), 'opsi tidak dibuat ulang');
    }

    // --- Riwayat nilai tidak berubah ---

    public function test_editing_attempted_quiz_keeps_scores_and_old_answers(): void
    {
        $attempt = $this->attemptQuiz();
        $before = $attempt->only(['score', 'correct_count', 'incorrect_count']);
        $answersBefore = QuizAnswer::count();
        $this->assertSame(3, $answersBefore);

        $payload = $this->currentPayload();
        // Soal 1: teks & kunci diubah. Soal 2: dihapus dari form. Soal baru ditambah.
        $payload['questions'][0]['text'] = 'Bagian pertama CV (versi baru)?';
        $payload['questions'][0]['correct'] = '0';
        unset($payload['questions'][1]);
        $payload['questions'][] = ['text' => 'Soal baru?', 'options' => [['text' => 'A'], ['text' => 'B']], 'correct' => '0'];
        $payload['questions'] = array_values($payload['questions']);

        $this->update($payload)->assertSessionHasNoErrors();

        // Nilai & jawaban percobaan lama tidak berubah.
        $attempt->refresh();
        $this->assertSame($before, $attempt->only(['score', 'correct_count', 'incorrect_count']));
        $this->assertSame($answersBefore, QuizAnswer::count());

        // Teks soal lama tetap terbaca dari QuizAnswer.
        $answers = $attempt->answers()->with('question.options', 'selectedOption')->get()->keyBy('question_id');
        $this->assertSame('Bagian pertama CV?', $answers[$this->questions[0]->id]->question->question_text);
        $this->assertSame('Panjang CV ideal?', $answers[$this->questions[1]->id]->question->question_text);
        $this->assertSame('Data diri', $answers[$this->questions[0]->id]->selectedOption->option_text);

        // Soal lama di-soft-delete, opsinya utuh.
        $this->assertSoftDeleted('questions', ['id' => $this->questions[0]->id]);
        $this->assertSoftDeleted('questions', ['id' => $this->questions[1]->id]);
        $this->assertSame(3, AnswerOption::where('question_id', $this->questions[0]->id)->count());
        $this->assertTrue(AnswerOption::where('question_id', $this->questions[0]->id)->where('option_text', 'Data diri')->value('is_correct'));

        // Soal aktif: versi baru soal 1, soal 3 (tidak berubah, baris sama), soal baru.
        $active = $this->quiz->questions()->with('options')->get();
        $this->assertCount(3, $active);
        $this->assertSame(['Bagian pertama CV (versi baru)?', 'Format file CV?', 'Soal baru?'], $active->pluck('question_text')->all());
        $this->assertNotSame($this->questions[0]->id, $active[0]->id);
        $this->assertSame($this->questions[2]->id, $active[1]->id);
        $this->assertSame(['Hobi'], $active[0]->options->where('is_correct', true)->pluck('option_text')->values()->all());
        $this->assertSame(3, $this->quiz->fresh()->loadCount('questions')->questions_count);

        // Halaman hasil percobaan lama masih menampilkan soal versi lama.
        $this->actingAs($attempt->user)
            ->get(route('quizzes.result', $attempt))
            ->assertOk()
            ->assertSee('Bagian pertama CV?')
            ->assertSee('Panjang CV ideal?')
            ->assertDontSee('versi baru');
    }

    public function test_unchanged_attempted_question_is_kept_as_is(): void
    {
        $this->attemptQuiz();

        $this->update(['title' => 'Judul Saja Berubah'] + $this->currentPayload())->assertSessionHasNoErrors();

        $this->assertSame(0, Question::onlyTrashed()->count());
        $this->assertSame(3, $this->quiz->questions()->count());
    }

    // --- Validasi ---

    public function test_question_id_from_other_quiz_is_rejected(): void
    {
        $other = Quiz::factory()->withQuestions(1, 2)->create(['created_by' => $this->admin->id]);
        $payload = $this->currentPayload();
        $payload['questions'][0]['id'] = $other->questions()->first()->id;

        $this->update($payload)
            ->assertRedirect(route('admin.quizzes.edit', $this->quiz))
            ->assertSessionHasErrors(['questions' => 'Data soal tidak valid. Muat ulang halaman lalu coba lagi.']);

        $this->assertSame('Bagian pertama CV?', $this->questions[0]->fresh()->question_text);
        $this->assertSame(1, $other->questions()->count());
    }

    public function test_duplicate_question_id_is_rejected(): void
    {
        $payload = $this->currentPayload();
        $payload['questions'][1]['id'] = $this->questions[0]->id;

        $this->update($payload)->assertSessionHasErrors('questions');
        $this->assertSame(3, $this->quiz->questions()->count());
    }

    public function test_pbi14_rules_still_apply(): void
    {
        $payload = ['title' => 'Tidak Tersimpan'] + $this->currentPayload();
        unset($payload['questions'][1]['correct']);

        $this->update($payload)->assertSessionHasErrors(['questions.1.correct' => 'Soal 2: pilih satu jawaban benar.']);

        $this->assertSame('Kuis Lama', $this->quiz->fresh()->title);
    }

    // --- Materi ---

    public function test_material_rules_only_apply_when_material_changes(): void
    {
        $withQuiz = LearningMaterial::factory()->create(['admin_id' => $this->admin->id]);
        Quiz::factory()->create(['material_id' => $withQuiz->id, 'created_by' => $this->admin->id]);
        $foreign = LearningMaterial::factory()->create();
        $free = LearningMaterial::factory()->create(['admin_id' => $this->admin->id]);

        $this->update(['material_id' => $withQuiz->id] + $this->currentPayload())
            ->assertSessionHasErrors(['material_id' => 'Materi ini sudah memiliki kuis aktif.']);

        $this->update(['material_id' => $foreign->id] + $this->currentPayload())
            ->assertSessionHasErrors(['material_id' => 'Materi tidak valid.']);

        $this->update(['material_id' => ''] + $this->currentPayload())
            ->assertSessionHasErrors(['material_id' => 'Materi wajib dipilih.']);

        $this->update(['material_id' => $free->id] + $this->currentPayload())->assertSessionHasNoErrors();
        $this->assertSame($free->id, $this->quiz->fresh()->material_id);
    }

    public function test_current_material_is_offered_even_if_it_already_has_this_quiz(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.quizzes.edit', $this->quiz))
            ->assertSee('Siap Kerja — Menyusun CV');

        // Materi yang sudah dihapus tetap bisa dipertahankan.
        $this->material->delete();

        $this->actingAs($this->admin)
            ->get(route('admin.quizzes.edit', $this->quiz))
            ->assertSee('Siap Kerja — Menyusun CV (materi dihapus)');

        $this->update(['title' => 'Tetap'] + $this->currentPayload())->assertSessionHasNoErrors();
    }

    public function test_legacy_quiz_without_material_can_stay_empty(): void
    {
        $this->quiz->update(['material_id' => null]);

        $this->actingAs($this->admin)
            ->get(route('admin.quizzes.edit', $this->quiz))
            ->assertOk()
            ->assertSee('— Tanpa materi (kuis lama) —');

        $this->update(['material_id' => '', 'title' => 'Kuis Lama Diubah'] + $this->currentPayload())
            ->assertSessionHasNoErrors();

        $this->quiz->refresh();
        $this->assertNull($this->quiz->material_id);
        $this->assertSame('Kuis Lama Diubah', $this->quiz->title);
    }

    // --- Akses ---

    public function test_other_admin_and_super_admin_are_forbidden(): void
    {
        $other = User::factory()->admin()->create();

        $this->actingAs($other)->get(route('admin.quizzes.edit', $this->quiz))->assertForbidden();
        $this->update(['title' => 'Dibajak'] + $this->currentPayload(), $other)->assertForbidden();
        $this->assertSame('Kuis Lama', $this->quiz->fresh()->title);

        $superAdmin = User::factory()->superAdmin()->create();
        $this->actingAs($superAdmin)->get(route('admin.quizzes.show', $this->quiz))->assertOk();
        $this->actingAs($superAdmin)->get(route('admin.quizzes.edit', $this->quiz))->assertForbidden();
        $this->update(['title' => 'Diubah Super Admin'] + $this->currentPayload(), $superAdmin)->assertForbidden();
        $this->assertSame('Kuis Lama', $this->quiz->fresh()->title);
        $this->assertSame($this->admin->id, $this->quiz->fresh()->created_by);
    }

    public function test_regular_user_is_forbidden_and_guest_redirected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('admin.quizzes.edit', $this->quiz))->assertForbidden();
        $this->update($this->currentPayload(), $user)->assertForbidden();

        $this->post('/logout');
        $this->get(route('admin.quizzes.edit', $this->quiz))->assertRedirect('/login');
        $this->put(route('admin.quizzes.update', $this->quiz), $this->currentPayload())->assertRedirect('/login');
    }
}
