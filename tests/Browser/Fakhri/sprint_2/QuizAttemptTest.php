<?php

namespace Tests\Browser\Fakhri\sprint_2;

use App\Models\AnswerOption;
use App\Models\Question;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Concerns\BuildsSprint2Data;
use Tests\Browser\Concerns\CreatesTestUsers;
use Tests\Browser\Concerns\SendsRawRequests;
use Tests\DuskTestCase;

/**
 * PBI-41 — Meninjau Jawaban Peserta Kuis (TC.QuizAttempt.001–006).
 */
#[Group('fakhri')]
#[Group('sprint2')]
class QuizAttemptTest extends DuskTestCase
{
    use BuildsSprint2Data, CreatesTestUsers, DatabaseMigrations, FakhriSprint2Helpers, SendsRawRequests;

    /**
     * Case ID  : TC.QuizAttempt.001
     * Test Case: Daftar percobaan peserta, nomor percobaan ke-N, pencarian nama, dan paginasi 10 di detail kuis.
     * Expected : Hanya 12 percobaan selesai yang tampil (yang belum selesai tidak), halaman 1 berisi 10 baris,
     *            percobaan Budi berlabel ke-1 dan ke-2; pencarian 'Budi' hanya menampilkan milik Budi, query
     *            pencarian terjaga saat pindah halaman, dan empty state muncul bila tidak ada kecocokan.
     * Catatan  : Status Sebagian — "jumlah query SQL konstan tanpa N+1" tidak diukur di Dusk (aturan 16);
     *            terverifikasi di Admin/QuizAttemptReviewTest. Label UI memakai format "ke-1"/"ke-2"
     *            (test plan menulis "Percobaan #1/#2").
     */
    public function test_tc_quiz_attempt_001_daftar_percobaan_nomor_cari_paginasi(): void
    {
        $admin = $this->makeAdmin();
        $quiz = $this->makeQuizWithQuestions(3, 3, ['title' => 'Kuis Daftar Percobaan'], $this->makeMaterial($admin, 'Materi Percobaan'));

        $budi = $this->makeUser(['name' => 'Budi Santoso']);
        $budiFirst = $this->makeAttempt($budi, $quiz, 1, now()->subHour());
        $budiSecond = $this->makeAttempt($budi, $quiz, 3, now());
        foreach (range(1, 10) as $n) {
            $this->makeAttempt($this->makeUser(['name' => sprintf('Peserta %02d', $n)]), $quiz, 2, now()->subDays($n));
        }
        QuizAttempt::create([
            'user_id' => $this->makeUser(['name' => 'Peserta Belum Selesai'])->id,
            'quiz_id' => $quiz->id,
            'started_at' => now(),
        ]);

        $this->browse(function (Browser $browser) use ($admin, $quiz, $budiFirst, $budiSecond) {
            // Langkah 1.
            $browser->loginAs($admin)
                ->visit('/admin/quizzes/'.$quiz->id)
                ->assertSeeIn('@stat-attempts', '12')
                ->assertSeeIn('@stat-participants', '11')
                ->assertSeeIn('@attempt-row-'.$budiSecond->id, 'Budi Santoso')
                ->assertSeeIn('@attempt-row-'.$budiSecond->id, 'ke-2')
                ->assertSeeIn('@attempt-row-'.$budiFirst->id, 'ke-1')
                ->assertDontSee('Peserta Belum Selesai');
            $this->assertSame(10, $this->countElements($browser, '[dusk^="attempt-row-"]'));
            $browser->shot('Fakhri/sprint_2/TC.QuizAttempt.001-step1');

            $this->clickVisibleAndWaitForReload($browser, '[dusk="quiz-attempts"] .pagination a[href*="page=2"]');
            $browser->assertQueryStringHas('page', '2')->assertDontSee('Peserta Belum Selesai');
            $this->assertSame(2, $this->countElements($browser, '[dusk^="attempt-row-"]'));
            $browser->shot('Fakhri/sprint_2/TC.QuizAttempt.001-step1-halaman-2');

            // Langkah 2: cari 'Budi'.
            $browser->visit('/admin/quizzes/'.$quiz->id)
                ->type('@attempt-search-input', 'Budi')
                ->clickAndWaitForReload('@attempt-search-button')
                ->assertQueryStringHas('search', 'Budi')
                ->assertSeeIn('@attempt-row-'.$budiFirst->id, 'ke-1')
                ->assertSeeIn('@attempt-row-'.$budiSecond->id, 'ke-2')
                ->assertDontSee('Peserta 01');
            $this->assertSame(2, $this->countElements($browser, '[dusk^="attempt-row-"]'));
            $browser->shot('Fakhri/sprint_2/TC.QuizAttempt.001-step2');

            // Pindah halaman dengan query pencarian (12 nama memuat huruf "s").
            $browser->visit('/admin/quizzes/'.$quiz->id.'?search=s')
                ->assertPresent('[dusk="quiz-attempts"] .pagination a[href*="page=2"][href*="search=s"]');
            $this->clickVisibleAndWaitForReload($browser, '[dusk="quiz-attempts"] .pagination a[href*="page=2"]');
            $browser->assertQueryStringHas('search', 's')->assertQueryStringHas('page', '2');
            $this->assertSame(2, $this->countElements($browser, '[dusk^="attempt-row-"]'));
            $browser->shot('Fakhri/sprint_2/TC.QuizAttempt.001-step2-halaman-2-search');

            // Tidak ada kecocokan → empty state pencarian.
            $browser->visit('/admin/quizzes/'.$quiz->id.'?search=Zulkarnain')
                ->assertSeeIn('@attempts-empty-state', 'Peserta tidak ditemukan')
                ->shot('Fakhri/sprint_2/TC.QuizAttempt.001-step2-kosong');
        });
    }

