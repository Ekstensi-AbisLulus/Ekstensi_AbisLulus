<?php

namespace Tests\Feature\Admin;

use App\Models\AnswerOption;
use App\Models\Course;
use App\Models\LearningMaterial;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * PBI-14 Tambah kuis (PRD §7 F5).
 */
class QuizCreateTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private LearningMaterial $material;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        $this->admin = User::factory()->admin()->create();
        $course = Course::factory()->create(['admin_id' => $this->admin->id, 'title' => 'Siap Kerja']);
        $this->material = LearningMaterial::factory()->forCourse($course, 1)->create(['title' => 'Menyusun CV']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'material_id' => $this->material->id,
            'title' => 'Kuis Menyusun CV',
            'description' => 'Uji pemahaman materi CV.',
            'questions' => [
                [
                    'text' => 'Apa isi bagian pertama CV?',
                    'options' => [['text' => 'Data diri'], ['text' => 'Hobi'], ['text' => 'Gaji'], ['text' => 'Referensi']],
                    'correct' => '0',
                ],
                [
                    'text' => 'Berapa halaman CV ideal untuk fresh graduate?',
                    'options' => [['text' => '5 halaman'], ['text' => '1 halaman'], ['text' => '10 halaman']],
                    'correct' => '1',
                ],
            ],
        ], $overrides);
    }

    // --- Form ---

    public function test_admin_sees_form_with_own_materials_only(): void
    {
        LearningMaterial::factory()->create(['title' => 'Materi Admin Lain']);
        $withQuiz = LearningMaterial::factory()->create(['admin_id' => $this->admin->id, 'title' => 'Materi Sudah Berkuis']);
        Quiz::factory()->create(['material_id' => $withQuiz->id, 'created_by' => $this->admin->id]);
        LearningMaterial::factory()->create(['admin_id' => $this->admin->id, 'title' => 'Materi Tanpa Kelas']);

        $this->actingAs($this->admin)
            ->get(route('admin.quizzes.create'))
            ->assertOk()
            ->assertSee('Tambah Kuis Baru')
            ->assertSee('Siap Kerja — Menyusun CV')
            ->assertSee('Tanpa kursus — Materi Tanpa Kelas')
            ->assertDontSee('Materi Admin Lain')
            ->assertDontSee('Materi Sudah Berkuis')
            ->assertSee('name="questions[0][text]"', false)
            ->assertSee('name="questions[0][options][3][text]"', false)
            ->assertDontSee('name="questions[1][text]"', false)
            ->assertSee('dusk="add-question"', false);
    }

    public function test_material_can_be_preselected_from_query_string(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.quizzes.create', ['material' => $this->material->id]))
            ->assertOk()
            ->assertSee('<option value="'.$this->material->id.'" selected>', false);
    }

    public function test_explanation_is_shown_when_no_material_available(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('admin.quizzes.create'))
            ->assertOk()
            ->assertSee('Belum ada materi yang bisa diberi kuis')
            ->assertSee('Tambahkan materi terlebih dahulu')
            ->assertSee(route('admin.materials.create'), false)
            ->assertDontSee('dusk="quiz-form"', false);

        $material = LearningMaterial::factory()->create(['admin_id' => $admin->id]);
        Quiz::factory()->create(['material_id' => $material->id, 'created_by' => $admin->id]);

        $this->actingAs($admin)
            ->get(route('admin.quizzes.create'))
            ->assertSee('Semua materimu sudah memiliki kuis aktif.');
    }

    // --- Simpan ---

    public function test_admin_can_create_quiz_with_two_questions_and_correct_keys(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.quizzes.store'), $this->payload())
            ->assertRedirect(route('admin.quizzes.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Kuis berhasil ditambahkan.');

        $quiz = Quiz::sole();
        $this->assertSame($this->material->id, $quiz->material_id);
        $this->assertSame($this->admin->id, $quiz->created_by);
        $this->assertSame('Kuis Menyusun CV', $quiz->title);
        $this->assertSame('Uji pemahaman materi CV.', $quiz->description);

        $questions = $quiz->questions()->with('options')->get();
        $this->assertCount(2, $questions);
        $this->assertSame([1, 2], $questions->pluck('sort_order')->all());
        $this->assertSame('Apa isi bagian pertama CV?', $questions[0]->question_text);

        $this->assertSame([1, 2, 3, 4], $questions[0]->options->pluck('sort_order')->all());
        $this->assertSame(['Data diri'], $questions[0]->options->where('is_correct', true)->pluck('option_text')->all());
        $this->assertCount(3, $questions[1]->options);
        $this->assertSame(['1 halaman'], $questions[1]->options->where('is_correct', true)->pluck('option_text')->all());

        $this->assertSame(2, AnswerOption::where('is_correct', true)->count());
    }

    public function test_success_flash_is_shown_on_index(): void
    {
        $this->actingAs($this->admin)
            ->followingRedirects()
            ->post(route('admin.quizzes.store'), $this->payload())
            ->assertOk()
            ->assertSee('Kuis berhasil ditambahkan.');
    }

    public function test_deleted_quiz_does_not_block_new_quiz(): void
    {
        Quiz::factory()->create(['material_id' => $this->material->id, 'created_by' => $this->admin->id])->delete();

        $this->actingAs($this->admin)
            ->post(route('admin.quizzes.store'), $this->payload())
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Quiz::count());
    }

    public function test_super_admin_cannot_create_quiz(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();

        $this->actingAs($superAdmin)
            ->get(route('admin.quizzes.create'))
            ->assertForbidden();

        $this->actingAs($superAdmin)
            ->post(route('admin.quizzes.store'), $this->payload())
            ->assertForbidden();

        $this->assertDatabaseCount('quizzes', 0);
    }

    // --- Validasi ---

    /**
     * @return array<string, array{\Closure(array<string, mixed>): array<string, mixed>, array<string, string>}>
     */
    public static function invalidPayloads(): array
    {
        return [
            'tanpa soal' => [
                fn (array $p) => ['questions' => []] + $p,
                ['questions' => 'Kuis minimal memiliki 1 soal.'],
            ],
            'teks soal kosong' => [
                function (array $p) {
                    $p['questions'][1]['text'] = '   ';

                    return $p;
                },
                ['questions.1.text' => 'Soal 2: teks soal wajib diisi.'],
            ],
            'opsi kurang dari 2' => [
                function (array $p) {
                    $p['questions'][1]['options'] = [['text' => 'Satu-satunya']];
                    $p['questions'][1]['correct'] = '0';

                    return $p;
                },
                ['questions.1.options' => 'Soal 2: minimal 2 opsi jawaban.'],
            ],
            'opsi lebih dari 6' => [
                function (array $p) {
                    $p['questions'][0]['options'] = array_map(fn ($n) => ['text' => "Opsi $n"], range(1, 7));

                    return $p;
                },
                ['questions.0.options' => 'Soal 1: maksimal 6 opsi jawaban.'],
            ],
            'teks opsi kosong' => [
                function (array $p) {
                    $p['questions'][0]['options'][2]['text'] = '';

                    return $p;
                },
                ['questions.0.options.2.text' => 'Soal 1, opsi 3: teks opsi wajib diisi.'],
            ],
            'tanpa kunci' => [
                function (array $p) {
                    unset($p['questions'][1]['correct']);

                    return $p;
                },
                ['questions.1.correct' => 'Soal 2: pilih satu jawaban benar.'],
            ],
            'kunci menunjuk opsi yang tidak ada' => [
                function (array $p) {
                    $p['questions'][1]['correct'] = '5';

                    return $p;
                },
                ['questions.1.correct' => 'Soal 2: pilih satu jawaban benar.'],
            ],
            'opsi kembar dalam satu soal' => [
                function (array $p) {
                    $p['questions'][0]['options'][1]['text'] = ' data DIRI ';

                    return $p;
                },
                ['questions.0.options' => 'Soal 1: opsi jawaban tidak boleh sama.'],
            ],
            'judul kosong' => [
                fn (array $p) => ['title' => ''] + $p,
                ['title' => 'Judul kuis wajib diisi.'],
            ],
            'judul > 200' => [
                fn (array $p) => ['title' => str_repeat('a', 201)] + $p,
                ['title' => 'Judul kuis maksimal 200 karakter.'],
            ],
            'deskripsi > 1000' => [
                fn (array $p) => ['description' => str_repeat('a', 1001)] + $p,
                ['description' => 'Deskripsi kuis maksimal 1000 karakter.'],
            ],
            'materi kosong' => [
                fn (array $p) => ['material_id' => ''] + $p,
                ['material_id' => 'Materi wajib dipilih.'],
            ],
            'materi tidak ada' => [
                fn (array $p) => ['material_id' => 999999] + $p,
                ['material_id' => 'Materi tidak valid.'],
            ],
        ];
    }

    /**
     * @param  \Closure(array<string, mixed>): array<string, mixed>  $mutate
     * @param  array<string, string>  $errors
     */
    #[DataProvider('invalidPayloads')]
    public function test_invalid_quiz_is_rejected(\Closure $mutate, array $errors): void
    {
        $this->actingAs($this->admin)
            ->from(route('admin.quizzes.create'))
            ->post(route('admin.quizzes.store'), $mutate($this->payload()))
            ->assertRedirect(route('admin.quizzes.create'))
            ->assertSessionHasErrors($errors);

        $this->assertSame(0, Quiz::withTrashed()->count());
        $this->assertSame(0, Question::count());
        $this->assertSame(0, AnswerOption::count());
    }

    public function test_material_owned_by_other_admin_is_rejected(): void
    {
        $other = LearningMaterial::factory()->create();

        $this->actingAs($this->admin)
            ->post(route('admin.quizzes.store'), $this->payload(['material_id' => $other->id]))
            ->assertSessionHasErrors(['material_id' => 'Materi tidak valid.']);

        $this->assertSame(0, Quiz::count());
    }

    public function test_deleted_material_is_rejected(): void
    {
        $this->material->delete();

        $this->actingAs($this->admin)
            ->post(route('admin.quizzes.store'), $this->payload())
            ->assertSessionHasErrors(['material_id' => 'Materi tidak valid.']);

        $this->assertSame(0, Quiz::count());
    }

    public function test_material_with_active_quiz_is_rejected(): void
    {
        Quiz::factory()->create(['material_id' => $this->material->id, 'created_by' => $this->admin->id]);

        $this->actingAs($this->admin)
            ->post(route('admin.quizzes.store'), $this->payload())
            ->assertSessionHasErrors(['material_id' => 'Materi ini sudah memiliki kuis aktif.']);

        $this->assertSame(1, Quiz::count());
    }

    public function test_old_input_is_restored_after_validation_error(): void
    {
        $payload = $this->payload();
        unset($payload['questions'][1]['correct']);
        $payload['questions'][0]['correct'] = '2';

        $this->actingAs($this->admin)
            ->from(route('admin.quizzes.create'))
            ->followingRedirects()
            ->post(route('admin.quizzes.store'), $payload)
            ->assertOk()
            ->assertSee('Soal 2: pilih satu jawaban benar.')
            ->assertSee('value="Kuis Menyusun CV"', false)
            ->assertSee('Berapa halaman CV ideal untuk fresh graduate?')
            ->assertSee('name="questions[1][options][2][text]"', false)
            ->assertSee('value="10 halaman"', false)
            ->assertDontSee('name="questions[1][options][3][text]"', false)
            ->assertSee('name="questions[0][correct]" value="2" checked', false)
            ->assertDontSee('name="questions[1][correct]" value="1" checked', false)
            ->assertSee('<option value="'.$this->material->id.'" selected>', false);
    }

    // --- Akses ---

    public function test_regular_user_is_forbidden(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('admin.quizzes.create'))->assertForbidden();
        $this->actingAs($user)->post(route('admin.quizzes.store'), $this->payload())->assertForbidden();

        $this->assertSame(0, Quiz::count());
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('admin.quizzes.create'))->assertRedirect('/login');
        $this->post(route('admin.quizzes.store'), $this->payload())->assertRedirect('/login');

        $this->assertSame(0, Quiz::count());
    }

    public function test_quiz_policy_only_allows_owner_and_super_admin_view_only(): void
    {
        $quiz = Quiz::factory()->create(['created_by' => $this->admin->id]);
        $otherAdmin = User::factory()->admin()->create();

        $this->assertTrue($this->admin->can('update', $quiz));
        $this->assertTrue($this->admin->can('delete', $quiz));
        $this->assertFalse($otherAdmin->can('view', $quiz));
        $superAdmin = User::factory()->superAdmin()->create();
        $this->assertTrue($superAdmin->can('view', $quiz));
        $this->assertFalse($superAdmin->can('create', Quiz::class));
        $this->assertFalse($superAdmin->can('update', $quiz));
        $this->assertFalse($superAdmin->can('delete', $quiz));
        $this->assertFalse(User::factory()->create()->can('create', Quiz::class));
    }
}
