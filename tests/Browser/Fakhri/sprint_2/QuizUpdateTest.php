<?php

namespace Tests\Browser\Fakhri\sprint_2;

use App\Models\AnswerOption;
use App\Models\Question;
use App\Models\QuizAnswer;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Concerns\BuildsSprint2Data;
use Tests\Browser\Concerns\CreatesTestUsers;
use Tests\Browser\Concerns\SendsRawRequests;
use Tests\DuskTestCase;

/**
 * PBI-16 — Mengubah Kuis (TC.QuizUpdate.001–007).
 */
#[Group('fakhri')]
#[Group('sprint2')]
class QuizUpdateTest extends DuskTestCase
{
    use BuildsSprint2Data, CreatesTestUsers, DatabaseMigrations, FakhriSprint2Helpers, SendsRawRequests;

    /**
     * Case ID  : TC.QuizUpdate.001
     * Test Case: Form edit pre-filled, ubah judul, tukar urutan soal #1 & #2, tambah soal #3.
     * Expected : Form terisi data lama + info jumlah percobaan; setelah simpan judul berubah, soal lama hanya
     *            berganti sort_order (ID tetap), soal #3 tersimpan, updated_at ter-touch, redirect ke
     *            /admin/quizzes/{quiz} dengan flash 'Kuis berhasil diperbarui.'.
     * Catatan  : Form tidak punya tombol urut; urutan ditukar dengan memindahkan elemen soal di DOM (setara
     *            drag), lalu penomoran ulang dijalankan oleh JS form saat tombol "Tambah Soal" diklik. Saat
     *            penomoran ulang, dua grup radio sempat bernama sama sehingga browser melepas satu kunci; kunci
     *            soal yang dipindah dipilih ulang (kondisi ini tidak terjadi lewat UI biasa yang hanya bisa
     *            menambah/menghapus soal).
     */
    public function test_tc_quiz_update_001_form_prefilled_ubah_urutan_tambah_soal(): void
    {
        $admin = $this->makeAdmin();
        $material = $this->makeMaterial($admin, 'Materi Edit Kuis');
        $quiz = $this->makeQuizWithQuestions(2, 3, ['title' => 'Kuis Awal', 'description' => 'Deskripsi awal kuis.'], $material);
        $this->makeAttempt($this->makeUser(), $quiz, 1);
        $quiz->forceFill(['updated_at' => now()->subDay()])->saveQuietly();
        $before = $quiz->fresh()->updated_at;
        [$q1, $q2] = $quiz->questions->all();

        $this->browse(function (Browser $browser) use ($admin, $quiz, $material, $q1, $q2) {
            // Langkah 1: form pre-filled.
            $browser->loginAs($admin)
                ->visit('/admin/quizzes/'.$quiz->id.'/edit')
                ->assertInputValue('@quiz-title-input', 'Kuis Awal')
                ->assertInputValue('@quiz-description-input', 'Deskripsi awal kuis.')
                ->assertSelected('@quiz-material-select', (string) $material->id)
                ->assertInputValue('@question-0-text', $q1->question_text)
                ->assertInputValue('@question-1-text', $q2->question_text)
                ->assertInputValue('@question-0-option-1', $q1->options[1]->option_text)
                ->assertChecked('@question-0-correct-0')
                ->assertChecked('@question-1-correct-0')
                ->assertSeeIn('@quiz-attempts-info', 'Kuis ini sudah dikerjakan 1 kali.')
                ->shot('Fakhri/sprint_2/TC.QuizUpdate.001-step1');

            // Langkah 2: ubah judul, tukar soal #1 & #2, tambah soal #3.
            $browser->type('@quiz-title-input', 'Kuis Awal (Revisi)')
                ->script("const l = document.getElementById('questionList'); const q = l.querySelectorAll('[data-question]'); l.insertBefore(q[1], q[0]);");
            $this->clickCentered($browser, '@add-question');
            $browser->waitFor('@question-2')
                ->assertInputValue('@question-0-text', $q2->question_text)
                ->assertInputValue('@question-1-text', $q1->question_text);
            $this->clickCentered($browser, '@question-0-correct-0');
            $this->clickCentered($browser, '@question-1-correct-0');
            $this->fillQuestion($browser, 2, 'Soal ketiga yang baru ditambahkan', ['Jawaban X', 'Jawaban Y'], 1);
            $browser->shot('Fakhri/sprint_2/TC.QuizUpdate.001-step2-form');

            $this->clickCentered($browser, '@quiz-submit');
            $browser->waitForLocation('/admin/quizzes/'.$quiz->id)
                ->assertSee('Kuis berhasil diperbarui.')
                ->assertSee('Kuis Awal (Revisi)')
                ->assertSeeIn('@quiz-question-1', $q2->question_text)
                ->assertSeeIn('@quiz-question-2', $q1->question_text)
                ->assertSeeIn('@quiz-question-3', 'Soal ketiga yang baru ditambahkan')
                ->shot('Fakhri/sprint_2/TC.QuizUpdate.001-step2');
        });

        $quiz->refresh();
        $this->assertSame('Kuis Awal (Revisi)', $quiz->title);
        $this->assertTrue($quiz->updated_at->gt($before), 'updated_at harus ter-touch.');
        $this->assertSame(2, $q1->fresh()->sort_order, 'Soal #1 lama pindah ke urutan 2 dengan ID sama.');
        $this->assertSame(1, $q2->fresh()->sort_order, 'Soal #2 lama pindah ke urutan 1 dengan ID sama.');
        $this->assertNull($q1->fresh()->deleted_at);
        $this->assertSame(3, Question::withTrashed()->where('quiz_id', $quiz->id)->count(), 'Pengurutan tidak membuat baris soal baru.');
        $third = Question::where('quiz_id', $quiz->id)->where('sort_order', 3)->sole();
        $this->assertSame('Soal ketiga yang baru ditambahkan', $third->question_text);
        $this->assertSame('Jawaban Y', $third->options()->where('is_correct', true)->value('option_text'));
    }

