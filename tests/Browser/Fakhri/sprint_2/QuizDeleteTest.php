<?php

namespace Tests\Browser\Fakhri\sprint_2;

use App\Models\AnswerOption;
use App\Models\Question;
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
 * PBI-17 — Menghapus Kuis (TC.QuizDelete.001–005).
 */
#[Group('fakhri')]
#[Group('sprint2')]
class QuizDeleteTest extends DuskTestCase
{
    use BuildsSprint2Data, CreatesTestUsers, DatabaseMigrations, FakhriSprint2Helpers, SendsRawRequests;

    /**
     * Case ID  : TC.QuizDelete.001
     * Test Case: Modal konfirmasi hapus (info jumlah percobaan & tombol Batal) di daftar dan detail kuis.
     * Expected : Modal menampilkan judul kuis dan info sudah dikerjakan 3 kali (nilai tetap tersimpan);
     *            klik Batal menutup modal tanpa menghapus (deleted_at tetap NULL).
     */
    public function test_tc_quiz_delete_001_modal_konfirmasi_dan_batal(): void
    {
        $admin = $this->makeAdmin();
        $quiz = $this->makeQuizWithQuestions(2, 2, ['title' => 'Kuis Akan Dibatalkan'], $this->makeMaterial($admin, 'Materi Modal'));
        foreach (range(1, 3) as $n) {
            $this->makeAttempt($this->makeUser(), $quiz, 1);
        }
        $modal = 'deleteQuizModal-'.$quiz->id;

        $this->browse(function (Browser $browser) use ($admin, $quiz, $modal) {
            // Di halaman daftar.
            $browser->loginAs($admin)->visit('/admin/quizzes');
            $this->clickCentered($browser, '@quiz-delete-'.$quiz->id);
            $this->waitForModalShown($browser, $modal);
            $browser->assertSeeIn('@'.$modal, "Hapus kuis 'Kuis Akan Dibatalkan'?")
                ->assertSeeIn('@'.$modal.'-attempts', 'Kuis sudah dikerjakan 3 kali. Nilai pengguna tetap tersimpan di riwayat.')
                ->shot('Fakhri/sprint_2/TC.QuizDelete.001-step1');

            $browser->click('@'.$modal.'-cancel');
            $this->waitForModalHidden($browser, $modal);
            $browser->assertPathIs('/admin/quizzes')
                ->assertVisible('@quiz-row-'.$quiz->id)
                ->shot('Fakhri/sprint_2/TC.QuizDelete.001-step2');
            $this->assertNull($quiz->fresh()->deleted_at);

            // Di halaman detail.
            $browser->visit('/admin/quizzes/'.$quiz->id);
            $this->clickCentered($browser, '@quiz-delete-button');
            $this->waitForModalShown($browser, 'deleteQuizModal');
            $browser->assertSeeIn('@deleteQuizModal', "Hapus kuis 'Kuis Akan Dibatalkan'?")
                ->assertSeeIn('@deleteQuizModal-attempts', 'Kuis sudah dikerjakan 3 kali.')
                ->shot('Fakhri/sprint_2/TC.QuizDelete.001-step1-detail');

            $browser->click('@deleteQuizModal-cancel');
            $this->waitForModalHidden($browser, 'deleteQuizModal');
            $browser->assertPathIs('/admin/quizzes/'.$quiz->id)
                ->shot('Fakhri/sprint_2/TC.QuizDelete.001-step2-detail');
        });

        $this->assertNull($quiz->fresh()->deleted_at, 'Kuis tidak terhapus setelah Batal.');
    }