    /**
     * Case ID  : TC.QuizAttempt.002
     * Test Case: Halaman rincian jawaban peserta bersifat hanya-baca (pemilik & Super Admin).
     * Expected : Nama peserta, nomor percobaan, skor tersimpan 33.33, pilihan peserta, tanda kunci, dan
     *            'Tidak dijawab' untuk soal kosong; email & No. HP peserta tidak ada di HTML; tidak ada input.
     */
    public function test_tc_quiz_attempt_002_rincian_jawaban_read_only(): void
    {
        $admin = $this->makeAdmin();
        $superAdmin = $this->makeSuperAdmin();
        $quiz = $this->makeQuizWithQuestions(3, 3, ['title' => 'Kuis Rincian Jawaban'], $this->makeMaterial($admin, 'Materi Rincian'));
        [$q1, $q2, $q3] = $quiz->questions->all();
        $participant = $this->makeUser(['name' => 'Rina Peserta', 'email' => 'rina.peserta@example.test'], ['phone' => '081234567890']);

        $wrongOption = $q2->options->firstWhere('is_correct', false);
        $attempt = QuizAttempt::create([
            'user_id' => $participant->id,
            'quiz_id' => $quiz->id,
            'score' => 0,
            'correct_count' => 0,
            'incorrect_count' => 0,
            'started_at' => now()->subMinutes(5),
            'completed_at' => now(),
        ]);
        foreach ([[$q1, $q1->options->firstWhere('is_correct', true)], [$q2, $wrongOption], [$q3, null]] as [$question, $option]) {
            QuizAnswer::create([
                'attempt_id' => $attempt->id,
                'question_id' => $question->id,
                'selected_option_id' => $option?->id,
                'is_correct' => (bool) $option?->is_correct,
                'answered_at' => now(),
            ]);
        }
        $attempt->calculateScore();
        $this->assertEquals(33.33, (float) $attempt->fresh()->score);

        $url = '/admin/quizzes/'.$quiz->id.'/percobaan/'.$attempt->id;

        $this->browse(function (Browser $browser) use ($admin, $superAdmin, $url, $q2, $wrongOption) {
            $browser->loginAs($admin)
                ->visit($url)
                ->assertSeeIn('@attempt-participant', 'Rina Peserta')
                ->assertSeeIn('@attempt-summary', 'Percobaan ke-1')
                ->assertSeeIn('@attempt-score', '33,33')
                ->assertSeeIn('@attempt-correct', '1')
                ->assertSeeIn('@attempt-incorrect', '2')
                // Soal 1: pilihan peserta = kunci.
                ->assertSeeIn('@attempt-question-1', 'Benar')
                ->assertPresent('@attempt-question-1 li:has([dusk="chosen-option"]):has([dusk="key-option"])')
                // Soal 2: pilihan salah + kunci di opsi lain.
                ->assertSeeIn('@attempt-question-2', 'Salah')
                ->assertSeeIn('@attempt-question-2 li:has([dusk="chosen-option"])', $wrongOption->option_text)
                ->assertSeeIn('@attempt-question-2 li:has([dusk="key-option"])', $q2->options->firstWhere('is_correct', true)->option_text)
                // Soal 3: tidak dijawab.
                ->assertSeeIn('@attempt-question-3', 'Tidak dijawab')
                ->assertMissing('@attempt-question-3 [dusk="chosen-option"]')
                ->assertPresent('@attempt-question-3 [dusk="key-option"]')
                // Hanya-baca & privasi.
                ->assertSourceMissing('rina.peserta@example.test')
                ->assertSourceMissing('081234567890');
            $this->assertSame(0, $this->countElements($browser, '[dusk^="attempt-question-"] input, [dusk^="attempt-question-"] button, [dusk^="attempt-question-"] textarea'));
            $browser->shot('Fakhri/sprint_2/TC.QuizAttempt.002-step1');

            $browser->loginAs($superAdmin)
                ->visit($url)
                ->assertSeeIn('@attempt-participant', 'Rina Peserta')
                ->assertSeeIn('@attempt-score', '33,33')
                ->assertSeeIn('@attempt-question-3', 'Tidak dijawab')
                ->assertSourceMissing('rina.peserta@example.test')
                ->shot('Fakhri/sprint_2/TC.QuizAttempt.002-step1-superadmin');
        });
    }

