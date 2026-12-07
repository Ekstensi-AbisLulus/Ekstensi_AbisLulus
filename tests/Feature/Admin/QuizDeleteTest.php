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
 * PBI-17 Hapus kuis (PRD §7 F5): soft delete, riwayat pengguna tetap utuh.
 */
class QuizDeleteTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $participant;

    private LearningMaterial $material;

    private Quiz $quiz;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        $this->admin = User::factory()->admin()->create();
        $course = Course::factory()->create(['admin_id' => $this->admin->id, 'title' => 'Siap Kerja']);
        $this->material = LearningMaterial::factory()->forCourse($course, 1)->create(['title' => 'Menyusun CV']);
        $this->quiz = Quiz::factory()->withQuestions(2, 3)->create([
            'material_id' => $this->material->id,
            'created_by' => $this->admin->id,
            'title' => 'Kuis Menyusun CV',
        ]);

        $this->participant = User::factory()->create();
        MaterialProgress::factory()->completed()->create(['user_id' => $this->participant->id, 'material_id' => $this->material->id]);
    }

    /**
     * Peserta mengerjakan kuis lewat alur F1 dengan semua jawaban benar (nilai 100).
     */
    private function attempt(): QuizAttempt
    {
        $answers = $this->quiz->questions()->with('options')->get()
            ->mapWithKeys(fn (Question $question) => [$question->id => $question->options->firstWhere('is_correct', true)->id])
            ->all();

        $this->actingAs($this->participant)
            ->post(route('quizzes.submit', $this->quiz), ['answers' => $answers])
            ->assertSessionHasNoErrors();

        return QuizAttempt::latest('id')->firstOrFail();
    }

    private function destroy(?User $as = null)
    {
        return $this->actingAs($as ?? $this->admin)
            ->from(route('admin.quizzes.index'))
            ->delete(route('admin.quizzes.destroy', $this->quiz));
    }

    // --- Tombol & modal ---

    public function test_delete_button_and_modal_are_shown_on_index_and_detail(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.quizzes.index'))
            ->assertOk()
            ->assertSee('dusk="quiz-delete-'.$this->quiz->id.'"', false)
            ->assertSee('id="deleteQuizModal-'.$this->quiz->id.'"', false)
            ->assertSee("Hapus kuis <strong>'Kuis Menyusun CV'</strong>?", false)
            ->assertSee(route('admin.quizzes.destroy', $this->quiz), false)
            ->assertSee('Batal')
            ->assertDontSee('Kuis sudah dikerjakan');

        $this->actingAs($this->admin)
            ->get(route('admin.quizzes.show', $this->quiz))
            ->assertOk()
            ->assertSee('dusk="quiz-delete-button"', false)
            ->assertSee('id="deleteQuizModal"', false)
            ->assertSee("Hapus kuis <strong>'Kuis Menyusun CV'</strong>?", false);
    }

    public function test_modal_mentions_attempts_when_quiz_was_taken(): void
    {
        $this->attempt();
        $this->attempt();

        $this->actingAs($this->admin)
            ->get(route('admin.quizzes.index'))
            ->assertSee('Kuis sudah dikerjakan 2 kali. Nilai pengguna tetap tersimpan di riwayat.');

        $this->actingAs($this->admin)
            ->get(route('admin.quizzes.show', $this->quiz))
            ->assertSee('Kuis sudah dikerjakan 2 kali. Nilai pengguna tetap tersimpan di riwayat.');
    }

    // --- Hapus ---

    public function test_owner_can_soft_delete_and_history_data_is_kept(): void
    {
        $attempt = $this->attempt();
        $counts = [Question::count(), AnswerOption::count(), QuizAttempt::count(), QuizAnswer::count()];
        $this->assertSame([2, 6, 1, 2], $counts);

        $this->destroy()
            ->assertRedirect(route('admin.quizzes.index'))
            ->assertSessionHas('success', 'Kuis berhasil dihapus.');

        $this->assertSoftDeleted('quizzes', ['id' => $this->quiz->id]);
        $this->assertSame($counts, [Question::count(), AnswerOption::count(), QuizAttempt::count(), QuizAnswer::count()]);
        $this->assertSame(0, Question::onlyTrashed()->count(), 'soal tidak ikut dihapus');
        $this->assertSame('100.00', $attempt->fresh()->score);

        $this->actingAs($this->admin)
            ->get(route('admin.quizzes.index'))
            ->assertSee('Kuis berhasil dihapus.')
            ->assertDontSee('Kuis Menyusun CV')
            ->assertSee('Belum ada kuis');
    }

    public function test_other_admin_is_forbidden_and_super_admin_is_allowed(): void
    {
        $this->destroy(User::factory()->admin()->create())->assertForbidden();
        $this->assertNotSoftDeleted('quizzes', ['id' => $this->quiz->id]);

        $this->destroy(User::factory()->superAdmin()->create())
            ->assertRedirect(route('admin.quizzes.index'))
            ->assertSessionHas('success', 'Kuis berhasil dihapus.');
        $this->assertSoftDeleted('quizzes', ['id' => $this->quiz->id]);
    }

    public function test_regular_user_is_forbidden_and_guest_redirected(): void
    {
        $this->destroy($this->participant)->assertForbidden();

        $this->post('/logout');
        $this->delete(route('admin.quizzes.destroy', $this->quiz))->assertRedirect('/login');

        $this->assertNotSoftDeleted('quizzes', ['id' => $this->quiz->id]);
    }

    public function test_deleted_quiz_cannot_be_deleted_again(): void
    {
        $this->destroy();
        $this->destroy()->assertNotFound();
    }

    // --- Setelah dihapus ---

    public function test_deleted_quiz_is_hidden_from_users(): void
    {
        $attempt = $this->attempt();
        $this->destroy();

        $this->actingAs($this->participant)
            ->get(route('materials.show', $this->material))
            ->assertOk()
            ->assertDontSee('dusk="quiz-button"', false)
            ->assertDontSee('Mulai Kuis');

        $this->actingAs($this->participant)->get(route('quizzes.show', $this->quiz))->assertNotFound();
        $this->actingAs($this->participant)->post(route('quizzes.submit', $this->quiz))->assertNotFound();
        $this->assertSame(1, QuizAttempt::count());

        // Hasil percobaan lama tetap bisa dibuka, tanpa tombol ulangi.
        $this->actingAs($this->participant)
            ->get(route('quizzes.result', $attempt))
            ->assertOk()
            ->assertSee('Kuis Menyusun CV')
            ->assertSee('dusk="result-score">100</div>', false)
            ->assertDontSee('Ulangi Kuis');
    }

    public function test_user_history_still_shows_score_of_deleted_quiz(): void
    {
        $this->attempt();
        $this->destroy();

        $this->actingAs($this->participant)
            ->get(route('profile.history.elearning'))
            ->assertOk()
            ->assertSee('Menyusun CV')
            ->assertSee('dusk="score-badge"', false)
            ->assertSee('>100</span>', false)
            ->assertSee('Kuis Menyusun CV')
            ->assertDontSee('Belum dikerjakan');
    }

    public function test_new_quiz_can_be_created_for_same_material(): void
    {
        $this->destroy();

        $this->actingAs($this->admin)
            ->get(route('admin.quizzes.create'))
            ->assertOk()
            ->assertSee('Siap Kerja — Menyusun CV');

        $this->actingAs($this->admin)
            ->post(route('admin.quizzes.store'), [
                'material_id' => $this->material->id,
                'title' => 'Kuis CV Versi Baru',
                'questions' => [[
                    'text' => 'Apa isi bagian pertama CV?',
                    'options' => [['text' => 'Data diri'], ['text' => 'Hobi']],
                    'correct' => '0',
                ]],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.quizzes.index'));

        $this->assertSame(1, $this->material->quizzes()->count());
        $this->assertSame('Kuis CV Versi Baru', $this->material->quizzes()->first()->title);
        $this->assertSame(2, Quiz::withTrashed()->where('material_id', $this->material->id)->count());
    }
}
