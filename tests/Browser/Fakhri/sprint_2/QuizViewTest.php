<?php

namespace Tests\Browser\Fakhri\sprint_2;

use App\Models\Quiz;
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
 * PBI-15 — Melihat & Mengerjakan Kuis (TC.QuizView.001–008).
 */
#[Group('fakhri')]
#[Group('sprint2')]
class QuizViewTest extends DuskTestCase
{
    use BuildsSprint2Data, CreatesTestUsers, DatabaseMigrations, FakhriSprint2Helpers, SendsRawRequests;

    /**
     * Case ID  : TC.QuizView.001
     * Test Case: Daftar kuis, pencarian judul kuis/materi, paginasi 10, dan detail kuis di panel Admin & Super Admin.
     * Expected : Admin A hanya melihat kuisnya (tanpa kolom pembuat), halaman 1 berisi 10 baris dan halaman 2 berisi 1
     *            baris dengan query pencarian terjaga, tautan dari detail materi tepat; detail menampilkan soal, opsi,
     *            kunci, jumlah percobaan, peserta unik, dan rata-rata 1 desimal; Super Admin melihat semua kuis + pembuat.
     * Catatan  : Query agregat & anti N+1 tidak diukur di Dusk (aturan 16), lihat Admin/QuizIndexShowTest.
     */
    public function test_tc_quiz_view_001_daftar_cari_paginasi_detail(): void
    {
        $adminA = $this->makeAdmin(['name' => 'Admin Alfa']);
        $adminB = $this->makeAdmin(['name' => 'Admin Beta']);
        $superAdmin = $this->makeSuperAdmin();

        $quizzes = collect(range(1, 11))->map(function (int $n) use ($adminA) {
            $material = $this->makeMaterial($adminA, sprintf('Materi Alfa %02d', $n));

            return $this->makeQuizWithQuestions(3, 3, ['title' => sprintf('Kuis Karier %02d', $n)], $material);
        });
        $detailQuiz = $quizzes->first();
        $detailQuiz->material->update(['title' => 'Materi Negosiasi Gaji']);
        $quizB = $this->makeQuizWithQuestions(1, 2, ['title' => 'Kuis Karier Admin Beta'], $this->makeMaterial($adminB, 'Materi Beta'));
        $materialWithoutQuiz = $this->makeMaterial($adminA, 'Materi Alfa Tanpa Kuis');

        // Ringkasan detail: Budi 2x (100 & 66,67), Sari 1x (33,33) → 3 percobaan, 2 peserta, rata-rata 66,7.
        $budi = $this->makeUser(['name' => 'Budi']);
        $sari = $this->makeUser(['name' => 'Sari']);
        $this->makeAttempt($budi, $detailQuiz, 3, now()->subDays(2));
        $this->makeAttempt($budi, $detailQuiz, 2, now()->subDay());
        $this->makeAttempt($sari, $detailQuiz, 1, now());

        $this->browse(function (Browser $browser) use ($adminA, $superAdmin, $detailQuiz, $quizB, $materialWithoutQuiz) {
            // Langkah 1: daftar milik Admin A saja, tanpa kolom Pembuat, 10 baris di halaman 1.
            $browser->loginAs($adminA)
                ->visit('/admin/quizzes')
                ->assertDontSee('Kuis Karier Admin Beta')
                ->assertDontSeeIn('@quizzes-table thead', 'Pembuat');
            $this->assertSame(10, $this->countElements($browser, '[dusk^="quiz-row-"]'));
            $browser->shot('Fakhri/sprint_2/TC.QuizView.001-step1');

            // Pencarian judul kuis + paginasi dengan query terjaga.
            $browser->type('@quiz-search-input', 'Karier')
                ->clickAndWaitForReload('@quiz-search-button')
                ->assertQueryStringHas('search', 'Karier');
            $this->assertSame(10, $this->countElements($browser, '[dusk^="quiz-row-"]'));

            $browser->assertPresent('.pagination a[href*="page=2"][href*="search=Karier"]');
            $this->clickVisibleAndWaitForReload($browser, '.pagination a[href*="page=2"]');
            $browser->assertQueryStringHas('search', 'Karier')
                ->assertQueryStringHas('page', '2')
                ->assertDontSee('Kuis Karier Admin Beta');
            $this->assertSame(1, $this->countElements($browser, '[dusk^="quiz-row-"]'));
            $browser->shot('Fakhri/sprint_2/TC.QuizView.001-step1-halaman-2');

            // Pencarian berdasarkan judul materi.
            $browser->visit('/admin/quizzes?search='.urlencode('Negosiasi'))
                ->assertSeeIn('@quiz-row-'.$detailQuiz->id, 'Kuis Karier 01')
                ->assertSeeIn('@quiz-row-'.$detailQuiz->id, 'Materi Negosiasi Gaji');
            $this->assertSame(1, $this->countElements($browser, '[dusk^="quiz-row-"]'));
            $browser->shot('Fakhri/sprint_2/TC.QuizView.001-step1-cari-materi');

            // Tautan dari detail materi: ke kuis yang ada, atau ke buat kuis dengan materi terpilih.
            $browser->visit('/admin/materials/'.$detailQuiz->material_id)
                ->assertAttributeContains('@material-quiz-link', 'href', '/admin/quizzes/'.$detailQuiz->id)
                ->visit('/admin/materials/'.$materialWithoutQuiz->id)
                ->assertAttributeContains('@material-create-quiz-link', 'href', '/admin/quizzes/create?material='.$materialWithoutQuiz->id)
                ->clickAndWaitForReload('@material-create-quiz-link')
                ->assertSelected('@quiz-material-select', (string) $materialWithoutQuiz->id)
                ->shot('Fakhri/sprint_2/TC.QuizView.001-step1-tautan-materi');

            // Langkah 2: detail kuis.
            $correctOption = $detailQuiz->questions->first()->options->firstWhere('is_correct', true);
            $browser->visit('/admin/quizzes/'.$detailQuiz->id)
                ->assertSee('Daftar Soal (3)')
                ->assertSeeIn('@quiz-question-1', $detailQuiz->questions->first()->question_text)
                ->assertSeeIn('@quiz-question-3', $detailQuiz->questions->last()->question_text)
                ->assertSeeIn('@quiz-question-1 [dusk="answer-key"]', $correctOption->option_text)
                ->assertSeeIn('@quiz-question-1 [dusk="answer-key"]', 'Kunci')
                ->assertSeeIn('@stat-attempts', '3')
                ->assertSeeIn('@stat-participants', '2')
                ->assertSeeIn('@stat-average', '66,7');
            $this->assertSame(3, $this->countElements($browser, '[dusk="answer-key"]'), 'Satu kunci per soal.');
            $this->assertSame(9, $this->countElements($browser, '[dusk="quiz-question-list"] li li'), 'Seluruh opsi tampil.');
            $browser->shot('Fakhri/sprint_2/TC.QuizView.001-step2');

            // Super Admin: seluruh kuis lintas admin + kolom Pembuat.
            $browser->loginAs($superAdmin)
                ->visit('/admin/quizzes?search='.urlencode('Admin Beta'))
                ->assertSeeIn('@quizzes-table thead', 'Pembuat')
                ->assertSeeIn('@quiz-row-'.$quizB->id, 'Admin Beta')
                ->visit('/admin/quizzes?search='.urlencode('Kuis Karier 01'))
                ->assertSeeIn('@quiz-row-'.$detailQuiz->id, 'Admin Alfa')
                ->visit('/admin/quizzes?search=Karier')
                ->shot('Fakhri/sprint_2/TC.QuizView.001-step2-superadmin');
            $this->assertSame(10, $this->countElements($browser, '[dusk^="quiz-row-"]'));

            $browser->visit('/admin/quizzes?search=Karier&page=2');
            $this->assertSame(2, $this->countElements($browser, '[dusk^="quiz-row-"]'), 'Super Admin melihat 12 kuis (10 + 2).');
        });
    }