    /**
     * Case ID  : TC.QuizUpdate.002
     * Test Case: Ubah isi/kunci & hapus soal pada kuis yang BELUM pernah dijawab.
     * Expected : Soal #1 diperbarui di baris ID yang sama (in-place); soal #2 dihapus permanen (forceDelete).
     */
    public function test_tc_quiz_update_002_ubah_dan_hapus_soal_belum_dijawab(): void
    {
        $admin = $this->makeAdmin();
        $quiz = $this->makeQuizWithQuestions(2, 3, ['title' => 'Kuis Belum Dijawab'], $this->makeMaterial($admin, 'Materi Belum Dijawab'));
        [$q1, $q2] = $quiz->questions->all();
        $q2OptionIds = $q2->options->pluck('id')->all();

        $this->browse(function (Browser $browser) use ($admin, $quiz, $q1) {
            $browser->loginAs($admin)
                ->visit('/admin/quizzes/'.$quiz->id.'/edit')
                ->assertMissing('@quiz-attempts-info')
                ->type('@question-0-text', 'Teks soal 1 yang sudah diperbarui');
            $this->clickCentered($browser, '@question-0-correct-2');
            $this->clickCentered($browser, '@remove-question-1');
            $browser->assertMissing('@question-1')
                ->shot('Fakhri/sprint_2/TC.QuizUpdate.002-step1-form');

            $this->clickCentered($browser, '@quiz-submit');
            $browser->waitForLocation('/admin/quizzes/'.$quiz->id)
                ->assertSee('Kuis berhasil diperbarui.')
                ->assertSee('Daftar Soal (1)')
                ->assertSeeIn('@quiz-question-1', 'Teks soal 1 yang sudah diperbarui')
                ->assertSeeIn('@quiz-question-1 [dusk="answer-key"]', $q1->options[2]->option_text)
                ->shot('Fakhri/sprint_2/TC.QuizUpdate.002-step1');
        });

        $updated = Question::withTrashed()->find($q1->id);
        $this->assertNotNull($updated);
        $this->assertNull($updated->deleted_at, 'Soal #1 diperbarui di tempat, bukan di-soft-delete.');
        $this->assertSame('Teks soal 1 yang sudah diperbarui', $updated->question_text);
        $this->assertSame($q1->options[2]->option_text, $updated->options()->where('is_correct', true)->value('option_text'));
        $this->assertSame(1, Question::withTrashed()->where('quiz_id', $quiz->id)->count());
        $this->assertDatabaseMissing('questions', ['id' => $q2->id]);
        $this->assertSame(0, AnswerOption::whereIn('id', $q2OptionIds)->count(), 'Opsi soal #2 ikut terhapus permanen.');
    }

