<?php

namespace Tests\Browser\Fakhri\sprint_2;

use App\Models\Question;
use App\Models\Quiz;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Concerns\BuildsSprint2Data;
use Tests\Browser\Concerns\CreatesTestUsers;
use Tests\Browser\Concerns\SendsRawRequests;
use Tests\DuskTestCase;

/**
 * PBI-14 — Membuat Kuis (TC.QuizCreate.001–007).
 */
#[Group('fakhri')]
#[Group('sprint2')]
class QuizCreateTest extends DuskTestCase
{
    use BuildsSprint2Data, CreatesTestUsers, DatabaseMigrations, FakhriSprint2Helpers, SendsRawRequests;

    /**
     * Case ID  : TC.QuizCreate.001
     * Test Case: Pembuatan kuis valid dengan soal dinamis & kunci jawaban oleh Admin dan Super Admin.
     * Expected : Dropdown hanya memuat materi Admin A yang belum berkuis dan materi dari ?material= terpilih;
     *            kuis, soal, dan opsi tersimpan (tepat 1 is_correct per soal), redirect ke /admin/quizzes
     *            dengan flash 'Kuis berhasil ditambahkan.'; Super Admin bisa memilih materi Admin B.
     * Catatan  : Atomisitas DB::transaction tidak bisa dipicu gagal dari browser; hasil akhir (semua baris
     *            tersimpan lengkap) diverifikasi di database.
     */
    public function test_tc_quiz_create_001_buat_kuis_valid_admin_dan_super_admin(): void
    {
        $adminA = $this->makeAdmin(['name' => 'Admin A']);
        $adminB = $this->makeAdmin(['name' => 'Admin B']);
        $superAdmin = $this->makeSuperAdmin(['name' => 'Super Admin']);

        $materialCv = $this->makeMaterial($adminA, 'Materi Menyusun CV');
        $materialInterview = $this->makeMaterial($adminA, 'Materi Latihan Wawancara');
        $materialWithQuiz = $this->makeMaterial($adminA, 'Materi Sudah Berkuis');
        $this->makeQuizWithQuestions(1, 2, ['title' => 'Kuis Lama Aktif'], $materialWithQuiz);
        $materialAdminB = $this->makeMaterial($adminB, 'Materi Portofolio Admin B');

        $this->browse(function (Browser $browser) use ($adminA, $superAdmin, $materialCv, $materialInterview, $materialWithQuiz, $materialAdminB) {
            // Langkah 1: dropdown terfilter & materi dari query string terpilih otomatis.
            $browser->loginAs($adminA)
                ->visit('/admin/quizzes/create?material='.$materialCv->id)
                ->assertSee('Tambah Kuis Baru')
                ->assertSelected('@quiz-material-select', (string) $materialCv->id)
                ->assertSelectHasOptions('@quiz-material-select', [(string) $materialCv->id, (string) $materialInterview->id])
                ->assertSelectMissingOptions('@quiz-material-select', [(string) $materialWithQuiz->id, (string) $materialAdminB->id])
                ->shot('Fakhri/sprint_2/TC.QuizCreate.001-step1');

            // Langkah 2: isi 2 soal dinamis (hapus 1 opsi di soal 1, tambah soal 2 lalu tambah 1 opsi).
            $browser->type('@quiz-title-input', 'Kuis Menyusun CV ATS')
                ->type('@quiz-description-input', 'Jawab semua soal tentang CV ramah ATS.');

            $this->fillQuestion($browser, 0, 'Apa kepanjangan ATS?', ['Applicant Tracking System', 'Auto Text Scanner', 'Applicant Test Score'], 0);
            $this->clickCentered($browser, '@add-question');
            $browser->waitFor('@question-1')->assertSeeIn('@question-1', 'Soal 2');
            $this->fillQuestion($browser, 1, 'Berapa halaman CV ideal untuk fresh graduate?', ['3 halaman', '1 halaman', '5 halaman', '10 halaman', 'Tidak dibatasi'], 1);

            $browser->shot('Fakhri/sprint_2/TC.QuizCreate.001-step2-form');
            $this->clickCentered($browser, '@quiz-submit');
            $browser->waitForLocation('/admin/quizzes')
                ->assertSee('Kuis berhasil ditambahkan.')
                ->assertSee('Kuis Menyusun CV ATS')
                ->shot('Fakhri/sprint_2/TC.QuizCreate.001-step2');

            $quiz = Quiz::where('title', 'Kuis Menyusun CV ATS')->firstOrFail();
            $this->assertSame($materialCv->id, $quiz->material_id);
            $this->assertSame($adminA->id, $quiz->created_by);
            $this->assertSame('Jawab semua soal tentang CV ramah ATS.', $quiz->description);

            $questions = $quiz->questions()->with('options')->get();
            $this->assertCount(2, $questions);
            $this->assertSame(['Apa kepanjangan ATS?', 'Berapa halaman CV ideal untuk fresh graduate?'], $questions->pluck('question_text')->all());
            $this->assertCount(3, $questions[0]->options);
            $this->assertCount(5, $questions[1]->options);

            foreach ($questions as $question) {
                $this->assertSame(1, $question->options->where('is_correct', true)->count(), 'Tepat satu kunci per soal.');
            }
            $this->assertSame('Applicant Tracking System', $questions[0]->options->firstWhere('is_correct', true)->option_text);
            $this->assertSame('1 halaman', $questions[1]->options->firstWhere('is_correct', true)->option_text);

            // Super Admin memilih materi milik Admin B.
            $browser->loginAs($superAdmin)
                ->visit('/admin/quizzes/create')
                ->assertSelectHasOptions('@quiz-material-select', [(string) $materialInterview->id, (string) $materialAdminB->id])
                ->select('@quiz-material-select', (string) $materialAdminB->id)
                ->type('@quiz-title-input', 'Kuis Portofolio dari Super Admin');

            $this->fillQuestion($browser, 0, 'Portofolio sebaiknya berisi?', ['Proyek terbaik', 'Semua tugas kuliah'], 0);
            $this->clickCentered($browser, '@quiz-submit');
            $browser->waitForLocation('/admin/quizzes')
                ->assertSee('Kuis berhasil ditambahkan.')
                ->assertSee('Kuis Portofolio dari Super Admin')
                ->shot('Fakhri/sprint_2/TC.QuizCreate.001-step2-superadmin');
        });

        $this->assertDatabaseHas('quizzes', [
            'title' => 'Kuis Portofolio dari Super Admin',
            'material_id' => $materialAdminB->id,
            'created_by' => $superAdmin->id,
        ]);
    }