    /**
     * Case ID  : TC.QuizView.002
     * Test Case: Alur lengkap pengerjaan kuis oleh Pengguna setelah video selesai hingga halaman hasil.
     * Expected : Tombol kuis terbuka, 3 soal tampil; 2 benar 1 salah → attempt & 3 jawaban tersimpan, skor 66.67,
     *            redirect ke /kuis/hasil/{attempt} dengan flash 'Jawaban berhasil dikirim.'.
     */
    public function test_tc_quiz_view_002_alur_kerjakan_kuis_hingga_hasil(): void
    {
        $admin = $this->makeAdmin();
        $material = $this->makeMaterial($admin, 'Materi Personal Branding');
        $quiz = $this->makeQuizWithQuestions(3, 3, ['title' => 'Kuis Personal Branding'], $material);
        $user = $this->makeLearner();
        $this->completeVideo($user, $material);

        [$q1, $q2, $q3] = $quiz->questions->all();

        $this->browse(function (Browser $browser) use ($user, $material, $quiz, $q1, $q2, $q3) {
            // Langkah 1: tombol kuis terbuka → halaman kuis berisi 3 soal.
            $browser->loginAs($user)
                ->visit('/e-learning/'.$material->id)
                ->assertMissing('@quiz-locked-help')
                ->assertAttributeContains('@quiz-button', 'href', '/kuis/'.$quiz->id)
                ->shot('Fakhri/sprint_2/TC.QuizView.002-step1-materi');

            $this->clickCentered($browser, '@quiz-button');
            $browser->waitForLocation('/kuis/'.$quiz->id)
                ->assertSeeIn('@quiz-title', 'Kuis Personal Branding')
                ->assertVisible('@question-1')
                ->assertVisible('@question-2')
                ->assertVisible('@question-3')
                ->assertMissing('@question-4');
            $this->assertSame(9, $this->countElements($browser, 'input[type="radio"][name^="answers["]'));
            $browser->shot('Fakhri/sprint_2/TC.QuizView.002-step1');

            // Langkah 2: 2 jawaban benar, 1 salah.
            $this->clickCentered($browser, "label[for='answer-{$q1->options->firstWhere('is_correct', true)->id}']");
            $this->clickCentered($browser, "label[for='answer-{$q2->options->firstWhere('is_correct', true)->id}']");
            $this->clickCentered($browser, "label[for='answer-{$q3->options->firstWhere('is_correct', false)->id}']");
            $browser->assertSeeIn('@quiz-progress-label', '3 dari 3 soal terjawab');
            $this->clickCentered($browser, '@quiz-submit');

            $browser->waitForText('Jawaban berhasil dikirim.');
            $attempt = QuizAttempt::where('user_id', $user->id)->where('quiz_id', $quiz->id)->firstOrFail();
            $browser->assertPathIs('/kuis/hasil/'.$attempt->id)
                ->assertSeeIn('@result-score', '66,67')
                ->assertSeeIn('@result-correct', '2')
                ->assertSeeIn('@result-incorrect', '1')
                ->assertVisible('@result-question-1')
                ->assertVisible('@result-question-3')
                ->shot('Fakhri/sprint_2/TC.QuizView.002-step2');
        });

        $attempt = QuizAttempt::where('user_id', $user->id)->sole();
        $this->assertSame(2, $attempt->correct_count);
        $this->assertSame(1, $attempt->incorrect_count);
        $this->assertEquals(66.67, (float) $attempt->score);
        $this->assertNotNull($attempt->completed_at);
        $this->assertSame(3, QuizAnswer::where('attempt_id', $attempt->id)->count());
    }