    /**
     * Case ID  : TC.QuizDelete.002
     * Test Case: Soft delete kuis, penyembunyian dari pengguna, dan pembuatan kuis baru pada materi yang sama.
     * Expected : deleted_at terisi; soal/opsi/attempt/jawaban utuh; flash 'Kuis berhasil dihapus.'; /kuis/{quiz} 404
     *            dan tombol kuis hilang di detail materi; Admin A berhasil membuat kuis baru untuk Materi X.
     * Catatan  : Setelah kuis dihapus, syarat rating materi cukup "video selesai", sehingga pengguna diberi
     *            rating lebih dulu agar kunci rating wajib tidak aktif di halaman materi (dusk.md §9).
     */
    public function test_tc_quiz_delete_002_soft_delete_dan_kuis_baru(): void
    {
        $admin = $this->makeAdmin();
        $material = $this->makeMaterial($admin, 'Materi X');
        $quiz = $this->makeQuizWithQuestions(2, 3, ['title' => 'Kuis Materi X Lama'], $material);
        $user = $this->makeLearner();
        $this->completeVideo($user, $material);
        $this->rateMaterial($user, $material);
        $attempt = $this->makeAttempt($user, $quiz, 1);

        $counts = fn () => [
            Question::withTrashed()->where('quiz_id', $quiz->id)->count(),
            AnswerOption::whereIn('question_id', $quiz->questions->pluck('id'))->count(),
            QuizAttempt::where('quiz_id', $quiz->id)->count(),
            QuizAnswer::where('attempt_id', $attempt->id)->count(),
        ];
        $before = $counts();
        $modal = 'deleteQuizModal-'.$quiz->id;

        $this->browse(function (Browser $browser) use ($admin, $user, $material, $quiz, $modal) {
            // Langkah 1: konfirmasi hapus lewat modal.
            $browser->loginAs($admin)->visit('/admin/quizzes');
            $this->clickCentered($browser, '@quiz-delete-'.$quiz->id);
            $this->waitForModalShown($browser, $modal);
            $browser->click('@'.$modal.'-confirm')
                ->waitForText('Kuis berhasil dihapus.')
                ->assertPathIs('/admin/quizzes')
                ->assertMissing('@quiz-row-'.$quiz->id)
                ->shot('Fakhri/sprint_2/TC.QuizDelete.002-step1');

            // Langkah 2: pengguna tidak bisa mengakses kuis terhapus.
            $browser->loginAs($user)
                ->visit('/kuis/'.$quiz->id)
                ->assertSee('404')
                ->assertDontSee('Kuis Materi X Lama')
                ->shot('Fakhri/sprint_2/TC.QuizDelete.002-step2-user-404');
            $browser->visit('/e-learning/'.$material->id)
                ->assertSeeIn('@title', 'Materi X')
                ->assertMissing('@quiz-button')
                ->shot('Fakhri/sprint_2/TC.QuizDelete.002-step2-tombol-hilang');

            // Admin A membuat kuis baru untuk Materi X.
            $browser->loginAs($admin)
                ->visit('/admin/quizzes/create')
                ->assertSelectHasOption('@quiz-material-select', (string) $material->id)
                ->select('@quiz-material-select', (string) $material->id)
                ->type('@quiz-title-input', 'Kuis Materi X Baru');
            $this->fillQuestion($browser, 0, 'Soal kuis pengganti?', ['Benar', 'Salah'], 0);
            $this->clickCentered($browser, '@quiz-submit');
            $browser->waitForLocation('/admin/quizzes')
                ->assertSee('Kuis berhasil ditambahkan.')
                ->assertSee('Kuis Materi X Baru')
                ->shot('Fakhri/sprint_2/TC.QuizDelete.002-step2-kuis-baru');
        });

        $this->assertSoftDeleted('quizzes', ['id' => $quiz->id]);
        $this->assertSame($before, $counts(), 'Soal, opsi, attempt, dan jawaban tetap utuh.');
        $this->assertSame(1, Quiz::where('material_id', $material->id)->count());
        $this->assertSame('Kuis Materi X Baru', Quiz::where('material_id', $material->id)->value('title'));
    }

    /**
     * Case ID  : TC.QuizDelete.003
     * Test Case: RBAC hapus kuis oleh Admin lain, User, dan Guest (Super Admin diizinkan).
     * Expected : Admin B & User ditolak 403; Guest dialihkan ke /login; kuis tetap aktif; Super Admin berhasil menghapus.
     * Catatan  : Admin lain/User/Guest tidak punya tombol hapus, sehingga DELETE dikirim langsung (submitHiddenForm).
     */
    public function test_tc_quiz_delete_003_rbac_delete(): void
    {
        $adminA = $this->makeAdmin();
        $adminB = $this->makeAdmin();
        $superAdmin = $this->makeSuperAdmin();
        $user = $this->makeLearner();
        $quiz = $this->makeQuizWithQuestions(1, 2, ['title' => 'Kuis Dilindungi'], $this->makeMaterial($adminA, 'Materi Dilindungi'));
        $action = '/admin/quizzes/'.$quiz->id;

        $this->browse(function (Browser $browser) use ($adminB, $superAdmin, $user, $quiz, $action) {
            $browser->loginAs($adminB)->visit('/admin/quizzes')->assertMissing('@quiz-delete-'.$quiz->id);
            $this->submitHiddenForm($browser, $action, 'DELETE');
            $browser->assertSee('403')->shot('Fakhri/sprint_2/TC.QuizDelete.003-step1-admin-b');

            $browser->loginAs($user)->visit('/');
            $this->submitHiddenForm($browser, $action, 'DELETE');
            $browser->assertSee('403')->shot('Fakhri/sprint_2/TC.QuizDelete.003-step1-user');

            $browser->logout()->visit('/');
            $this->submitHiddenForm($browser, $action, 'DELETE');
            $browser->assertPathIs('/login')->shot('Fakhri/sprint_2/TC.QuizDelete.003-step1-guest');

            $this->assertNull($quiz->fresh()->deleted_at, 'Kuis tetap aktif setelah percobaan ilegal.');

            // Super Admin menghapus lewat modal.
            $browser->loginAs($superAdmin)->visit('/admin/quizzes');
            $this->clickCentered($browser, '@quiz-delete-'.$quiz->id);
            $this->waitForModalShown($browser, 'deleteQuizModal-'.$quiz->id);
            $browser->click('@deleteQuizModal-'.$quiz->id.'-confirm')
                ->waitForText('Kuis berhasil dihapus.')
                ->shot('Fakhri/sprint_2/TC.QuizDelete.003-step1-superadmin');
        });

        $this->assertSoftDeleted('quizzes', ['id' => $quiz->id]);
    }