    /**
     * Case ID  : TC.QuizCreate.002
     * Test Case: Kuis baru pada materi yang kuis lamanya sudah di-soft-delete & batas valid soal/opsi (1 soal, 2–6 opsi).
     * Expected : Materi tetap ditawarkan di dropdown dan kuis baru berhasil dibuat; 6 opsi diterima dan
     *            tombol Tambah Opsi nonaktif setelah opsi ke-6.
     */
    public function test_tc_quiz_create_002_kuis_baru_pada_materi_kuis_lama_terhapus(): void
    {
        $admin = $this->makeAdmin();
        $material = $this->makeMaterial($admin, 'Materi Etika Kerja');
        $oldQuiz = $this->makeQuizWithQuestions(2, 2, ['title' => 'Kuis Etika Lama'], $material);
        $oldQuiz->delete();
        $otherMaterial = $this->makeMaterial($admin, 'Materi Komunikasi Kerja');

        $this->browse(function (Browser $browser) use ($admin, $material, $otherMaterial) {
            // 1 soal dengan 2 opsi (batas bawah valid) pada materi yang kuis lamanya terhapus.
            $browser->loginAs($admin)
                ->visit('/admin/quizzes/create')
                ->assertSelectHasOption('@quiz-material-select', (string) $material->id)
                ->select('@quiz-material-select', (string) $material->id)
                ->type('@quiz-title-input', 'Kuis Etika Kerja Baru');

            $this->fillQuestion($browser, 0, 'Datang tepat waktu termasuk etika kerja?', ['Ya', 'Tidak'], 0);
            $browser->shot('Fakhri/sprint_2/TC.QuizCreate.002-step1-form');
            $this->clickCentered($browser, '@quiz-submit');
            $browser->waitForLocation('/admin/quizzes')
                ->assertSee('Kuis berhasil ditambahkan.')
                ->shot('Fakhri/sprint_2/TC.QuizCreate.002-step1');

            // 1 soal dengan 6 opsi (batas atas valid).
            $browser->visit('/admin/quizzes/create')
                ->select('@quiz-material-select', (string) $otherMaterial->id)
                ->type('@quiz-title-input', 'Kuis Komunikasi Enam Opsi');

            $this->fillQuestion($browser, 0, 'Contoh komunikasi efektif?', ['Mendengar aktif', 'Memotong pembicaraan', 'Diam saja', 'Marah', 'Menghindar', 'Bergosip'], 0);
            $this->assertTrue(
                (bool) $browser->script('return document.querySelector(\'[dusk="add-option-0"]\').disabled;')[0],
                'Tombol Tambah Opsi harus nonaktif setelah 6 opsi.'
            );
            $browser->shot('Fakhri/sprint_2/TC.QuizCreate.002-step1-enam-opsi');
            $this->clickCentered($browser, '@quiz-submit');
            $browser->waitForLocation('/admin/quizzes')
                ->assertSee('Kuis berhasil ditambahkan.');
        });

        $newQuiz = Quiz::where('title', 'Kuis Etika Kerja Baru')->firstOrFail();
        $this->assertSame($material->id, $newQuiz->material_id);
        $this->assertSame(1, $newQuiz->questions()->count());
        $this->assertSame(2, $newQuiz->questions()->first()->options()->count());
        $this->assertSame(1, Quiz::where('material_id', $material->id)->count(), 'Satu kuis aktif pada materi.');
        $this->assertSame(2, Quiz::withTrashed()->where('material_id', $material->id)->count(), 'Kuis lama tetap ada (trashed).');

        $sixOptions = Quiz::where('title', 'Kuis Komunikasi Enam Opsi')->firstOrFail();
        $this->assertSame(6, $sixOptions->questions()->first()->options()->count());
    }