    /**
     * Case ID  : TC.QuizView.003
     * Test Case: Pengulangan kuis (retake) dan pembaruan nilai terakhir di detail materi.
     * Expected : Attempt ke-2 bernilai 100 tersimpan sebagai baris baru (attempt ke-1 tetap), detail materi
     *            menampilkan nilai terakhir 100.
     * Catatan  : Pengguna sudah memberi rating materi agar kunci rating wajib (nilai >= 70) tidak aktif (dusk.md §9).
     */
    public function test_tc_quiz_view_003_retake_dan_nilai_terakhir(): void
    {
        $admin = $this->makeAdmin();
        $material = $this->makeMaterial($admin, 'Materi Mengulang Kuis');
        $quiz = $this->makeQuizWithQuestions(3, 3, ['title' => 'Kuis Retake'], $material);
        $user = $this->makeLearner();
        $this->completeVideo($user, $material);
        $this->rateMaterial($user, $material);
        $first = $this->makeAttempt($user, $quiz, 2, now()->subHour());

        $this->browse(function (Browser $browser) use ($user, $material, $quiz, $first) {
            $browser->loginAs($user)
                ->visit('/e-learning/'.$material->id)
                ->assertSeeIn('@quiz-last-score', '66,67')
                ->visit('/kuis/'.$quiz->id);

            foreach ($quiz->questions as $question) {
                $this->clickCentered($browser, "label[for='answer-{$question->options->firstWhere('is_correct', true)->id}']");
            }
            $this->clickCentered($browser, '@quiz-submit');

            $browser->waitForText('Jawaban berhasil dikirim.')
                ->assertSeeIn('@result-score', '100')
                ->assertPathIsNot('/kuis/hasil/'.$first->id)
                ->shot('Fakhri/sprint_2/TC.QuizView.003-step1-hasil');

            $browser->visit('/e-learning/'.$material->id)
                ->assertPathIs('/e-learning/'.$material->id)
                ->assertSeeIn('@quiz-last-score', 'Nilai terakhir: 100')
                ->shot('Fakhri/sprint_2/TC.QuizView.003-step1');
        });

        $attempts = QuizAttempt::where('user_id', $user->id)->orderBy('id')->get();
        $this->assertCount(2, $attempts);
        $this->assertEquals(66.67, (float) $attempts[0]->score, 'Attempt ke-1 tetap tersimpan.');
        $this->assertEquals(100.0, (float) $attempts[1]->score);
    }