    /**
     * Case ID  : TC.QuizDelete.004
     * Test Case: Penolakan penghapusan ulang kuis yang sudah di-soft-delete.
     * Expected : DELETE /admin/quizzes/{idTerhapus} mengembalikan 404 tanpa error 500.
     */
    public function test_tc_quiz_delete_004_hapus_ulang_404(): void
    {
        $admin = $this->makeAdmin();
        $quiz = $this->makeQuizWithQuestions(1, 2, ['title' => 'Kuis Sudah Terhapus'], $this->makeMaterial($admin, 'Materi Hapus Ulang'));
        $quiz->delete();
        $deletedAt = $quiz->fresh()->deleted_at;

        $this->browse(function (Browser $browser) use ($admin, $quiz) {
            $browser->loginAs($admin)->visit('/admin/quizzes')->assertDontSee('Kuis Sudah Terhapus');
            $this->submitHiddenForm($browser, '/admin/quizzes/'.$quiz->id, 'DELETE');
            $browser->assertSee('404')
                ->assertDontSee('Server Error')
                ->shot('Fakhri/sprint_2/TC.QuizDelete.004-step1');
        });

        $this->assertEquals($deletedAt, Quiz::withTrashed()->find($quiz->id)->deleted_at, 'deleted_at tidak berubah.');
    }

    /**
     * Case ID  : TC.QuizDelete.005
     * Test Case: Riwayat E-Learning pengguna tetap utuh pasca-penghapusan kuis.
     * Expected : Riwayat menampilkan skor 85 dan nama kuis dengan label 'Konten sudah dihapus' tanpa tautan ke
     *            /kuis/{id}; rata-rata ringkasan tetap akurat.
     */
    public function test_tc_quiz_delete_005_riwayat_tetap_tampil(): void
    {
        $admin = $this->makeAdmin();
        $material = $this->makeMaterial($admin, 'Materi Riwayat Kuis');
        $quiz = $this->makeQuizWithQuestions(20, 2, ['title' => 'Kuis X Terhapus'], $material);
        $otherMaterial = $this->makeMaterial($admin, 'Materi Pembanding');
        $otherQuiz = $this->makeQuizWithQuestions(4, 2, ['title' => 'Kuis Pembanding'], $otherMaterial);

        $user = $this->makeLearner();
        $this->completeVideo($user, $material);
        $this->completeVideo($user, $otherMaterial);
        $attempt = $this->makeAttempt($user, $quiz, 17);
        $this->makeAttempt($user, $otherQuiz, 3);
        $this->assertEquals(85.0, (float) $attempt->score);
        $quiz->delete();

        $this->browse(function (Browser $browser) use ($user, $quiz) {
            $browser->loginAs($user)
                ->visit('/profil/riwayat/e-learning')
                ->assertSee('Kuis X Terhapus')
                ->assertSeeIn('@summary-quizzes-done', '2')
                ->assertSeeIn('@summary-average-score', '80');

            $row = '[dusk^="progress-row-"]:has([dusk="deleted-badge"])';
            $browser->assertSeeIn($row, '85')
                ->assertSeeIn($row, 'Kuis X Terhapus')
                ->assertSeeIn($row.' [dusk="deleted-badge"]', 'Konten sudah dihapus');
            $this->assertSame(0, $this->countLinksEndingWith($browser, '/kuis/'.$quiz->id), 'Tidak ada tautan ke kuis terhapus.');
            $browser->shot('Fakhri/sprint_2/TC.QuizDelete.005-step1');
        });
    }
}