    /**
     * Case ID  : TC.QuizUpdate.003
     * Test Case: Integritas skor & jawaban lama saat soal yang SUDAH dijawab diubah atau dihapus.
     * Expected : Soal #1 & #2 lama di-soft-delete (opsi utuh), soal #1 versi baru dibuat sebagai baris baru, soal #3
     *            tetap ID lama; skor attempt lama tetap 100, quiz_answers tidak berubah, hasil & jawaban peserta
     *            menampilkan versi lama; /kuis/{quiz} hanya menampilkan soal #1 baru dan soal #3.
     * Catatan  : Pengguna sudah memberi rating materi agar kunci rating wajib tidak aktif saat membuka hasil (dusk.md §9).
     */
    public function test_tc_quiz_update_003_integritas_skor_jawaban_lama(): void
    {
        $admin = $this->makeAdmin();
        $material = $this->makeMaterial($admin, 'Materi Integritas Skor');
        $quiz = $this->makeQuizWithQuestions(3, 3, ['title' => 'Kuis Integritas'], $material);
        [$q1, $q2, $q3] = $quiz->questions->all();
        $user = $this->makeLearner(['name' => 'Peserta Lama']);
        $this->completeVideo($user, $material);
        $this->rateMaterial($user, $material);
        $attempt = $this->makeAttempt($user, $quiz, 3);
        $answersBefore = QuizAnswer::where('attempt_id', $attempt->id)->orderBy('id')->get(['question_id', 'selected_option_id', 'is_correct'])->toArray();

        $this->browse(function (Browser $browser) use ($admin, $user, $quiz, $attempt, $q1, $q2, $q3) {
            // Langkah 1: ubah soal #1 (teks & kunci), hapus soal #2, soal #3 tetap.
            $browser->loginAs($admin)
                ->visit('/admin/quizzes/'.$quiz->id.'/edit')
                ->type('@question-0-text', 'Soal 1 versi baru');
            $this->clickCentered($browser, '@question-0-correct-1');
            $this->clickCentered($browser, '@remove-question-1');
            $browser->assertInputValue('@question-1-text', $q3->question_text)
                ->shot('Fakhri/sprint_2/TC.QuizUpdate.003-step1-form');

            $this->clickCentered($browser, '@quiz-submit');
            $browser->waitForLocation('/admin/quizzes/'.$quiz->id)
                ->assertSee('Kuis berhasil diperbarui.')
                ->assertSeeIn('@quiz-question-1', 'Soal 1 versi baru')
                ->assertSeeIn('@quiz-question-2', $q3->question_text)
                ->assertMissing('@quiz-question-3')
                ->shot('Fakhri/sprint_2/TC.QuizUpdate.003-step1');

            // Jawaban peserta di panel admin tetap versi lama.
            $browser->visit('/admin/quizzes/'.$quiz->id.'/percobaan/'.$attempt->id)
                ->assertSeeIn('@attempt-score', '100')
                ->assertSeeIn('@attempt-question-1', $q1->question_text)
                ->assertSeeIn('@attempt-question-2', $q2->question_text)
                ->assertPresent('@attempt-question-1 [dusk="question-changed-note"]')
                ->assertDontSee('Soal 1 versi baru')
                ->shot('Fakhri/sprint_2/TC.QuizUpdate.003-step1-jawaban-peserta');

            // Langkah 2: hasil lama pengguna & percobaan baru.
            $browser->loginAs($user)
                ->visit('/kuis/hasil/'.$attempt->id)
                ->assertSeeIn('@result-score', '100')
                ->assertSeeIn('@result-question-1', $q1->question_text)
                ->assertSeeIn('@result-question-2', $q2->question_text)
                ->assertDontSee('Soal 1 versi baru')
                ->shot('Fakhri/sprint_2/TC.QuizUpdate.003-step2-hasil-lama');

            $browser->visit('/kuis/'.$quiz->id)
                ->assertSeeIn('@question-1', 'Soal 1 versi baru')
                ->assertSeeIn('@question-2', $q3->question_text)
                ->assertMissing('@question-3')
                ->assertDontSee($q1->question_text)
                ->assertDontSee($q2->question_text)
                ->shot('Fakhri/sprint_2/TC.QuizUpdate.003-step2');
        });

        $this->assertSoftDeleted('questions', ['id' => $q1->id]);
        $this->assertSoftDeleted('questions', ['id' => $q2->id]);
        $this->assertSame(3, AnswerOption::where('question_id', $q1->id)->count(), 'Opsi soal #1 lama tetap utuh.');
        $this->assertSame(3, AnswerOption::where('question_id', $q2->id)->count(), 'Opsi soal #2 lama tetap utuh.');

        $newQ1 = Question::where('quiz_id', $quiz->id)->where('question_text', 'Soal 1 versi baru')->sole();
        $this->assertNotSame($q1->id, $newQ1->id, 'Soal #1 versi baru adalah baris baru.');
        $this->assertSame(1, $newQ1->sort_order);
        $this->assertSame($q1->options[1]->option_text, $newQ1->options()->where('is_correct', true)->value('option_text'));
        $this->assertNull($q3->fresh()->deleted_at);
        $this->assertSame(2, $q3->fresh()->sort_order);

        $this->assertEquals(100.0, (float) $attempt->fresh()->score);
        $this->assertSame(3, $attempt->fresh()->correct_count);
        $this->assertSame($answersBefore, QuizAnswer::where('attempt_id', $attempt->id)->orderBy('id')->get(['question_id', 'selected_option_id', 'is_correct'])->toArray());
    }