    /**
     * Case ID  : TC.QuizAttempt.003
     * Test Case: 404 untuk attempt milik kuis lain (scopeBindings) dan attempt yang belum selesai.
     * Expected : Kedua permintaan mengembalikan 404 Not Found.
     */
    public function test_tc_quiz_attempt_003_404_attempt_kuis_lain_dan_belum_selesai(): void
    {
        $admin = $this->makeAdmin();
        $quizA = $this->makeQuizWithQuestions(1, 2, ['title' => 'Kuis A'], $this->makeMaterial($admin, 'Materi A'));
        $quizB = $this->makeQuizWithQuestions(1, 2, ['title' => 'Kuis B'], $this->makeMaterial($admin, 'Materi B'));
        $attemptB = $this->makeAttempt($this->makeUser(['name' => 'Peserta Kuis B']), $quizB);
        $unfinished = QuizAttempt::create([
            'user_id' => $this->makeUser(['name' => 'Peserta Belum Selesai'])->id,
            'quiz_id' => $quizA->id,
            'started_at' => now(),
        ]);

        $this->browse(function (Browser $browser) use ($admin, $quizA, $attemptB, $unfinished) {
            $browser->loginAs($admin)
                ->visit('/admin/quizzes/'.$quizA->id.'/percobaan/'.$attemptB->id)
                ->assertSee('404')
                ->assertDontSee('Peserta Kuis B')
                ->shot('Fakhri/sprint_2/TC.QuizAttempt.003-step1-kuis-lain');

            $browser->visit('/admin/quizzes/'.$quizA->id.'/percobaan/'.$unfinished->id)
                ->assertSee('404')
                ->assertDontSee('Peserta Belum Selesai')
                ->shot('Fakhri/sprint_2/TC.QuizAttempt.003-step1-belum-selesai');
        });
    }

    /**
     * Case ID  : TC.QuizAttempt.004
     * Test Case: RBAC peninjauan jawaban peserta bagi Admin lain, User, dan Guest.
     * Expected : Admin B & User ditolak 403; Guest diarahkan ke /login.
     */
    public function test_tc_quiz_attempt_004_rbac_review(): void
    {
        $adminA = $this->makeAdmin();
        $adminB = $this->makeAdmin();
        $quiz = $this->makeQuizWithQuestions(1, 2, ['title' => 'Kuis Privat'], $this->makeMaterial($adminA, 'Materi Privat'));
        $participant = $this->makeLearner(['name' => 'Peserta Privat']);
        $attempt = $this->makeAttempt($participant, $quiz);
        $url = '/admin/quizzes/'.$quiz->id.'/percobaan/'.$attempt->id;

        $this->browse(function (Browser $browser) use ($adminB, $participant, $url) {
            $browser->loginAs($adminB)
                ->visit($url)
                ->assertSee('403')
                ->assertDontSee('Peserta Privat')
                ->shot('Fakhri/sprint_2/TC.QuizAttempt.004-step1-admin-b');

            $browser->loginAs($participant)
                ->visit($url)
                ->assertSee('403')
                ->shot('Fakhri/sprint_2/TC.QuizAttempt.004-step1-user');

            $browser->logout()
                ->visit($url)
                ->assertPathIs('/login')
                ->shot('Fakhri/sprint_2/TC.QuizAttempt.004-step1-guest');
        });
    }