    /**
     * Case ID  : TC.QuizCreate.003
     * Test Case: Validasi batas judul, deskripsi, jumlah soal (0 & 51), jumlah opsi (1 & 7), dan panjang teks.
     * Expected : Semua permintaan ditolak dengan pesan bahasa Indonesia yang sesuai; tidak ada kuis tersimpan.
     * Catatan  : Form memakai maxlength & membatasi opsi lewat JS, sehingga nilai di luar batas dikirim
     *            langsung lewat POST (submitHiddenForm) dari halaman form, sesuai langkah test plan.
     */
    public function test_tc_quiz_create_003_validasi_batas_judul_deskripsi_soal_opsi(): void
    {
        $admin = $this->makeAdmin();
        $material = $this->makeMaterial($admin, 'Materi Validasi Kuis');
        $validQuestion = $this->questionPayload('Soal valid?', ['Ya', 'Tidak'], 0);

        $this->browse(function (Browser $browser) use ($admin, $material, $validQuestion) {
            $browser->loginAs($admin)->visit('/admin/quizzes/create');

            // Langkah 1a: judul kosong, deskripsi 1001 karakter, 0 soal.
            $this->submitHiddenForm($browser, '/admin/quizzes', 'POST',
                $this->quizPayload($material->id, '', [], str_repeat('d', 1001)));
            $browser->assertPathIs('/admin/quizzes/create')
                ->assertSee('Judul kuis wajib diisi.')
                ->assertSee('Deskripsi kuis maksimal 1000 karakter.')
                ->assertSeeIn('@questions-error', 'Kuis minimal memiliki 1 soal.')
                ->shot('Fakhri/sprint_2/TC.QuizCreate.003-step1');

            // Langkah 1b: judul 201 karakter, 51 soal.
            $this->submitHiddenForm($browser, '/admin/quizzes', 'POST',
                $this->quizPayload($material->id, str_repeat('J', 201), array_fill(0, 51, $validQuestion)));
            $browser->assertPathIs('/admin/quizzes/create')
                ->assertSee('Judul kuis maksimal 200 karakter.')
                ->assertSeeIn('@questions-error', 'Kuis maksimal 50 soal.')
                ->shot('Fakhri/sprint_2/TC.QuizCreate.003-step1-51-soal');

            // Langkah 2a: 1 opsi, teks soal 1001 karakter, teks opsi 501 karakter.
            $this->submitHiddenForm($browser, '/admin/quizzes', 'POST',
                $this->quizPayload($material->id, 'Kuis Batas Opsi', [
                    $this->questionPayload(str_repeat('s', 1001), [str_repeat('o', 501)], 0),
                ]));
            $browser->assertPathIs('/admin/quizzes/create')
                ->assertSee('Soal 1: teks soal maksimal 1000 karakter.')
                ->assertSee('Soal 1: minimal 2 opsi jawaban.')
                ->assertSee('Soal 1, opsi 1: teks opsi maksimal 500 karakter.')
                ->shot('Fakhri/sprint_2/TC.QuizCreate.003-step2');

            // Langkah 2b: 7 opsi.
            $this->submitHiddenForm($browser, '/admin/quizzes', 'POST',
                $this->quizPayload($material->id, 'Kuis Tujuh Opsi', [
                    $this->questionPayload('Tujuh opsi?', ['A1', 'B2', 'C3', 'D4', 'E5', 'F6', 'G7'], 0),
                ]));
            $browser->assertPathIs('/admin/quizzes/create')
                ->assertSee('Soal 1: maksimal 6 opsi jawaban.')
                ->shot('Fakhri/sprint_2/TC.QuizCreate.003-step2-tujuh-opsi');
        });

        $this->assertDatabaseCount('quizzes', 0);
        $this->assertDatabaseCount('questions', 0);
    }