    /**
     * Case ID  : TC.QuizUpdate.004
     * Test Case: Penolakan manipulasi ID soal (ID milik kuis lain atau ID soal duplikat).
     * Expected : 'Data soal tidak valid. Muat ulang halaman lalu coba lagi.'; data Kuis A & B tidak berubah.
     * Catatan  : questions[i][id] adalah input tersembunyi; nilai manipulasi dikirim langsung lewat PUT.
     */
    public function test_tc_quiz_update_004_manipulasi_id_soal(): void
    {
        $admin = $this->makeAdmin();
        $materialA = $this->makeMaterial($admin, 'Materi Kuis A');
        $quizA = $this->makeQuizWithQuestions(2, 2, ['title' => 'Kuis A Asli'], $materialA);
        $quizB = $this->makeQuizWithQuestions(1, 2, ['title' => 'Kuis B Asli'], $this->makeMaterial($admin, 'Materi Kuis B'));
        [$a1, $a2] = $quizA->questions->all();
        $b1 = $quizB->questions->first();
        $snapshot = fn () => Question::withTrashed()->orderBy('id')->get(['id', 'quiz_id', 'question_text', 'sort_order', 'deleted_at'])->toArray();
        $before = $snapshot();

        $this->browse(function (Browser $browser) use ($admin, $quizA, $materialA, $a1, $a2, $b1) {
            $browser->loginAs($admin)->visit('/admin/quizzes/'.$quizA->id.'/edit');

            $this->submitHiddenForm($browser, '/admin/quizzes/'.$quizA->id, 'PUT',
                $this->quizPayload($materialA->id, 'Kuis A Dimanipulasi', [
                    $this->questionPayload('Soal curian dari Kuis B', ['Ya', 'Tidak'], 0, $b1->id),
                    $this->questionPayload($a2->question_text, ['Ya', 'Tidak'], 0, $a2->id),
                ]));
            $browser->assertPathIs('/admin/quizzes/'.$quizA->id.'/edit')
                ->assertSeeIn('@questions-error', 'Data soal tidak valid. Muat ulang halaman lalu coba lagi.')
                ->shot('Fakhri/sprint_2/TC.QuizUpdate.004-step1-id-kuis-lain');

            $this->submitHiddenForm($browser, '/admin/quizzes/'.$quizA->id, 'PUT',
                $this->quizPayload($materialA->id, 'Kuis A Dimanipulasi', [
                    $this->questionPayload('Duplikat pertama', ['Ya', 'Tidak'], 0, $a1->id),
                    $this->questionPayload('Duplikat kedua', ['Ya', 'Tidak'], 0, $a1->id),
                ]));
            $browser->assertPathIs('/admin/quizzes/'.$quizA->id.'/edit')
                ->assertSeeIn('@questions-error', 'Data soal tidak valid. Muat ulang halaman lalu coba lagi.')
                ->shot('Fakhri/sprint_2/TC.QuizUpdate.004-step1-id-duplikat');
        });

        $this->assertSame('Kuis A Asli', $quizA->fresh()->title);
        $this->assertSame('Kuis B Asli', $quizB->fresh()->title);
        $this->assertSame($before, $snapshot(), 'Soal Kuis A dan Kuis B tidak berubah.');
    }