    /**
     * Case ID  : TC.QuizView.004
     * Test Case: Soal kosong (tidak dijawab) dihitung salah, termasuk 0 soal dijawab.
     * Expected : quiz_answers tetap dibuat dengan selected_option_id NULL & is_correct false;
     *            1 benar 2 kosong → 1/2/33.33; semua kosong → 0.00.
     */
    public function test_tc_quiz_view_004_soal_kosong_dihitung_salah(): void
    {
        $admin = $this->makeAdmin();
        $material = $this->makeMaterial($admin, 'Materi Soal Kosong');
        $quiz = $this->makeQuizWithQuestions(3, 3, ['title' => 'Kuis Soal Kosong'], $material);
        $user = $this->makeLearner();
        $this->completeVideo($user, $material);

        $this->browse(function (Browser $browser) use ($user, $quiz) {
            // 1 soal dijawab benar, 2 dibiarkan kosong.
            $browser->loginAs($user)->visit('/kuis/'.$quiz->id);
            $this->clickCentered($browser, "label[for='answer-{$quiz->questions->first()->options->firstWhere('is_correct', true)->id}']");
            $browser->assertSeeIn('@quiz-progress-label', '1 dari 3 soal terjawab');
            $this->submitQuizWithUnanswered($browser, 2);

            $browser->waitForText('Jawaban berhasil dikirim.')
                ->assertSeeIn('@result-score', '33,33')
                ->assertSeeIn('@result-correct', '1')
                ->assertSeeIn('@result-incorrect', '2')
                ->shot('Fakhri/sprint_2/TC.QuizView.004-step1');

            // 0 soal dijawab (batas bawah).
            $browser->visit('/kuis/'.$quiz->id);
            $this->submitQuizWithUnanswered($browser, 3);
            $browser->waitForText('Jawaban berhasil dikirim.')
                ->assertSeeIn('@result-score', '0')
                ->assertSeeIn('@result-correct', '0')
                ->assertSeeIn('@result-incorrect', '3')
                ->shot('Fakhri/sprint_2/TC.QuizView.004-step1-nol-jawaban');
        });

        [$oneAnswered, $noneAnswered] = QuizAttempt::where('user_id', $user->id)->orderBy('id')->get()->all();

        $this->assertSame([1, 2], [$oneAnswered->correct_count, $oneAnswered->incorrect_count]);
        $this->assertEquals(33.33, (float) $oneAnswered->score);
        $this->assertSame(3, QuizAnswer::where('attempt_id', $oneAnswered->id)->count());
        $this->assertSame(2, QuizAnswer::where('attempt_id', $oneAnswered->id)->whereNull('selected_option_id')->where('is_correct', false)->count());

        $this->assertSame([0, 3], [$noneAnswered->correct_count, $noneAnswered->incorrect_count]);
        $this->assertEquals(0.0, (float) $noneAnswered->score);
        $this->assertSame(3, QuizAnswer::where('attempt_id', $noneAnswered->id)->whereNull('selected_option_id')->where('is_correct', false)->count());
    }