    /**
     * Case ID  : TC.QuizCreate.004
     * Test Case: Validasi kunci jawaban tidak sah dan teks opsi duplikat (beda kapitalisasi) dalam satu soal.
     * Expected : Ditolak dengan 'Soal 1: pilih satu jawaban benar.' dan 'Soal 1: opsi jawaban tidak boleh sama.'
     * Catatan  : Kunci kosong diuji lewat form di browser; correct = 5 tidak bisa dibuat dari UI sehingga dikirim
     *            langsung lewat POST.
     */
    public function test_tc_quiz_create_004_kunci_tidak_sah_dan_opsi_duplikat(): void
    {
        $admin = $this->makeAdmin();
        $material = $this->makeMaterial($admin, 'Materi Kunci Jawaban');

        $this->browse(function (Browser $browser) use ($admin, $material) {
            // Kunci dikosongkan, opsi 'Benar' & 'benar', lewat form browser.
            $browser->loginAs($admin)
                ->visit('/admin/quizzes/create?material='.$material->id)
                ->disableHtmlValidation()
                ->type('@quiz-title-input', 'Kuis Opsi Duplikat')
                ->type('@question-0-text', 'Pilih pernyataan yang benar');

            $this->clickCentered($browser, '[dusk="question-0"] [data-option]:last-child [data-action="remove-option"]');
            $this->clickCentered($browser, '[dusk="question-0"] [data-option]:last-child [data-action="remove-option"]');
            $browser->type('@question-0-option-0', 'Benar')
                ->type('@question-0-option-1', 'benar');
            $this->clickCentered($browser, '@quiz-submit');

            $browser->waitForText('Soal 1: opsi jawaban tidak boleh sama.')
                ->assertSeeIn('@question-0-correct-error', 'Soal 1: pilih satu jawaban benar.')
                ->assertSee('Soal 1: opsi jawaban tidak boleh sama.')
                ->shot('Fakhri/sprint_2/TC.QuizCreate.004-step1');

            // correct = 5 (indeks di luar opsi yang ada).
            $this->submitHiddenForm($browser, '/admin/quizzes', 'POST',
                $this->quizPayload($material->id, 'Kuis Kunci Lima', [
                    $this->questionPayload('Pilih pernyataan yang benar', ['Benar', 'benar'], 5),
                ]));
            $browser->assertSeeIn('@question-0-correct-error', 'Soal 1: pilih satu jawaban benar.')
                ->assertSee('Soal 1: opsi jawaban tidak boleh sama.')
                ->shot('Fakhri/sprint_2/TC.QuizCreate.004-step1-kunci-5');
        });

        $this->assertDatabaseCount('quizzes', 0);
    }