    /**
     * Case ID  : TC.QuizUpdate.005
     * Test Case: Aturan validasi PBI-14 berlaku saat update & larangan pindah ke materi berkuis aktif / milik Admin lain.
     * Expected : 'Materi ini sudah memiliki kuis aktif.', 'Materi tidak valid.', 'Soal 1: minimal 2 opsi jawaban.',
     *            dan 'Soal 1: opsi jawaban tidak boleh sama.'; data kuis tidak berubah.
     */
    public function test_tc_quiz_update_005_validasi_diwarisi_dan_pindah_materi(): void
    {
        $adminA = $this->makeAdmin();
        $adminB = $this->makeAdmin();
        $material1 = $this->makeMaterial($adminA, 'Materi Satu');
        $material2 = $this->makeMaterial($adminA, 'Materi Dua');
        $quizA = $this->makeQuizWithQuestions(1, 2, ['title' => 'Kuis A Tetap'], $material1);
        $this->makeQuizWithQuestions(1, 2, ['title' => 'Kuis B Aktif'], $material2);
        $materialB = $this->makeMaterial($adminB, 'Materi Admin B');
        $q1 = $quizA->questions->first();

        $this->browse(function (Browser $browser) use ($adminA, $quizA, $material1, $material2, $materialB, $q1) {
            $browser->loginAs($adminA)->visit('/admin/quizzes/'.$quizA->id.'/edit');
            $valid = [$this->questionPayload($q1->question_text, $q1->options->pluck('option_text')->all(), 0, $q1->id)];

            $this->submitHiddenForm($browser, '/admin/quizzes/'.$quizA->id, 'PUT', $this->quizPayload($material2->id, 'Kuis A Pindah', $valid));
            $browser->assertSee('Materi ini sudah memiliki kuis aktif.')
                ->shot('Fakhri/sprint_2/TC.QuizUpdate.005-step1-materi-berkuis');

            $this->submitHiddenForm($browser, '/admin/quizzes/'.$quizA->id, 'PUT', $this->quizPayload($materialB->id, 'Kuis A Pindah', $valid));
            $browser->assertSee('Materi tidak valid.')
                ->shot('Fakhri/sprint_2/TC.QuizUpdate.005-step1-materi-admin-lain');

            $this->submitHiddenForm($browser, '/admin/quizzes/'.$quizA->id, 'PUT', $this->quizPayload($material1->id, 'Kuis A Satu Opsi', [
                $this->questionPayload('Satu opsi saja', ['Hanya satu'], 0, $q1->id),
            ]));
            $browser->assertSee('Soal 1: minimal 2 opsi jawaban.')
                ->shot('Fakhri/sprint_2/TC.QuizUpdate.005-step1-satu-opsi');

            $this->submitHiddenForm($browser, '/admin/quizzes/'.$quizA->id, 'PUT', $this->quizPayload($material1->id, 'Kuis A Duplikat', [
                $this->questionPayload('Opsi duplikat', ['Sama', 'SAMA'], 0, $q1->id),
            ]));
            $browser->assertSee('Soal 1: opsi jawaban tidak boleh sama.')
                ->shot('Fakhri/sprint_2/TC.QuizUpdate.005-step1-opsi-duplikat');
        });

        $quizA->refresh();
        $this->assertSame('Kuis A Tetap', $quizA->title);
        $this->assertSame($material1->id, $quizA->material_id);
        $this->assertSame(2, $q1->options()->count());
    }