    /**
     * Case ID  : TC.QuizAttempt.005
     * Test Case: Empty state saat kuis belum dikerjakan maupun saat pencarian nama tidak cocok.
     * Expected : Masing-masing menampilkan pesan empty state yang sesuai tanpa error tampilan.
     */
    public function test_tc_quiz_attempt_005_empty_state(): void
    {
        $admin = $this->makeAdmin();
        $emptyQuiz = $this->makeQuizWithQuestions(1, 2, ['title' => 'Kuis Belum Dikerjakan'], $this->makeMaterial($admin, 'Materi Kosong'));
        $quiz = $this->makeQuizWithQuestions(1, 2, ['title' => 'Kuis Sudah Dikerjakan'], $this->makeMaterial($admin, 'Materi Isi'));
        $this->makeAttempt($this->makeUser(['name' => 'Andi Peserta']), $quiz);

        $this->browse(function (Browser $browser) use ($admin, $emptyQuiz, $quiz) {
            $browser->loginAs($admin)
                ->visit('/admin/quizzes/'.$emptyQuiz->id)
                ->assertSeeIn('@quiz-stats', 'Belum ada percobaan.')
                ->assertSeeIn('@attempts-empty-state', 'Belum ada percobaan')
                ->assertSeeIn('@attempts-empty-state', 'Percobaan peserta akan muncul di sini setelah kuis dikerjakan.')
                ->assertMissing('@attempts-table')
                ->shot('Fakhri/sprint_2/TC.QuizAttempt.005-step1-belum-dikerjakan');

            $browser->visit('/admin/quizzes/'.$quiz->id.'?search=NamaTidakAda')
                ->assertSeeIn('@attempts-empty-state', 'Peserta tidak ditemukan')
                ->assertSeeIn('@attempts-empty-state', '"NamaTidakAda"')
                ->assertDontSee('Andi Peserta')
                ->assertSeeIn('@stat-attempts', '1')
                ->shot('Fakhri/sprint_2/TC.QuizAttempt.005-step1-cari-kosong');
        });
    }

    /**
     * Case ID  : TC.QuizAttempt.006
     * Test Case: Versi soal lama tetap tampil pasca-edit (PBI-16) & attempt tanpa baris jawaban tidak error.
     * Expected : Teks soal & opsi versi lama (withTrashed) tampil beserta skor tersimpan; attempt tanpa
     *            quiz_answers tetap 200 dengan skor tersimpan dan catatan rincian tidak tersedia.
     * Catatan  : Kondisi "kuis sudah diedit" disiapkan dengan data yang sama seperti hasil syncQuestions():
     *            soal lama di-soft-delete dan versi baru dibuat sebagai baris baru.
     */
    public function test_tc_quiz_attempt_006_versi_soal_lama_dan_attempt_tanpa_jawaban(): void
    {
        $admin = $this->makeAdmin();
        $quiz = $this->makeQuizWithQuestions(2, 2, ['title' => 'Kuis Versi Lama'], $this->makeMaterial($admin, 'Materi Versi Lama'));
        [$oldQuestion] = $quiz->questions->all();
        $oldKey = $oldQuestion->options->firstWhere('is_correct', true)->option_text;
        $attempt = $this->makeAttempt($this->makeUser(['name' => 'Peserta Versi Lama']), $quiz);

        // Admin mengubah soal 1 setelah dijawab → versi lama di-soft-delete, versi baru baris baru.
        $oldQuestion->delete();
        $newQuestion = Question::create(['quiz_id' => $quiz->id, 'question_text' => 'Soal 1 versi revisi admin', 'sort_order' => 1]);
        AnswerOption::create(['question_id' => $newQuestion->id, 'option_text' => 'Opsi revisi benar', 'is_correct' => true, 'sort_order' => 1]);
        AnswerOption::create(['question_id' => $newQuestion->id, 'option_text' => 'Opsi revisi salah', 'is_correct' => false, 'sort_order' => 2]);

        $noAnswers = QuizAttempt::create([
            'user_id' => $this->makeUser(['name' => 'Peserta Tanpa Rincian'])->id,
            'quiz_id' => $quiz->id,
            'score' => 50,
            'correct_count' => 1,
            'incorrect_count' => 1,
            'started_at' => now()->subMinutes(3),
            'completed_at' => now(),
        ]);

        $this->browse(function (Browser $browser) use ($admin, $quiz, $attempt, $oldQuestion, $oldKey, $noAnswers) {
            $browser->loginAs($admin)
                ->visit('/admin/quizzes/'.$quiz->id.'/percobaan/'.$attempt->id)
                ->assertSeeIn('@attempt-score', '100')
                ->assertSeeIn('@attempt-question-1', $oldQuestion->question_text)
                ->assertSeeIn('@attempt-question-1 [dusk="question-changed-note"]', 'Soal ini sudah diubah atau dihapus setelah percobaan.')
                ->assertSeeIn('@attempt-question-1 li:has([dusk="key-option"])', $oldKey)
                ->assertDontSee('Soal 1 versi revisi admin')
                ->assertDontSee('Opsi revisi benar')
                ->shot('Fakhri/sprint_2/TC.QuizAttempt.006-step1');

            $browser->visit('/admin/quizzes/'.$quiz->id.'/percobaan/'.$noAnswers->id)
                ->assertSeeIn('@attempt-participant', 'Peserta Tanpa Rincian')
                ->assertSeeIn('@attempt-score', '50')
                ->assertSeeIn('@attempt-no-details', 'Rincian jawaban tidak tersedia untuk percobaan ini.')
                ->assertDontSee('Server Error')
                ->shot('Fakhri/sprint_2/TC.QuizAttempt.006-step2');
        });
    }
}