    /**
     * Case ID  : TC.QuizView.005
     * Test Case: Penguncian kuis sebelum video selesai (UI & bypass URL langsung GET/POST).
     * Expected : Tombol kuis terkunci; GET & POST dialihkan ke /e-learning/{material} dengan flash
     *            'Tonton video sampai selesai untuk membuka kuis.' dan tidak ada attempt tersimpan.
     */
    public function test_tc_quiz_view_005_kuis_terkunci_sebelum_video_selesai(): void
    {
        $admin = $this->makeAdmin();
        $material = $this->makeMaterial($admin, 'Materi Belum Ditonton');
        $quiz = $this->makeQuizWithQuestions(3, 3, ['title' => 'Kuis Terkunci'], $material);
        $user = $this->makeLearner();
        $question = $quiz->questions->first();

        $this->browse(function (Browser $browser) use ($user, $material, $quiz, $question) {
            $browser->loginAs($user)
                ->visit('/e-learning/'.$material->id)
                ->assertAttribute('@quiz-button', 'disabled', 'true')
                ->assertSeeIn('@quiz-locked-help', 'Selesaikan video untuk membuka kuis.')
                ->shot('Fakhri/sprint_2/TC.QuizView.005-step1-tombol-terkunci');

            $browser->visit('/kuis/'.$quiz->id)
                ->assertPathIs('/e-learning/'.$material->id)
                ->assertSee('Tonton video sampai selesai untuk membuka kuis.')
                ->shot('Fakhri/sprint_2/TC.QuizView.005-step1-get');

            $this->submitHiddenForm($browser, '/kuis/'.$quiz->id.'/submit', 'POST', [
                'answers' => [$question->id => $question->options->first()->id],
            ]);
            $browser->assertPathIs('/e-learning/'.$material->id)
                ->assertSee('Tonton video sampai selesai untuk membuka kuis.')
                ->shot('Fakhri/sprint_2/TC.QuizView.005-step1-post');
        });

        $this->assertDatabaseCount('quiz_attempts', 0);
    }

    /**
     * Case ID  : TC.QuizView.006
     * Test Case: Penolakan manipulasi payload jawaban dan kuis yang tidak tersedia (404).
     * Expected : Opsi milik soal lain / soal milik kuis lain ditolak 'Jawaban tidak valid. Muat ulang halaman kuis
     *            lalu coba lagi.' tanpa attempt baru; kuis tanpa soal & kuis bermateri draf → 404.
     */
    public function test_tc_quiz_view_006_manipulasi_jawaban_dan_404(): void
    {
        $admin = $this->makeAdmin();
        $materialA = $this->makeMaterial($admin, 'Materi Kuis A');
        $quizA = $this->makeQuizWithQuestions(2, 3, ['title' => 'Kuis A'], $materialA);
        $quizB = $this->makeQuizWithQuestions(1, 2, ['title' => 'Kuis B'], $this->makeMaterial($admin, 'Materi Kuis B'));
        $emptyQuiz = Quiz::factory()->create(['title' => 'Kuis Tanpa Soal', 'material_id' => $this->makeMaterial($admin, 'Materi Kuis Kosong')->id, 'created_by' => $admin->id]);
        $draftMaterial = $this->makeMaterial($admin, 'Materi Draf', ['is_published' => false]);
        $draftQuiz = $this->makeQuizWithQuestions(1, 2, ['title' => 'Kuis Materi Draf'], $draftMaterial);

        $user = $this->makeLearner();
        $this->completeVideo($user, $materialA);
        $this->completeVideo($user, $emptyQuiz->material);
        $this->completeVideo($user, $draftMaterial);

        [$a1, $a2] = $quizA->questions->all();
        $b1 = $quizB->questions->first();

        $this->browse(function (Browser $browser) use ($user, $quizA, $emptyQuiz, $draftQuiz, $a1, $a2, $b1) {
            // Langkah 1a: answers[soalA1] = opsi milik soal A2.
            $browser->loginAs($user)->visit('/kuis/'.$quizA->id);
            $this->submitHiddenForm($browser, '/kuis/'.$quizA->id.'/submit', 'POST', [
                'answers' => [$a1->id => $a2->options->first()->id],
            ]);
            $browser->assertPathIs('/kuis/'.$quizA->id)
                ->assertSeeIn('@answers-error', 'Jawaban tidak valid. Muat ulang halaman kuis lalu coba lagi.')
                ->shot('Fakhri/sprint_2/TC.QuizView.006-step1-opsi-soal-lain');

            // Langkah 1b: answers[soal milik Kuis B].
            $this->submitHiddenForm($browser, '/kuis/'.$quizA->id.'/submit', 'POST', [
                'answers' => [$b1->id => $b1->options->first()->id],
            ]);
            $browser->assertPathIs('/kuis/'.$quizA->id)
                ->assertSeeIn('@answers-error', 'Jawaban tidak valid. Muat ulang halaman kuis lalu coba lagi.')
                ->shot('Fakhri/sprint_2/TC.QuizView.006-step1-soal-kuis-lain');

            // Langkah 2: kuis tanpa soal & kuis dengan materi draf.
            $browser->visit('/kuis/'.$emptyQuiz->id)
                ->assertSee('404')
                ->assertDontSee('Kuis Tanpa Soal')
                ->shot('Fakhri/sprint_2/TC.QuizView.006-step2-tanpa-soal');
            $browser->visit('/kuis/'.$draftQuiz->id)
                ->assertSee('404')
                ->assertDontSee('Kuis Materi Draf')
                ->shot('Fakhri/sprint_2/TC.QuizView.006-step2-materi-draf');
        });

        $this->assertDatabaseCount('quiz_attempts', 0);
    }