    /**
     * Case ID  : TC.QuizUpdate.006
     * Test Case: RBAC update kuis bagi Admin lain, User, Guest (dan Super Admin diizinkan).
     * Expected : Admin B & User ditolak 403; Guest dialihkan ke /login; data tidak berubah; Super Admin berhasil
     *            membuka dan memperbarui kuis.
     */
    public function test_tc_quiz_update_006_rbac_update(): void
    {
        $adminA = $this->makeAdmin();
        $adminB = $this->makeAdmin();
        $superAdmin = $this->makeSuperAdmin();
        $user = $this->makeLearner();
        $material = $this->makeMaterial($adminA, 'Materi RBAC Update');
        $quiz = $this->makeQuizWithQuestions(1, 2, ['title' => 'Kuis Milik Admin A'], $material);
        $q1 = $quiz->questions->first();
        $payload = $this->quizPayload($material->id, 'Kuis Dibajak', [
            $this->questionPayload('Soal dibajak', ['Ya', 'Tidak'], 0, $q1->id),
        ]);

        $this->browse(function (Browser $browser) use ($adminB, $superAdmin, $user, $quiz, $payload, $q1) {
            $browser->loginAs($adminB)
                ->visit('/admin/quizzes/'.$quiz->id.'/edit')
                ->assertSee('403')
                ->assertMissing('@quiz-form')
                ->shot('Fakhri/sprint_2/TC.QuizUpdate.006-step1-admin-b-get')
                ->visit('/admin/quizzes');
            $this->submitHiddenForm($browser, '/admin/quizzes/'.$quiz->id, 'PUT', $payload);
            $browser->assertSee('403')->shot('Fakhri/sprint_2/TC.QuizUpdate.006-step1-admin-b-put');

            $browser->loginAs($user)
                ->visit('/admin/quizzes/'.$quiz->id.'/edit')
                ->assertSee('403')
                ->shot('Fakhri/sprint_2/TC.QuizUpdate.006-step1-user-get')
                ->visit('/');
            $this->submitHiddenForm($browser, '/admin/quizzes/'.$quiz->id, 'PUT', $payload);
            $browser->assertSee('403')->shot('Fakhri/sprint_2/TC.QuizUpdate.006-step1-user-put');

            $browser->logout()
                ->visit('/admin/quizzes/'.$quiz->id.'/edit')
                ->assertPathIs('/login')
                ->shot('Fakhri/sprint_2/TC.QuizUpdate.006-step1-guest-get')
                ->visit('/');
            $this->submitHiddenForm($browser, '/admin/quizzes/'.$quiz->id, 'PUT', $payload);
            $browser->assertPathIs('/login')->shot('Fakhri/sprint_2/TC.QuizUpdate.006-step1-guest-put');

            $this->assertSame('Kuis Milik Admin A', $quiz->fresh()->title, 'Data tidak berubah setelah percobaan ilegal.');
            $this->assertSame($q1->question_text, $q1->fresh()->question_text);

            // Super Admin diizinkan.
            $browser->loginAs($superAdmin)
                ->visit('/admin/quizzes/'.$quiz->id.'/edit')
                ->assertInputValue('@quiz-title-input', 'Kuis Milik Admin A')
                ->type('@quiz-title-input', 'Kuis Diperbarui Super Admin');
            $this->clickCentered($browser, '@quiz-submit');
            $browser->waitForLocation('/admin/quizzes/'.$quiz->id)
                ->assertSee('Kuis berhasil diperbarui.')
                ->shot('Fakhri/sprint_2/TC.QuizUpdate.006-step1-superadmin');
        });

        $this->assertSame('Kuis Diperbarui Super Admin', $quiz->fresh()->title);
    }