    /**
     * Case ID  : TC.QuizCreate.005
     * Test Case: Penolakan materi tidak sah: milik Admin lain, sudah terhapus, atau sudah punya kuis aktif.
     * Expected : 'Materi tidak valid.', 'Materi tidak valid.', dan 'Materi ini sudah memiliki kuis aktif.'
     */
    public function test_tc_quiz_create_005_materi_tidak_sah(): void
    {
        $adminA = $this->makeAdmin();
        $adminB = $this->makeAdmin();
        $this->makeMaterial($adminA, 'Materi Valid Admin A');
        $materialB = $this->makeMaterial($adminB, 'Materi Milik Admin B');
        $deletedMaterial = $this->makeMaterial($adminA, 'Materi Terhapus');
        $deletedMaterial->delete();
        $materialWithQuiz = $this->makeMaterial($adminA, 'Materi Berkuis Aktif');
        $this->makeQuizWithQuestions(1, 2, ['title' => 'Kuis Aktif'], $materialWithQuiz);

        $question = [$this->questionPayload('Soal?', ['Ya', 'Tidak'], 0)];

        $this->browse(function (Browser $browser) use ($adminA, $materialB, $deletedMaterial, $materialWithQuiz, $question) {
            $browser->loginAs($adminA)->visit('/admin/quizzes/create');

            $this->submitHiddenForm($browser, '/admin/quizzes', 'POST', $this->quizPayload($materialB->id, 'Kuis Materi Admin B', $question));
            $browser->assertPathIs('/admin/quizzes/create')
                ->assertSee('Materi tidak valid.')
                ->shot('Fakhri/sprint_2/TC.QuizCreate.005-step1-milik-admin-lain');

            $this->submitHiddenForm($browser, '/admin/quizzes', 'POST', $this->quizPayload($deletedMaterial->id, 'Kuis Materi Terhapus', $question));
            $browser->assertPathIs('/admin/quizzes/create')
                ->assertSee('Materi tidak valid.')
                ->shot('Fakhri/sprint_2/TC.QuizCreate.005-step1-terhapus');

            $this->submitHiddenForm($browser, '/admin/quizzes', 'POST', $this->quizPayload($materialWithQuiz->id, 'Kuis Kedua', $question));
            $browser->assertPathIs('/admin/quizzes/create')
                ->assertSee('Materi ini sudah memiliki kuis aktif.')
                ->shot('Fakhri/sprint_2/TC.QuizCreate.005-step1-sudah-berkuis');
        });

        $this->assertSame(1, Quiz::count(), 'Hanya kuis awal yang ada.');
    }

    /**
     * Case ID  : TC.QuizCreate.006
     * Test Case: RBAC buat kuis bagi Pengguna biasa dan Guest (GET form & POST simpan).
     * Expected : User ditolak 403; Guest diarahkan ke /login; tidak ada kuis tersimpan.
     */
    public function test_tc_quiz_create_006_rbac_user_dan_guest(): void
    {
        $admin = $this->makeAdmin();
        $material = $this->makeMaterial($admin, 'Materi RBAC Kuis');
        $user = $this->makeLearner();
        $payload = $this->quizPayload($material->id, 'Kuis Ilegal', [$this->questionPayload('Soal?', ['Ya', 'Tidak'], 0)]);

        $this->browse(function (Browser $browser) use ($user, $payload) {
            $browser->loginAs($user)
                ->visit('/admin/quizzes/create')
                ->assertSee('403')
                ->assertDontSee('Tambah Kuis Baru')
                ->shot('Fakhri/sprint_2/TC.QuizCreate.006-step1-user-get');

            $browser->visit('/');
            $this->submitHiddenForm($browser, '/admin/quizzes', 'POST', $payload);
            $browser->assertSee('403')
                ->shot('Fakhri/sprint_2/TC.QuizCreate.006-step1-user-post');

            $browser->logout()
                ->visit('/admin/quizzes/create')
                ->assertPathIs('/login')
                ->shot('Fakhri/sprint_2/TC.QuizCreate.006-step1-guest-get');

            $browser->visit('/');
            $this->submitHiddenForm($browser, '/admin/quizzes', 'POST', $payload);
            $browser->assertPathIs('/login')
                ->shot('Fakhri/sprint_2/TC.QuizCreate.006-step1-guest-post');
        });

        $this->assertDatabaseCount('quizzes', 0);
    }