    /**
     * Case ID  : TC.QuizView.007
     * Test Case: Isolasi hak akses kuis Admin, pengerjaan kuis, dan halaman hasil antar-Pengguna.
     * Expected : Admin B → /admin/quizzes/{kuisAdminA} 403; User B → /kuis/hasil/{attemptUserA} 403; /kuis/{quiz}
     *            untuk Admin & Super Admin 403 (tombol kuis tidak tampil bagi Admin di detail materi); Guest → /login.
     */
    public function test_tc_quiz_view_007_rbac_admin_user_guest(): void
    {
        $adminA = $this->makeAdmin();
        $adminB = $this->makeAdmin();
        $superAdmin = $this->makeSuperAdmin();
        $material = $this->makeMaterial($adminA, 'Materi RBAC Kuis');
        $quiz = $this->makeQuizWithQuestions(2, 2, ['title' => 'Kuis Rahasia Admin A'], $material);
        $userA = $this->makeLearner(['name' => 'Pengguna A']);
        $userB = $this->makeLearner(['name' => 'Pengguna B']);
        $attemptA = $this->makeAttempt($userA, $quiz, 1);

        $this->browse(function (Browser $browser) use ($adminA, $adminB, $superAdmin, $material, $quiz, $userB, $attemptA) {
            // Langkah 1.
            $browser->loginAs($adminB)
                ->visit('/admin/quizzes/'.$quiz->id)
                ->assertSee('403')
                ->assertDontSee('Kuis Rahasia Admin A')
                ->shot('Fakhri/sprint_2/TC.QuizView.007-step1-admin-b');

            $browser->loginAs($userB)
                ->visit('/kuis/hasil/'.$attemptA->id)
                ->assertSee('403')
                ->assertDontSee('Ringkasan Jawaban')
                ->shot('Fakhri/sprint_2/TC.QuizView.007-step1-user-b');

            // Langkah 2: Admin pemilik materi tidak melihat tombol kuis dan /kuis ditolak.
            $browser->loginAs($adminA)
                ->visit('/e-learning/'.$material->id)
                ->assertSeeIn('@title', 'Materi RBAC Kuis')
                ->assertMissing('@quiz-button')
                ->visit('/kuis/'.$quiz->id)
                ->assertSee('403')
                ->shot('Fakhri/sprint_2/TC.QuizView.007-step2-admin');

            $browser->loginAs($superAdmin)
                ->visit('/kuis/'.$quiz->id)
                ->assertSee('403')
                ->shot('Fakhri/sprint_2/TC.QuizView.007-step2-superadmin');

            $browser->logout()
                ->visit('/kuis/'.$quiz->id)
                ->assertPathIs('/login')
                ->shot('Fakhri/sprint_2/TC.QuizView.007-step2-guest');
        });
    }

