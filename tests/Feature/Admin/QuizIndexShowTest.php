<?php

namespace Tests\Feature\Admin;

use App\Models\Course;
use App\Models\LearningMaterial;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * PBI-15 Lihat kuis (PRD §7 F5).
 */
class QuizIndexShowTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private LearningMaterial $material;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        $this->admin = User::factory()->admin()->create(['name' => 'Rina Admin']);
        $course = Course::factory()->create(['admin_id' => $this->admin->id, 'title' => 'Siap Kerja']);
        $this->material = LearningMaterial::factory()->forCourse($course, 1)->create(['title' => 'Menyusun CV']);
    }

    private function quiz(User $owner, array $attributes = [], int $questions = 0): Quiz
    {
        $factory = Quiz::factory();

        if ($questions > 0) {
            $factory = $factory->withQuestions($questions, 3);
        }

        return $factory->create($attributes + ['created_by' => $owner->id]);
    }

    private function attempt(Quiz $quiz, User $user, ?float $score, bool $completed = true): QuizAttempt
    {
        return QuizAttempt::create([
            'user_id' => $user->id,
            'quiz_id' => $quiz->id,
            'score' => $score ?? 0,
            'correct_count' => 0,
            'incorrect_count' => 0,
            'started_at' => now()->subMinutes(10),
            'completed_at' => $completed ? now() : null,
        ]);
    }

    // --- Index ---

    public function test_admin_only_sees_own_quizzes_with_counts(): void
    {
        $own = $this->quiz($this->admin, ['title' => 'Kuis Menyusun CV', 'material_id' => $this->material->id], 3);
        $this->quiz(User::factory()->admin()->create(), ['title' => 'Kuis Admin Lain']);

        $user = User::factory()->create();
        $this->attempt($own, $user, 80);
        $this->attempt($own, $user, 60);
        $this->attempt($own, User::factory()->create(), null, completed: false);

        $this->actingAs($this->admin)
            ->get(route('admin.quizzes.index'))
            ->assertOk()
            ->assertSee('Daftar Kuis')
            ->assertSee('dusk="quiz-create-button"', false)
            ->assertSee(route('admin.quizzes.create'), false)
            ->assertSee('Kuis Menyusun CV')
            ->assertSee('Siap Kerja — Menyusun CV')
            ->assertSee('3 soal')
            ->assertSee('2 percobaan')
            ->assertSee(route('admin.quizzes.show', $own), false)
            ->assertSee(route('admin.quizzes.edit', $own), false)
            ->assertDontSee('Kuis Admin Lain')
            ->assertDontSee('<th scope="col">Pembuat</th>', false);
    }

    public function test_super_admin_sees_all_quizzes_and_creator_column(): void
    {
        $this->quiz($this->admin, ['title' => 'Kuis Rina']);
        $this->quiz(User::factory()->admin()->create(['name' => 'Andi Admin']), ['title' => 'Kuis Andi']);

        $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('admin.quizzes.index'))
            ->assertOk()
            ->assertSee('Kuis Rina')
            ->assertSee('Kuis Andi')
            ->assertSee('<th scope="col">Pembuat</th>', false)
            ->assertSee('Rina Admin')
            ->assertSee('Andi Admin');
    }

    public function test_deleted_or_missing_material_is_labelled(): void
    {
        $this->quiz($this->admin, ['title' => 'Kuis Materi Terhapus', 'material_id' => $this->material->id]);
        $this->quiz($this->admin, ['title' => 'Kuis Lama Tanpa Materi', 'material_id' => null]);
        $this->material->delete();

        $this->actingAs($this->admin)
            ->get(route('admin.quizzes.index'))
            ->assertOk()
            ->assertSee('Siap Kerja — Menyusun CV')
            ->assertSee('Materi dihapus')
            ->assertSee('Kuis Lama Tanpa Materi')
            ->assertSee('—');
    }

    public function test_search_by_quiz_title_or_material_title(): void
    {
        $this->quiz($this->admin, ['title' => 'Kuis Wawancara']);
        $this->quiz($this->admin, ['title' => 'Kuis Dokumen', 'material_id' => $this->material->id]);
        $other = User::factory()->admin()->create();
        $this->quiz($other, ['title' => 'Kuis Wawancara Admin Lain']);

        $this->actingAs($this->admin)
            ->get(route('admin.quizzes.index', ['search' => 'wawancara']))
            ->assertOk()
            ->assertSee('Kuis Wawancara')
            ->assertDontSee('Kuis Dokumen')
            ->assertDontSee('Kuis Wawancara Admin Lain');

        $this->actingAs($this->admin)
            ->get(route('admin.quizzes.index', ['search' => 'Menyusun']))
            ->assertOk()
            ->assertSee('Kuis Dokumen')
            ->assertDontSee('Kuis Wawancara');
    }

    public function test_empty_states_are_separate(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.quizzes.index'))
            ->assertOk()
            ->assertSee('Belum ada kuis')
            ->assertDontSee('Kuis tidak ditemukan');

        $this->quiz($this->admin, ['title' => 'Kuis Ada']);

        $this->actingAs($this->admin)
            ->get(route('admin.quizzes.index', ['search' => 'tidak-ada']))
            ->assertOk()
            ->assertSee('Kuis tidak ditemukan')
            ->assertSee('tidak-ada')
            ->assertDontSee('Belum ada kuis');
    }

    public function test_pagination_keeps_search_query(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            $this->quiz($this->admin, ['title' => sprintf('Kuis Seri %02d', $i)]);
        }

        $this->actingAs($this->admin)
            ->get(route('admin.quizzes.index', ['search' => 'Seri']))
            ->assertOk()
            ->assertSee('Kuis Seri 12')
            ->assertDontSee('Kuis Seri 02')
            ->assertSee('search=Seri&amp;page=2', false);

        $this->actingAs($this->admin)
            ->get(route('admin.quizzes.index', ['search' => 'Seri', 'page' => 2]))
            ->assertSee('Kuis Seri 01')
            ->assertSee('Kuis Seri 02');
    }

    public function test_index_has_no_n_plus_one(): void
    {
        $countQueries = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->admin)->get(route('admin.quizzes.index'))->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        for ($i = 0; $i < 3; $i++) {
            $this->quiz($this->admin, ['material_id' => LearningMaterial::factory()->forCourse(Course::factory()->create(['admin_id' => $this->admin->id]))->create()->id], 1);
        }
        $countQueries(); // pemanasan: profil pengguna login dimuat sekali untuk sidebar
        $few = $countQueries();

        for ($i = 0; $i < 5; $i++) {
            $this->quiz($this->admin, ['material_id' => LearningMaterial::factory()->forCourse(Course::factory()->create(['admin_id' => $this->admin->id]))->create()->id], 1);
        }

        $this->assertSame($few, $countQueries());
    }

    // --- Detail ---

    public function test_detail_shows_questions_options_and_answer_key(): void
    {
        $quiz = $this->quiz($this->admin, [
            'title' => 'Kuis Menyusun CV',
            'description' => 'Uji pemahaman CV.',
            'material_id' => $this->material->id,
        ]);
        $first = $quiz->questions()->create(['question_text' => 'Bagian pertama CV?', 'sort_order' => 1]);
        $first->options()->createMany([
            ['option_text' => 'Hobi', 'is_correct' => false, 'sort_order' => 1],
            ['option_text' => 'Data diri', 'is_correct' => true, 'sort_order' => 2],
        ]);
        $second = $quiz->questions()->create(['question_text' => 'Panjang CV ideal?', 'sort_order' => 2]);
        $second->options()->createMany([
            ['option_text' => '1 halaman', 'is_correct' => true, 'sort_order' => 1],
            ['option_text' => '5 halaman', 'is_correct' => false, 'sort_order' => 2],
            ['option_text' => '10 halaman', 'is_correct' => false, 'sort_order' => 3],
        ]);

        $response = $this->actingAs($this->admin)
            ->get(route('admin.quizzes.show', $quiz))
            ->assertOk()
            ->assertSee('Kuis Menyusun CV')
            ->assertSee('Uji pemahaman CV.')
            ->assertSee('Rina Admin')
            ->assertSee($quiz->created_at->format('d M Y, H:i'))
            ->assertSee('Daftar Soal (2)')
            ->assertSee(route('admin.materials.show', $this->material), false)
            ->assertSee('Siap Kerja — Menyusun CV')
            ->assertSeeInOrder([
                'Soal 1', 'Bagian pertama CV?', 'Hobi', 'Data diri', 'Kunci',
                'Soal 2', 'Panjang CV ideal?', '1 halaman', 'Kunci', '5 halaman', '10 halaman',
            ])
            ->assertSee('Belum ada percobaan.');

        $this->assertSame(2, substr_count($response->getContent(), 'dusk="answer-key"'));
        $this->assertSame(2, substr_count($response->getContent(), '<span class="badge bg-success-subtle text-success-emphasis border border-success-subtle">Kunci</span>'));
    }

    public function test_detail_shows_attempt_summary(): void
    {
        $quiz = $this->quiz($this->admin, [], 2);
        $budi = User::factory()->create();
        $sari = User::factory()->create();
        $this->attempt($quiz, $budi, 50);
        $this->attempt($quiz, $budi, 100);
        $this->attempt($quiz, $sari, 75);
        $this->attempt($quiz, User::factory()->create(), null, completed: false);

        $this->actingAs($this->admin)
            ->get(route('admin.quizzes.show', $quiz))
            ->assertOk()
            ->assertDontSee('Belum ada percobaan.')
            ->assertSeeInOrder(['Jumlah Percobaan', '3', 'Jumlah Peserta (Orang)', '2', 'Rata-rata Nilai', '75,0']);
    }

    public function test_detail_labels_deleted_material_without_link(): void
    {
        $quiz = $this->quiz($this->admin, ['material_id' => $this->material->id]);
        $this->material->delete();

        $this->actingAs($this->admin)
            ->get(route('admin.quizzes.show', $quiz))
            ->assertOk()
            ->assertSee('Materi dihapus')
            ->assertDontSee(route('admin.materials.show', $this->material), false);
    }

    // --- Akses ---

    public function test_admin_cannot_view_other_admins_quiz_but_super_admin_can(): void
    {
        $quiz = $this->quiz(User::factory()->admin()->create(), ['title' => 'Kuis Rahasia']);

        $this->actingAs($this->admin)->get(route('admin.quizzes.show', $quiz))->assertForbidden();
        $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('admin.quizzes.show', $quiz))
            ->assertOk()
            ->assertSee('Kuis Rahasia');
    }

    public function test_regular_user_is_forbidden_and_guest_redirected(): void
    {
        $quiz = $this->quiz($this->admin);
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('admin.quizzes.index'))->assertForbidden();
        $this->actingAs($user)->get(route('admin.quizzes.show', $quiz))->assertForbidden();

        $this->post('/logout');
        $this->get(route('admin.quizzes.index'))->assertRedirect('/login');
        $this->get(route('admin.quizzes.show', $quiz))->assertRedirect('/login');
    }

    // --- Detail materi admin ---

    public function test_material_detail_links_to_quiz_or_create_quiz(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.materials.show', $this->material))
            ->assertOk()
            ->assertSee('0 kuis')
            ->assertSee(route('admin.quizzes.create', ['material' => $this->material->id]), false)
            ->assertSee('Buat kuis');

        $quiz = $this->quiz($this->admin, ['title' => 'Kuis Menyusun CV', 'material_id' => $this->material->id]);

        $this->actingAs($this->admin)
            ->get(route('admin.materials.show', $this->material))
            ->assertOk()
            ->assertSee('1 kuis')
            ->assertSee(route('admin.quizzes.show', $quiz), false)
            ->assertSee('Kuis Menyusun CV')
            ->assertDontSee('Buat kuis');
    }

    public function test_material_owner_sees_quiz_title_without_link_when_quiz_created_by_super_admin(): void
    {
        // Super Admin boleh membuat kuis pada materi milik Admin (TC.QuizCreate.001). Pemilik materi boleh
        // membuka detail materinya, tetapi tidak boleh membuka kuis buatan Super Admin (QuizPolicy::view).
        $quiz = $this->quiz(User::factory()->superAdmin()->create(), [
            'title' => 'Kuis Menyusun CV',
            'material_id' => $this->material->id,
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.materials.show', $this->material))
            ->assertOk()
            ->assertSee('Kuis Menyusun CV')
            ->assertDontSee(route('admin.quizzes.show', $quiz), false);
    }

    public function test_other_admin_cannot_open_material_detail_owned_by_another_admin(): void
    {
        $this->quiz($this->admin, ['title' => 'Kuis Menyusun CV', 'material_id' => $this->material->id]);

        // Detail materi admin hanya untuk pemilik atau Super Admin (LearningMaterialPolicy::view, TC.Rekomendasi.006).
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.materials.show', $this->material))
            ->assertForbidden();
    }
}