    /**
     * Case ID  : TC.QuizCreate.007
     * Test Case: Empty state form buat kuis & pemulihan input dinamis (old input) saat validasi gagal.
     * Expected : Penjelasan berbeda untuk "belum punya materi" vs "semua materi sudah punya kuis"; setelah
     *            error judul, teks soal, opsi, dan kunci jawaban yang sudah diisi tetap terpulihkan.
     */
    public function test_tc_quiz_create_007_empty_state_dan_old_input(): void
    {
        $adminNoMaterial = $this->makeAdmin(['name' => 'Admin Tanpa Materi']);
        $adminAllQuizzed = $this->makeAdmin(['name' => 'Admin Semua Berkuis']);
        $quizzedMaterial = $this->makeMaterial($adminAllQuizzed, 'Materi Sudah Berkuis');
        $this->makeQuizWithQuestions(1, 2, [], $quizzedMaterial);
        $admin = $this->makeAdmin(['name' => 'Admin Pengisi Form']);
        $material = $this->makeMaterial($admin, 'Materi Old Input');

        $this->browse(function (Browser $browser) use ($adminNoMaterial, $adminAllQuizzed, $admin, $material) {
            // Langkah 1: dua empty state yang berbeda.
            $browser->loginAs($adminNoMaterial)
                ->visit('/admin/quizzes/create')
                ->assertVisible('@quiz-no-material')
                ->assertSeeIn('@quiz-no-material', 'Kuis selalu terhubung ke sebuah materi video.')
                ->assertDontSeeIn('@quiz-no-material', 'Semua materimu sudah memiliki kuis aktif.')
                ->assertMissing('@quiz-form')
                ->shot('Fakhri/sprint_2/TC.QuizCreate.007-step1-tanpa-materi');

            $browser->loginAs($adminAllQuizzed)
                ->visit('/admin/quizzes/create')
                ->assertSeeIn('@quiz-no-material', 'Semua materimu sudah memiliki kuis aktif.')
                ->assertDontSeeIn('@quiz-no-material', 'Kuis selalu terhubung ke sebuah materi video.')
                ->assertMissing('@quiz-form')
                ->shot('Fakhri/sprint_2/TC.QuizCreate.007-step1-semua-berkuis');

            // Langkah 2: isi 2 soal lengkap, judul kosong, lalu simpan.
            $browser->loginAs($admin)
                ->visit('/admin/quizzes/create')
                ->disableHtmlValidation()
                ->select('@quiz-material-select', (string) $material->id)
                ->type('@quiz-description-input', 'Deskripsi yang harus kembali.');

            $this->fillQuestion($browser, 0, 'Soal pertama old input', ['Opsi 1A', 'Opsi 1B', 'Opsi 1C'], 2);
            $this->clickCentered($browser, '@add-question');
            $browser->waitFor('@question-1');
            $this->fillQuestion($browser, 1, 'Soal kedua old input', ['Opsi 2A', 'Opsi 2B'], 1);
            $browser->clear('@quiz-title-input');
            $this->clickCentered($browser, '@quiz-submit');

            $browser->waitForText('Judul kuis wajib diisi.')
                ->assertPathIs('/admin/quizzes/create')
                ->assertSelected('@quiz-material-select', (string) $material->id)
                ->assertInputValue('@quiz-description-input', 'Deskripsi yang harus kembali.')
                ->assertInputValue('@question-0-text', 'Soal pertama old input')
                ->assertInputValue('@question-0-option-0', 'Opsi 1A')
                ->assertInputValue('@question-0-option-1', 'Opsi 1B')
                ->assertInputValue('@question-0-option-2', 'Opsi 1C')
                ->assertChecked('@question-0-correct-2')
                ->assertInputValue('@question-1-text', 'Soal kedua old input')
                ->assertInputValue('@question-1-option-0', 'Opsi 2A')
                ->assertInputValue('@question-1-option-1', 'Opsi 2B')
                ->assertChecked('@question-1-correct-1')
                ->assertMissing('@question-2')
                ->shot('Fakhri/sprint_2/TC.QuizCreate.007-step2');
        });

        $this->assertSame(0, Question::whereIn('question_text', ['Soal pertama old input', 'Soal kedua old input'])->count());
    }
}