    /**
     * Case ID  : TC.QuizUpdate.007
     * Test Case: Simpan kuis dengan materi tidak berubah, termasuk kuis legacy tanpa materi.
     * Expected : Kedua pembaruan berhasil karena materialUnchanged() melewati pengecekan ulang materi;
     *            material_id tetap (kuis legacy tetap NULL).
     */
    public function test_tc_quiz_update_007_simpan_tanpa_ganti_materi_dan_legacy(): void
    {
        $admin = $this->makeAdmin();
        $material = $this->makeMaterial($admin, 'Materi Tidak Berubah');
        $quiz = $this->makeQuizWithQuestions(1, 2, ['title' => 'Kuis Normal'], $material);
        $legacy = $this->makeQuizWithQuestions(1, 2, ['title' => 'Kuis Legacy', 'material_id' => null, 'created_by' => $admin->id]);

        $this->browse(function (Browser $browser) use ($admin, $quiz, $legacy, $material) {
            $browser->loginAs($admin)
                ->visit('/admin/quizzes/'.$quiz->id.'/edit')
                ->assertSelected('@quiz-material-select', (string) $material->id)
                ->type('@quiz-title-input', 'Kuis Normal Revisi');
            $this->clickCentered($browser, '@quiz-submit');
            $browser->waitForLocation('/admin/quizzes/'.$quiz->id)
                ->assertSee('Kuis berhasil diperbarui.')
                ->shot('Fakhri/sprint_2/TC.QuizUpdate.007-step1-normal');

            $browser->visit('/admin/quizzes/'.$legacy->id.'/edit')
                ->assertSelected('@quiz-material-select', '')
                ->assertSeeIn('@quiz-material-select', '— Tanpa materi (kuis lama) —')
                ->type('@quiz-title-input', 'Kuis Legacy Revisi');
            $this->clickCentered($browser, '@quiz-submit');
            $browser->waitForLocation('/admin/quizzes/'.$legacy->id)
                ->assertSee('Kuis berhasil diperbarui.')
                ->shot('Fakhri/sprint_2/TC.QuizUpdate.007-step1-legacy');
        });

        $this->assertSame('Kuis Normal Revisi', $quiz->fresh()->title);
        $this->assertSame($material->id, $quiz->fresh()->material_id);
        $this->assertSame('Kuis Legacy Revisi', $legacy->fresh()->title);
        $this->assertNull($legacy->fresh()->material_id);
    }
}