    /**
     * Case ID  : TC.QuizView.008
     * Test Case: Kuis legacy tanpa materi, label materi terhapus di admin, dan empty state terpisah.
     * Expected : Kuis legacy terbuka & bisa disubmit tanpa progres video; materi terhapus berlabel khusus tanpa
     *            tautan rusak; empty state "belum ada data" berbeda dari "pencarian kosong".
     * Catatan  : Status Sebagian — bagian "daftar berjalan tanpa N+1 query" tidak diukur di Dusk (aturan 16);
     *            terverifikasi di Admin/QuizIndexShowTest.
     */
    public function test_tc_quiz_view_008_kuis_legacy_dan_materi_terhapus(): void
    {
        $admin = $this->makeAdmin();
        $emptyAdmin = $this->makeAdmin(['name' => 'Admin Belum Punya Kuis']);
        $legacyQuiz = $this->makeQuizWithQuestions(2, 2, ['title' => 'Kuis Legacy Tanpa Materi', 'material_id' => null, 'created_by' => $admin->id]);
        $deletedMaterial = $this->makeMaterial($admin, 'Materi Yang Dihapus');
        $orphanQuiz = $this->makeQuizWithQuestions(1, 2, ['title' => 'Kuis Materi Terhapus'], $deletedMaterial);
        $deletedMaterial->delete();
        $user = $this->makeLearner();

        $this->browse(function (Browser $browser) use ($admin, $emptyAdmin, $legacyQuiz, $orphanQuiz, $deletedMaterial, $user) {
            // Langkah 1: kuis legacy terbuka tanpa progres video lalu disubmit.
            $browser->loginAs($user)
                ->visit('/kuis/'.$legacyQuiz->id)
                ->assertPathIs('/kuis/'.$legacyQuiz->id)
                ->assertSeeIn('@quiz-title', 'Kuis Legacy Tanpa Materi');
            $this->clickCentered($browser, "label[for='answer-{$legacyQuiz->questions->first()->options->firstWhere('is_correct', true)->id}']");
            $browser->shot('Fakhri/sprint_2/TC.QuizView.008-step1-form');
            $this->submitQuizWithUnanswered($browser, 1);
            $browser->waitForText('Jawaban berhasil dikirim.')
                ->assertSeeIn('@result-score', '50')
                ->shot('Fakhri/sprint_2/TC.QuizView.008-step1');

            // Langkah 2: label materi terhapus di daftar & detail tanpa tautan.
            $browser->loginAs($admin)
                ->visit('/admin/quizzes')
                ->assertSeeIn('@quiz-row-'.$orphanQuiz->id, 'Materi dihapus')
                ->assertPresent('@quiz-row-'.$orphanQuiz->id.' [dusk="material-deleted-badge"]')
                ->assertSeeIn('@quiz-row-'.$legacyQuiz->id, '—')
                ->shot('Fakhri/sprint_2/TC.QuizView.008-step2-daftar');

            $browser->visit('/admin/quizzes/'.$orphanQuiz->id)
                ->assertPresent('@material-deleted-badge')
                ->assertMissing('@quiz-material-link');
            $this->assertSame(0, $this->countLinksEndingWith($browser, '/admin/materials/'.$deletedMaterial->id), 'Tidak ada tautan ke materi terhapus.');
            $browser->shot('Fakhri/sprint_2/TC.QuizView.008-step2-detail');

            // Empty state terpisah: belum ada data vs pencarian kosong.
            $browser->visit('/admin/quizzes?search=TidakAdaKuisSeperti')
                ->assertSeeIn('@quiz-empty-state', 'Kuis tidak ditemukan')
                ->assertSeeIn('@quiz-empty-state', '"TidakAdaKuisSeperti"')
                ->shot('Fakhri/sprint_2/TC.QuizView.008-step2-cari-kosong');

            $browser->loginAs($emptyAdmin)
                ->visit('/admin/quizzes')
                ->assertSeeIn('@quiz-empty-state', 'Belum ada kuis')
                ->assertDontSeeIn('@quiz-empty-state', 'Kuis tidak ditemukan')
                ->shot('Fakhri/sprint_2/TC.QuizView.008-step2-belum-ada');
        });

        $this->assertSame(1, QuizAttempt::where('quiz_id', $legacyQuiz->id)->whereNotNull('completed_at')->count());
    }
}
