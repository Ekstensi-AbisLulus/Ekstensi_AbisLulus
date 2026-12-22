<?php

namespace Tests\Browser\Aqeel\sprint_2;

use App\Models\LearningMaterial;
use App\Models\LearningReview;
use App\Models\MaterialProgress;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\RatingOption;
use App\Models\RatingQuestion;
use App\Models\User;
use Facebook\WebDriver\WebDriverKeys;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Concerns\CreatesTestUsers;
use Tests\DuskTestCase;

/**
 * PBI #30 — Tambah Rating Rekomendasi (TC.Rating.001–015).
 */
#[Group('aqeel')]
#[Group('sprint_2')]
class MaterialRatingTest extends DuskTestCase
{
    use CreatesTestUsers, DatabaseMigrations;

    private const YOUTUBE_URL = 'https://www.youtube.com/watch?v=dQw4w9WgXcQ';

    /**
     * Case ID  : TC.Rating.001
     * Test Case: Konfigurasi default dan pembaruan Master Rating oleh Super Admin
     *            (pertanyaan, min_quiz_score = 75, tambah opsi ke-6 & tandai tertinggi).
     */
    public function test_tc_rating_001_konfigurasi_default_dan_pembaruan_master_rating(): void
    {
        $superAdmin = $this->makeSuperAdmin();
        $user = $this->makeUser();
        $material = LearningMaterial::factory()->create(['is_published' => true]);
        $this->completeVideo($user, $material);

        $newQuestion = 'Seberapa besar kamu merekomendasikan materi ini ke rekan lulusan lain?';

        $this->browse(function (Browser $browser) use ($superAdmin, $user, $material, $newQuestion) {
            // Langkah 1: Verifikasi tampilan default Master Rating (pertanyaan, min_quiz_score, 5 opsi Likert).
            $browser->loginAs($superAdmin)
                ->visit('/super-admin/master-rating')
                ->assertInputValue('@question-text-input', RatingQuestion::DEFAULT_QUESTION)
                ->assertInputValue('@min-quiz-score-input', (string) RatingQuestion::DEFAULT_MIN_QUIZ_SCORE)
                ->assertSeeIn('@preview-options', 'Sangat Tidak Merekomendasikan')
                ->assertSeeIn('@preview-options', 'Sangat Merekomendasikan')
                ->shot('Aqeel/sprint_2/TC.Rating.001-step1');

            // Langkah 2: Ubah pertanyaan, atur skor minimum kuis = 75, tambah opsi ke-6 & tandai tertinggi.
            $browser->clear('@question-text-input')
                ->type('@question-text-input', $newQuestion)
                ->clear('@min-quiz-score-input')
                ->type('@min-quiz-score-input', '75')
                ->click('@add-option-button')
                ->waitFor('@option-row-5')
                ->clear('[dusk="option-row-5"] [data-field="score"]')
                ->type('[dusk="option-row-5"] [data-field="score"]', '6')
                ->type('[dusk="option-row-5"] [data-field="label"]', 'Luar Biasa Direkomendasikan')
                ->click('[dusk="option-row-5"] [data-field="top"]')
                ->clickAndWaitForReload('@submit-button')
                ->assertPathIs('/super-admin/master-rating')
                ->assertSee('Konfigurasi master rating berhasil diperbarui.')
                ->shot('Aqeel/sprint_2/TC.Rating.001-step2-admin');

            // Verifikasi form rating sisi pengguna langsung menampilkan pertanyaan & 6 opsi baru.
            $browser->loginAs($user)
                ->visit("/e-learning/{$material->id}")
                ->waitUntil($this->ratingModalShownJs(), 5)
                ->assertSeeIn('@rating-question', $newQuestion)
                ->assertSeeIn('@rating-option-6', 'Luar Biasa Direkomendasikan')
                ->shot('Aqeel/sprint_2/TC.Rating.001-step2-user');
        });

        $config = RatingQuestion::activeConfig();
        $this->assertSame($newQuestion, $config->question_text);
        $this->assertSame(75, $config->min_quiz_score);
        $this->assertCount(6, $config->options);
        $this->assertTrue($config->options->firstWhere('score', 6)->is_top_recommendation);
    }

    /**
     * Case ID  : TC.Rating.002
     * Test Case: Validasi batas input konfigurasi Master Rating: jumlah opsi (1, 11),
     *            skor (0, 11, duplikat), label duplikat, min_quiz_score (-1, 101), pertanyaan (0, 501).
     */
    public function test_tc_rating_002_validasi_batas_master_rating(): void
    {
        $superAdmin = $this->makeSuperAdmin();
        RatingQuestion::activeConfig();

        $this->browse(function (Browser $browser) use ($superAdmin) {
            $browser->loginAs($superAdmin)
                ->visit('/super-admin/master-rating');

            // Langkah 1a: Hanya 1 opsi (< min 2).
            $this->submitHiddenForm($browser, '/super-admin/master-rating', 'PUT', [
                'question_text' => 'Pertanyaan valid',
                'min_quiz_score' => '70',
                'top_recommendation_index' => '0',
                'options[0][score]' => '1',
                'options[0][label]' => 'Satu Saja',
            ]);
            $browser->assertSee('Minimal harus ada 2 opsi jawaban.')
                ->shot('Aqeel/sprint_2/TC.Rating.002-step1-min');

            // Langkah 1b: 11 opsi (> max 10).
            $elevenFields = [
                'question_text' => 'Pertanyaan valid',
                'min_quiz_score' => '70',
                'top_recommendation_index' => '0',
            ];
            for ($i = 0; $i < 11; $i++) {
                $elevenFields["options[{$i}][score]"] = (string) min(10, $i + 1);
                $elevenFields["options[{$i}][label]"] = 'Opsi Ke-'.($i + 1);
            }
            $this->submitHiddenForm($browser, '/super-admin/master-rating', 'PUT', $elevenFields);
            $browser->assertSee('Maksimal 10 opsi jawaban.');

            // Langkah 2: Skor = 0, skor = 11, skor duplikat, dan label duplikat (case-insensitive).
            $this->submitHiddenForm($browser, '/super-admin/master-rating', 'PUT', [
                'question_text' => 'Pertanyaan valid',
                'min_quiz_score' => '70',
                'top_recommendation_index' => '0',
                'options[0][score]' => '0',
                'options[0][label]' => 'Sangat Baik',
                'options[1][score]' => '11',
                'options[1][label]' => 'sangat baik',
                'options[2][score]' => '5',
                'options[2][label]' => 'Unik Satu',
                'options[3][score]' => '5',
                'options[3][label]' => 'Unik Dua',
            ]);
            $browser->assertSee('nilai skala minimal 1.')
                ->assertSee('nilai skala maksimal 10.')
                ->assertSee('nilai skala tidak boleh duplikat.')
                ->assertSee('Label antar opsi jawaban tidak boleh sama.')
                ->shot('Aqeel/sprint_2/TC.Rating.002-step2');

            // Langkah 3a: min_quiz_score = -1 & pertanyaan kosong (0 karakter).
            $this->submitHiddenForm($browser, '/super-admin/master-rating', 'PUT', [
                'question_text' => '',
                'min_quiz_score' => '-1',
                'top_recommendation_index' => '1',
                'options[0][score]' => '1',
                'options[0][label]' => 'Kurang',
                'options[1][score]' => '5',
                'options[1][label]' => 'Sangat Baik',
            ]);
            $browser->assertSee('Pertanyaan rating wajib diisi.')
                ->assertSee('Skor minimum kuis minimal 0.');

            // Langkah 3b: min_quiz_score = 101 & pertanyaan 501 karakter.
            $this->submitHiddenForm($browser, '/super-admin/master-rating', 'PUT', [
                'question_text' => str_repeat('Q', 501),
                'min_quiz_score' => '101',
                'top_recommendation_index' => '1',
                'options[0][score]' => '1',
                'options[0][label]' => 'Kurang',
                'options[1][score]' => '5',
                'options[1][label]' => 'Sangat Baik',
            ]);
            $browser->assertSee('Pertanyaan rating maksimal 500 karakter.')
                ->assertSee('Skor minimum kuis maksimal 100.')
                ->shot('Aqeel/sprint_2/TC.Rating.002-step3');
        });
    }

    /**
     * Case ID  : TC.Rating.003
     * Test Case: Pembatasan hak akses Master Rating (hanya Super Admin) dan pengisian Rating
     *            Rekomendasi (hanya role:user).
     */
    public function test_tc_rating_003_rbac_master_rating_dan_pengisian_rating(): void
    {
        $user = $this->makeUser();
        $admin = $this->makeAdmin();
        $superAdmin = $this->makeSuperAdmin();
        $material = LearningMaterial::factory()->create(['is_published' => true]);
        $optionFive = RatingQuestion::activeConfig()->options->firstWhere('score', 5);

        $this->browse(function (Browser $browser) use ($user, $admin, $superAdmin, $material, $optionFive) {
            // Langkah 1: User & Admin ditolak 403 saat GET/PUT /super-admin/master-rating.
            foreach ([$user, $admin] as $actor) {
                $browser->loginAs($actor)
                    ->visit('/super-admin/master-rating')
                    ->assertSee('403');

                $putRes = $this->fetchJson($browser, '/super-admin/master-rating', 'PUT', [
                    'question_text' => 'Ilegal',
                    'min_quiz_score' => 70,
                    'top_recommendation_index' => 1,
                    'options' => [
                        ['score' => 1, 'label' => 'A'],
                        ['score' => 2, 'label' => 'B'],
                    ],
                ]);
                $this->assertSame(403, $putRes['status']);
            }
            $browser->shot('Aqeel/sprint_2/TC.Rating.003-step1');

            // Langkah 2a: Guest tidak melihat modal rating & POST ulasan diarahkan ke /login.
            $browser->logout()
                ->visit("/e-learning/{$material->id}")
                ->assertVisible('@rating-login-prompt')
                ->assertMissing('@rating-modal');

            $this->submitHiddenForm($browser, "/e-learning/{$material->id}/ulasan", 'POST', [
                'rating_option_id' => (string) $optionFive->id,
            ]);
            $browser->assertPathIs('/login');

            // Langkah 2b: Admin & Super Admin tidak melihat modal rating & POST ulasan ditolak 403.
            foreach ([$admin, $superAdmin] as $staff) {
                $browser->loginAs($staff)
                    ->visit("/e-learning/{$material->id}")
                    ->assertVisible('@rating-role-restricted')
                    ->assertMissing('@rating-modal');

                $postRes = $this->fetchJson($browser, "/e-learning/{$material->id}/ulasan", 'POST', [
                    'rating_option_id' => $optionFive->id,
                ]);
                $this->assertSame(403, $postRes['status']);
            }
            $browser->shot('Aqeel/sprint_2/TC.Rating.003-step2');
        });

        $this->assertDatabaseCount('learning_reviews', 0);
    }

    /**
     * Case ID  : TC.Rating.004
     * Test Case: Alur lengkap: tonton video selesai -> kuis terbuka & lulus -> tinjau hasil kuis
     *            hingga akhir -> pop-up Rating muncul otomatis -> submit -> kunci dilepas.
     */
    public function test_tc_rating_004_alur_lengkap_video_kuis_tinjau_hasil_hingga_submit_rating(): void
    {
        $user = $this->makeUser();
        $material = LearningMaterial::factory()->create([
            'is_published' => true,
            'video_url' => self::YOUTUBE_URL,
            'duration_seconds' => 10,
        ]);

        // Buat 6 soal agar halaman hasil kuis cukup panjang untuk menguji scroll ke akhir pembahasan.
        $quiz = Quiz::factory()->withQuestions(6, 2)->create([
            'material_id' => $material->id,
            'created_by' => $material->admin_id,
        ]);
        $questions = $quiz->questions()->with('options')->get();

        $this->browse(function (Browser $browser) use ($user, $material, $quiz, $questions) {
            // Langkah 1: Buka materi (kuis terkunci), selesaikan video 100% -> tombol Mulai Kuis terbuka.
            $browser->loginAs($user)
                ->visit("/e-learning/{$material->id}")
                ->assertDisabled('@quiz-button')
                ->assertVisible('@quiz-locked-help');

            $progressRes = $this->fetchJson($browser, "/e-learning/{$material->id}/progres", 'POST', [
                'watched_seconds' => 10,
                'duration_seconds' => 10,
                'ended' => true,
            ]);

            $this->assertSame(200, $progressRes['status']);
            $this->assertTrue($progressRes['json']['completed']);
            $this->assertTrue($progressRes['json']['quiz_unlocked']);

            $browser->visit("/e-learning/{$material->id}")
                ->assertSeeIn('@video-progress-badge', 'Selesai ditonton')
                ->assertSeeIn('@video-progress-percent', '100%')
                ->assertMissing('@quiz-locked-help')
                ->shot('Aqeel/sprint_2/TC.Rating.004-step1');

            // Langkah 2: Klik Mulai Kuis & jawab semua soal dengan benar (skor 100 >= 70).
            $browser->clickAndWaitForReload('@quiz-button')
                ->assertPathIs("/kuis/{$quiz->id}");

            foreach ($questions as $question) {
                $correctOption = $question->options->firstWhere('is_correct', true);
                $browser->click("label[for='answer-{$correctOption->id}']");
            }

            $browser->clickAndWaitForReload('@quiz-submit')
                ->assertPathBeginsWith('/kuis/hasil/')
                ->assertSeeIn('@result-score', '100')
                ->assertVisible('@quiz-result-scroll-hint')
                ->shot('Aqeel/sprint_2/TC.Rating.004-step2');

            // Langkah 3: Gulir halaman hasil kuis hingga bagian akhir pembahasan -> modal Mandatory Rating muncul otomatis.
            $browser->script('window.scrollTo(0, document.documentElement.scrollHeight); window.dispatchEvent(new Event("scroll"));');

            $browser->waitUntil($this->ratingModalShownJs(), 5)
                ->assertVisible('@rating-mandatory-badge')
                ->assertSeeIn('@rating-question', RatingQuestion::DEFAULT_QUESTION)
                ->assertSeeIn('@rating-option-5', 'Sangat Merekomendasikan')
                ->assertMissing('[dusk="rating-modal"] textarea')
                ->assertMissing('[dusk="rating-modal"] [data-bs-dismiss="modal"]')
                ->shot('Aqeel/sprint_2/TC.Rating.004-step3');

            // Langkah 4: Pilih skor 5 lalu klik Kirim Rating -> tersimpan & kunci dilepas.
            $browser->click('@rating-option-5')
                ->clickAndWaitForReload('@submit-rating-button')
                ->assertSee('Rating materi berhasil disimpan.')
                ->shot('Aqeel/sprint_2/TC.Rating.004-step4');

            // Bebas mengakses menu lain setelah rating disubmit.
            $browser->visit('/')
                ->assertPathIs('/');
        });

        $this->assertDatabaseHas('learning_reviews', [
            'user_id' => $user->id,
            'material_id' => $material->id,
            'rating' => 5,
        ]);
    }

    /**
     * Case ID  : TC.Rating.005
     * Test Case: Pemberian rating pada materi video tanpa kuis aktif.
     */
    public function test_tc_rating_005_pemberian_rating_pada_materi_tanpa_kuis(): void
    {
        $user = $this->makeUser();
        $material = LearningMaterial::factory()->create([
            'is_published' => true,
            'video_url' => self::YOUTUBE_URL,
            'duration_seconds' => 10,
        ]);

        $this->browse(function (Browser $browser) use ($user, $material) {
            // Langkah 1: Selesaikan video materi tanpa kuis -> rating_unlocked: true -> pop-up otomatis muncul.
            $browser->loginAs($user)
                ->visit("/e-learning/{$material->id}")
                ->assertVisible('@rating-locked');

            $progressRes = $this->fetchJson($browser, "/e-learning/{$material->id}/progres", 'POST', [
                'watched_seconds' => 10,
                'duration_seconds' => 10,
                'ended' => true,
            ]);

            $this->assertSame(200, $progressRes['status']);
            $this->assertTrue($progressRes['json']['completed']);
            $this->assertFalse($progressRes['json']['quiz_unlocked']);
            $this->assertTrue($progressRes['json']['rating_unlocked']);

            $browser->visit("/e-learning/{$material->id}")
                ->waitUntil($this->ratingModalShownJs(), 5)
                ->shot('Aqeel/sprint_2/TC.Rating.005-step1');

            // Langkah 2: Pilih opsi Likert lalu kirim rating.
            $browser->click('@rating-option-4')
                ->clickAndWaitForReload('@submit-rating-button')
                ->assertPathIs("/e-learning/{$material->id}")
                ->assertSee('Rating materi berhasil disimpan.')
                ->shot('Aqeel/sprint_2/TC.Rating.005-step2');
        });

        $this->assertDatabaseHas('learning_reviews', [
            'user_id' => $user->id,
            'material_id' => $material->id,
            'rating' => 4,
        ]);
    }

    /**
     * Case ID  : TC.Rating.006
     * Test Case: Fitur mundur / putar ulang video ('Mundur 10 detik', 'Ulang dari awal',
     *            seekbar mundur) tetap diperbolehkan tanpa menurunkan max_watched_seconds.
     */
    public function test_tc_rating_006_mundur_dan_putar_ulang_video_diperbolehkan(): void
    {
        $user = $this->makeUser();
        $material = LearningMaterial::factory()->create([
            'is_published' => true,
            'video_url' => self::YOUTUBE_URL,
            'duration_seconds' => 300,
        ]);

        MaterialProgress::factory()->create([
            'user_id' => $user->id,
            'material_id' => $material->id,
            'max_watched_seconds' => 90,
            'duration_seconds' => 300,
            'completed_at' => null,
            'last_seen_at' => now()->subSeconds(5),
        ]);

        $this->browse(function (Browser $browser) use ($user, $material) {
            $browser->loginAs($user)
                ->visit("/e-learning/{$material->id}")
                ->assertVisible('@video-progress-panel');

            // Pasang mock YouTube Player di detik 90 lalu picu onYouTubeIframeAPIReady.
            $this->mountMockYoutubePlayer($browser, 90, 300);

            // Langkah 1: Klik "Mundur 10 detik" (90 -> 80), geser mundur ke 30, klik "Ulang dari awal" (0).
            $browser->assertEnabled('@video-rewind-button')
                ->assertEnabled('@video-restart-button')
                ->click('@video-rewind-button');

            $this->assertSame(80, $browser->script('return window.__mockYtState.currentTime;')[0]);

            $browser->script('window.__mockYtState.currentTime = 30;');
            $browser->pause(350);
            $this->assertSame(30, $browser->script('return window.__mockYtState.currentTime;')[0]);

            $browser->click('@video-restart-button');
            $this->assertSame(0, $browser->script('return window.__mockYtState.currentTime;')[0]);

            // Peringatan anti-skip tidak boleh muncul saat rewind/restart.
            $warningHidden = $browser->script("return document.querySelector('[dusk=\"video-skip-warning\"]').classList.contains('d-none');")[0];
            $this->assertTrue($warningHidden);
            $browser->shot('Aqeel/sprint_2/TC.Rating.006-step1');

            // Langkah 2: Kirim progres posisi mundur (30 detik) -> max_watched_seconds tetap terjaga >= 90.
            $res = $this->fetchJson($browser, "/e-learning/{$material->id}/progres", 'POST', [
                'watched_seconds' => 30,
                'duration_seconds' => 300,
            ]);

            $this->assertSame(200, $res['status']);
            $this->assertSame(90, $res['json']['max_watched_seconds']);
            $this->assertFalse($res['json']['skipped']);
            $browser->shot('Aqeel/sprint_2/TC.Rating.006-step2');
        });
    }

    /**
     * Case ID  : TC.Rating.007
     * Test Case: Pencegahan percepat video (> 1x) dan lompat maju (skip) di sisi client & server.
     */
    public function test_tc_rating_007_anti_percepat_dan_anti_skip_client_serta_server(): void
    {
        $user = $this->makeUser();
        $material = LearningMaterial::factory()->create([
            'is_published' => true,
            'video_url' => self::YOUTUBE_URL,
            'duration_seconds' => 600,
        ]);

        MaterialProgress::factory()->create([
            'user_id' => $user->id,
            'material_id' => $material->id,
            'max_watched_seconds' => 10,
            'duration_seconds' => 600,
            'completed_at' => null,
            'last_seen_at' => now(),
        ]);

        $this->browse(function (Browser $browser) use ($user, $material) {
            $browser->loginAs($user)
                ->visit("/e-learning/{$material->id}");

            $this->mountMockYoutubePlayer($browser, 10, 600);

            // Langkah 1: Ubah kecepatan putar ke 2x -> dipaksa kembali ke 1x + peringatan muncul.
            $browser->script(<<<'JS'
                window.__mockYtState.playbackRate = 2;
                window.__mockYtHandlers.onPlaybackRateChange?.({ target: window.__mockYtPlayer, data: 2 });
            JS);

            $this->assertSame(1, $browser->script('return window.__mockYtState.playbackRate;')[0]);
            $browser->waitFor('@video-skip-warning', 3)
                ->assertSeeIn('@video-skip-warning', 'Kecepatan putar tidak dapat dipercepat melebihi 1x.')
                ->shot('Aqeel/sprint_2/TC.Rating.007-step1');

            // Langkah 2: Geser seekbar maju ke menit 05:00 (300 detik) -> ditarik balik ke 10 detik + peringatan.
            $browser->script(<<<'JS'
                window.__mockYtState.currentTime = 300;
                window.__mockYtHandlers.onStateChange?.({ target: window.__mockYtPlayer, data: window.YT.PlayerState.PLAYING });
            JS);

            $this->assertSame(10, $browser->script('return window.__mockYtState.currentTime;')[0]);
            $browser->assertVisible('@video-skip-warning')
                ->shot('Aqeel/sprint_2/TC.Rating.007-step2');

            // Langkah 3: Bypass POST progres manipulatif (watched_seconds = 580, ended = true) -> ditahan server.
            $res = $this->fetchJson($browser, "/e-learning/{$material->id}/progres", 'POST', [
                'watched_seconds' => 580,
                'duration_seconds' => 600,
                'ended' => true,
            ]);

            $this->assertSame(200, $res['status']);
            $this->assertTrue($res['json']['skipped']);
            $this->assertFalse($res['json']['completed']);
            $this->assertFalse($res['json']['quiz_unlocked']);
            $this->assertFalse($res['json']['rating_unlocked']);
            $browser->shot('Aqeel/sprint_2/TC.Rating.007-step3');
        });
    }

    /**
     * Case ID  : TC.Rating.008
     * Test Case: Batas kelayakan rating pada progres video (94% vs 95%) dan skor kuis (69 vs 70).
     */
    public function test_tc_rating_008_batas_kelayakan_progres_94_vs_95_dan_skor_69_vs_70(): void
    {
        $user = $this->makeUser();
        $material = LearningMaterial::factory()->create([
            'is_published' => true,
            'duration_seconds' => 100,
        ]);
        $quiz = Quiz::factory()->withQuestions(2, 2)->create([
            'material_id' => $material->id,
            'created_by' => $material->admin_id,
        ]);

        // Pre-seed progres 90 detik (belum selesai) agar 94s dan 95s masih dalam buffer heartbeat 10s.
        MaterialProgress::factory()->create([
            'user_id' => $user->id,
            'material_id' => $material->id,
            'max_watched_seconds' => 90,
            'duration_seconds' => 100,
            'completed_at' => null,
            'last_seen_at' => now()->subSeconds(5),
        ]);

        $optionFive = RatingQuestion::activeConfig()->options->firstWhere('score', 5);

        $this->browse(function (Browser $browser) use ($user, $material, $quiz, $optionFive) {
            // Langkah 1: Progres 94% (< 95%) -> belum selesai & submit rating ditolak.
            $browser->loginAs($user)
                ->visit("/e-learning/{$material->id}");

            $res94 = $this->fetchJson($browser, "/e-learning/{$material->id}/progres", 'POST', [
                'watched_seconds' => 94,
                'duration_seconds' => 100,
            ]);
            $this->assertFalse($res94['json']['completed']);

            $this->submitHiddenForm($browser, "/e-learning/{$material->id}/ulasan", 'POST', [
                'rating_option_id' => (string) $optionFive->id,
            ]);
            $browser->assertSee('Tonton video hingga selesai dan selesaikan kuis dengan skor minimal 70 untuk membuka form rating.')
                ->shot('Aqeel/sprint_2/TC.Rating.008-step1');

            // Langkah 2: Progres 95% (selesai), namun skor kuis = 69 (< 70) -> tetap ditolak.
            $res95 = $this->fetchJson($browser, "/e-learning/{$material->id}/progres", 'POST', [
                'watched_seconds' => 95,
                'duration_seconds' => 100,
            ]);
            $this->assertTrue($res95['json']['completed']);

            $lowAttempt = QuizAttempt::create([
                'user_id' => $user->id,
                'quiz_id' => $quiz->id,
                'score' => 69,
                'correct_count' => 1,
                'incorrect_count' => 1,
                'started_at' => now()->subMinutes(2),
                'completed_at' => now(),
            ]);

            $browser->visit("/kuis/hasil/{$lowAttempt->id}")
                ->assertVisible('@quiz-result-rating-locked')
                ->assertMissing('@rating-modal')
                ->assertSee('Skor kuis tertinggimu (69) belum mencapai batas minimal 70.');

            $this->submitHiddenForm($browser, "/e-learning/{$material->id}/ulasan", 'POST', [
                'rating_option_id' => (string) $optionFive->id,
            ]);
            $browser->assertSee('Skor kuis tertinggimu (69) belum mencapai batas minimal 70. Ulangi kuis untuk membuka form rating.')
                ->shot('Aqeel/sprint_2/TC.Rating.008-step2');

            // Langkah 3: Skor kuis tepat 70 (= min_quiz_score) -> eligible & pop-up rating terbuka.
            $passAttempt = QuizAttempt::create([
                'user_id' => $user->id,
                'quiz_id' => $quiz->id,
                'score' => 70,
                'correct_count' => 2,
                'incorrect_count' => 0,
                'started_at' => now()->subMinutes(1),
                'completed_at' => now(),
            ]);

            $browser->visit("/kuis/hasil/{$passAttempt->id}")
                ->assertPresent('@rating-modal');

            $browser->script('window.scrollTo(0, document.documentElement.scrollHeight); window.dispatchEvent(new Event("scroll"));');
            $browser->waitUntil($this->ratingModalShownJs(), 5)
                ->assertVisible('@rating-form')
                ->shot('Aqeel/sprint_2/TC.Rating.008-step3');
        });
    }

    /**
     * Case ID  : TC.Rating.009
     * Test Case: Penguncian wajib (Mandatory Rating Lock): Esc/backdrop tidak menutup modal,
     *            pindah URL diarahkan paksa balik, AJAX JSON 423 Locked, namun Logout tetap diizinkan.
     */
    public function test_tc_rating_009_mandatory_rating_lock_dan_logout_tetap_diizinkan(): void
    {
        $user = $this->makeUser();
        $material = LearningMaterial::factory()->create(['is_published' => true]);
        $quiz = Quiz::factory()->withQuestions(2, 2)->create([
            'material_id' => $material->id,
            'created_by' => $material->admin_id,
        ]);
        $this->completeVideo($user, $material);

        $attempt = QuizAttempt::create([
            'user_id' => $user->id,
            'quiz_id' => $quiz->id,
            'score' => 100,
            'correct_count' => 2,
            'incorrect_count' => 0,
            'started_at' => now()->subMinutes(2),
            'completed_at' => now(),
        ]);

        $this->browse(function (Browser $browser) use ($user, $attempt) {
            // Aktifkan session mandatory_rating dengan membuka hasil kuis, lalu coba pindah ke '/' agar langsung auto-open.
            $browser->loginAs($user)
                ->visit("/kuis/hasil/{$attempt->id}")
                ->assertPresent('@rating-modal');

            // Langkah 2 (sekaligus memicu force_open_rating_modal): akses '/', '/e-learning', '/profil' -> diarahkan paksa kembali.
            foreach (['/', '/e-learning', '/profil'] as $blockedPath) {
                $browser->visit($blockedPath)
                    ->assertPathIs("/kuis/hasil/{$attempt->id}")
                    ->assertSee('Harap lengkapi dan kirim rating rekomendasi materi terlebih dahulu sebelum melakukan aktivitas lain.')
                    ->waitUntil($this->ratingModalShownJs(), 5);
            }
            $browser->shot('Aqeel/sprint_2/TC.Rating.009-step2');

            // Langkah 1: Tekan Esc & klik backdrop -> modal tetap terbuka dan tidak ada tombol X / Batal.
            $browser->assertMissing('@close-rating-modal-x')
                ->assertMissing('@close-rating-modal')
                ->keys('body', WebDriverKeys::ESCAPE)
                ->pause(300);

            $browser->script("document.querySelector('[dusk=\"rating-modal\"]')?.click();");
            $browser->pause(300);

            $stillOpen = $browser->script("return {$this->ratingModalShownJs()};")[0];
            $this->assertTrue($stillOpen, 'Modal Mandatory Rating tidak boleh tertutup dengan Esc atau klik backdrop.');
            $browser->shot('Aqeel/sprint_2/TC.Rating.009-step1');

            // Langkah 3a: Request AJAX JSON ke rute lain -> HTTP 423 Locked.
            $lockedRes = $this->fetchJson($browser, '/e-learning', 'GET');
            $this->assertSame(423, $lockedRes['status']);
            $this->assertStringContainsString('Harap lengkapi dan kirim rating rekomendasi', (string) ($lockedRes['json']['message'] ?? ''));
            $this->assertStringContainsString("/kuis/hasil/{$attempt->id}", (string) ($lockedRes['json']['redirect'] ?? ''));

            // Langkah 3b: Logout (POST /logout) tetap diizinkan.
            $this->submitHiddenForm($browser, '/logout', 'POST');
            $browser->assertPathIs('/')
                ->assertGuest()
                ->shot('Aqeel/sprint_2/TC.Rating.009-step3');
        });
    }

    /**
     * Case ID  : TC.Rating.010
     * Test Case: Validasi pengiriman form Rating tanpa pilihan atau dengan ID opsi tidak sah / soft-deleted.
     */
    public function test_tc_rating_010_validasi_form_rating_kosong_dan_opsi_tidak_sah(): void
    {
        $user = $this->makeUser();
        $material = LearningMaterial::factory()->create(['is_published' => true]);
        $this->completeVideo($user, $material);

        $deletedOption = RatingQuestion::activeConfig()->options->firstWhere('score', 1);
        $deletedOption->delete();

        $this->browse(function (Browser $browser) use ($user, $material, $deletedOption) {
            // Langkah 1a: Klik Kirim Rating tanpa memilih opsi -> validasi client-side menahan & kunci tetap aktif.
            $browser->loginAs($user)
                ->visit("/e-learning/{$material->id}")
                ->waitUntil($this->ratingModalShownJs(), 5)
                ->click('@submit-rating-button')
                ->waitForText('Pilih salah satu opsi rating terlebih dahulu sebelum mengirim.')
                ->shot('Aqeel/sprint_2/TC.Rating.010-step1');

            // Langkah 1b: Bypass server-side dengan rating_option_id kosong.
            $this->submitHiddenForm($browser, "/e-learning/{$material->id}/ulasan", 'POST', [
                'rating_option_id' => '',
            ]);
            $browser->waitUntil($this->ratingModalShownJs(), 5)
                ->assertSee('Pilih salah satu opsi rating terlebih dahulu.');

            // Langkah 2a: ID opsi tidak ada (999999).
            $this->submitHiddenForm($browser, "/e-learning/{$material->id}/ulasan", 'POST', [
                'rating_option_id' => '999999',
            ]);
            $browser->waitUntil($this->ratingModalShownJs(), 5)
                ->assertSee('Opsi rating tidak tersedia atau sudah diubah.');

            // Langkah 2b: ID opsi yang sudah di-soft-delete.
            $this->submitHiddenForm($browser, "/e-learning/{$material->id}/ulasan", 'POST', [
                'rating_option_id' => (string) $deletedOption->id,
            ]);
            $browser->waitUntil($this->ratingModalShownJs(), 5)
                ->assertSee('Opsi rating tidak tersedia atau sudah diubah.')
                ->shot('Aqeel/sprint_2/TC.Rating.010-step2');
        });

        $this->assertDatabaseCount('learning_reviews', 0);
    }

    /**
     * Case ID  : TC.Rating.011
     * Test Case: Pembaruan (update) rating yang sudah pernah diberikan pengguna pada materi yang sama.
     */
    public function test_tc_rating_011_pembaruan_rating_pada_materi_yang_sama(): void
    {
        $user = $this->makeUser();
        $material = LearningMaterial::factory()->create(['is_published' => true]);
        $this->completeVideo($user, $material);

        $optionFour = RatingQuestion::activeConfig()->options->firstWhere('score', 4);
        LearningReview::create([
            'user_id' => $user->id,
            'material_id' => $material->id,
            'rating' => $optionFour->score,
            'rating_option_id' => $optionFour->id,
        ]);

        $this->browse(function (Browser $browser) use ($user, $material) {
            $browser->loginAs($user)
                ->visit("/e-learning/{$material->id}")
                ->assertSeeIn('@open-rating-modal', 'Ubah Rating Saya')
                ->click('@open-rating-modal')
                ->waitUntil($this->ratingModalShownJs(), 5)
                ->click('@rating-option-5')
                ->clickAndWaitForReload('@submit-rating-button')
                ->assertPathIs("/e-learning/{$material->id}")
                ->assertSee('Rating materi berhasil diperbarui.')
                ->assertSeeIn('@reviews', '5 · Sangat Merekomendasikan')
                ->shot('Aqeel/sprint_2/TC.Rating.011-step1');
        });

        $this->assertSame(1, LearningReview::where('user_id', $user->id)->where('material_id', $material->id)->count());
        $this->assertDatabaseHas('learning_reviews', [
            'user_id' => $user->id,
            'material_id' => $material->id,
            'rating' => 5,
        ]);
    }

    /**
     * Case ID  : TC.Rating.012
     * Test Case: Celah anti-skip setelah tab ditutup lama (idle 15 menit lalu buka ulang halaman).
     */
    public function test_tc_rating_012_anti_skip_setelah_idle_15_menit_dan_buka_ulang(): void
    {
        $user = $this->makeUser();
        $material = LearningMaterial::factory()->create([
            'is_published' => true,
            'duration_seconds' => 600,
        ]);

        // Progres awal 5 detik dengan last_seen_at 15 menit lalu.
        MaterialProgress::factory()->create([
            'user_id' => $user->id,
            'material_id' => $material->id,
            'max_watched_seconds' => 5,
            'duration_seconds' => 600,
            'completed_at' => null,
            'last_seen_at' => now()->subMinutes(15),
        ]);

        $this->browse(function (Browser $browser) use ($user, $material) {
            // Buka ulang halaman materi -> session material_watch_started diperbarui ke waktu sekarang.
            $browser->loginAs($user)
                ->visit("/e-learning/{$material->id}");

            // Segera kirim loncatan ke 600 detik -> server tetap menganggap skipped: true & completed: false.
            $res = $this->fetchJson($browser, "/e-learning/{$material->id}/progres", 'POST', [
                'watched_seconds' => 600,
                'duration_seconds' => 600,
                'ended' => true,
            ]);

            $this->assertSame(200, $res['status']);
            $this->assertTrue($res['json']['skipped']);
            $this->assertFalse($res['json']['completed']);
            $this->assertLessThan(60, $res['json']['max_watched_seconds']);
            $browser->shot('Aqeel/sprint_2/TC.Rating.012-step1');
        });
    }

    /**
     * Case ID  : TC.Rating.013
     * Test Case: Race condition saat heartbeat syncProgress() sedang in-flight bersamaan dengan
     *            event YT.PlayerState.ENDED (flag antrean pendingEndedSync).
     */
    public function test_tc_rating_013_race_condition_heartbeat_dan_event_video_ended(): void
    {
        $user = $this->makeUser();
        $material = LearningMaterial::factory()->create([
            'is_published' => true,
            'video_url' => self::YOUTUBE_URL,
            'duration_seconds' => 10,
        ]);
        Quiz::factory()->withQuestions(2, 2)->create([
            'material_id' => $material->id,
            'created_by' => $material->admin_id,
        ]);

        MaterialProgress::factory()->create([
            'user_id' => $user->id,
            'material_id' => $material->id,
            'max_watched_seconds' => 9,
            'duration_seconds' => 10,
            'completed_at' => null,
            'last_seen_at' => now()->subSeconds(3),
        ]);

        $this->browse(function (Browser $browser) use ($user, $material) {
            $browser->loginAs($user)
                ->visit("/e-learning/{$material->id}")
                ->assertDisabled('@quiz-button');

            $this->mountMockYoutubePlayer($browser, 9, 10);

            // Intercept fetch progres: tahan request pertama (simulasi Slow 3G) sampai event ENDED dipicu.
            $browser->script(<<<'JS'
                window.__raceLog = [];
                window.__releaseFirstHeartbeat = null;
                const origFetch = window.fetch.bind(window);
                let interceptedFirst = false;

                window.fetch = function (input, init) {
                    const url = typeof input === 'string' ? input : (input?.url || '');
                    if (url.includes('/progres')) {
                        const bodyObj = init?.body ? JSON.parse(init.body) : {};
                        window.__raceLog.push(bodyObj);
                        if (!interceptedFirst) {
                            interceptedFirst = true;
                            return new Promise((resolve, reject) => {
                                window.__releaseFirstHeartbeat = () => origFetch(input, init).then(resolve, reject);
                            });
                        }
                    }
                    return origFetch(input, init);
                };

                // 1) Mulai PLAYING -> memicu heartbeat pertama (isSyncing = true, tertahan).
                window.__mockYtHandlers.onStateChange?.({ target: window.__mockYtPlayer, data: window.YT.PlayerState.PLAYING });

                // 2) Tepat saat request pertama masih in-flight, picu event ENDED -> masuk antrean pendingEndedSync.
                window.__mockYtState.currentTime = 10;
                window.__mockYtHandlers.onStateChange?.({ target: window.__mockYtPlayer, data: window.YT.PlayerState.ENDED });

                // 3) Lepaskan respons request pertama -> blok finally harus otomatis mengirim request ENDED.
                window.__releaseFirstHeartbeat?.();
            JS);

            // Verifikasi antrean pendingEndedSync terkirim & UI membuka tombol Mulai Kuis tanpa macet.
            $browser->waitUntil("document.querySelector('a[dusk=\"quiz-button\"]') !== null", 5)
                ->assertSeeIn('@video-progress-badge', 'Selesai ditonton')
                ->assertSeeIn('@video-completed-notice', 'Tombol Mulai Kuis sekarang sudah terbuka.')
                ->shot('Aqeel/sprint_2/TC.Rating.013-step1');

            $raceLog = $browser->script('return window.__raceLog;')[0];
            $this->assertGreaterThanOrEqual(2, count($raceLog), 'Harus ada minimal 2 request progres (heartbeat + antrean ENDED).');
            $this->assertTrue((bool) ($raceLog[count($raceLog) - 1]['ended'] ?? false));
        });

        $this->assertTrue($user->fresh()->hasCompletedMaterial($material));
    }

    /**
     * Case ID  : TC.Rating.014
     * Test Case: Pencegahan deadlock saat materi diubah ke Draf / dihapus ketika pengguna
     *            sedang terkunci Mandatory Rating (auto-release session).
     */
    public function test_tc_rating_014_pencegahan_deadlock_saat_materi_didrafkan_atau_dihapus(): void
    {
        $user = $this->makeUser();
        $material = LearningMaterial::factory()->create(['is_published' => true]);
        $quiz = Quiz::factory()->withQuestions(2, 2)->create([
            'material_id' => $material->id,
            'created_by' => $material->admin_id,
        ]);
        $this->completeVideo($user, $material);

        $attempt = QuizAttempt::create([
            'user_id' => $user->id,
            'quiz_id' => $quiz->id,
            'score' => 100,
            'correct_count' => 2,
            'incorrect_count' => 0,
            'started_at' => now()->subMinutes(2),
            'completed_at' => now(),
        ]);

        $this->browse(function (Browser $browser) use ($user, $material, $attempt) {
            // Aktifkan kunci mandatory_rating di session pengguna.
            $browser->loginAs($user)
                ->visit("/kuis/hasil/{$attempt->id}")
                ->assertPresent('@rating-modal');

            // Pastikan kunci aktif sebelum materi diubah.
            $browser->visit('/')
                ->assertPathIs("/kuis/hasil/{$attempt->id}");

            // Langkah 1: Simulasi Admin mengubah Materi X menjadi Draf secara real-time.
            $material->update(['is_published' => false]);

            // Langkah 2: Pengguna klik Beranda ('/') & E-Learning ('/e-learning') -> kunci otomatis dilepas tanpa deadlock/404.
            $browser->visit('/')
                ->assertPathIs('/')
                ->visit('/e-learning')
                ->assertPathIs('/e-learning')
                ->shot('Aqeel/sprint_2/TC.Rating.014-step2');
        });
    }

    /**
     * Case ID  : TC.Rating.015
     * Test Case: Ketiadaan kolom ulasan teks (comment/review_text) & pencegahan manipulasi skor
     *            langsung pada payload rating (anti mass-assignment).
     */
    public function test_tc_rating_015_ketiadaan_kolom_ulasan_dan_anti_manipulasi_skor(): void
    {
        $user = $this->makeUser();
        $material = LearningMaterial::factory()->create(['is_published' => true]);
        $this->completeVideo($user, $material);

        $optionOne = RatingQuestion::activeConfig()->options->firstWhere('score', 1);

        $this->browse(function (Browser $browser) use ($user, $material, $optionOne) {
            $browser->loginAs($user)
                ->visit("/e-learning/{$material->id}")
                ->waitUntil($this->ratingModalShownJs(), 5)
                ->assertMissing('[dusk="rating-modal"] textarea')
                ->assertMissing('[dusk="rating-modal"] [name="comment"]')
                ->assertMissing('[dusk="rating-modal"] [name="review_text"]');

            // Kirim payload dengan opsi skor 1 namun menyisipkan rating = 5 dan comment / review_text palsu.
            $this->submitHiddenForm($browser, "/e-learning/{$material->id}/ulasan", 'POST', [
                'rating_option_id' => (string) $optionOne->id,
                'rating' => '5',
                'comment' => 'Ulasan ilegal',
                'review_text' => 'Ulasan ilegal',
            ]);

            $browser->assertPathIs("/e-learning/{$material->id}")
                ->assertSee('Rating materi berhasil disimpan.')
                ->assertDontSee('Ulasan ilegal')
                ->shot('Aqeel/sprint_2/TC.Rating.015-step1');
        });

        $this->assertDatabaseHas('learning_reviews', [
            'user_id' => $user->id,
            'material_id' => $material->id,
            'rating_option_id' => $optionOne->id,
            'rating' => 1,
            'review_text' => null,
        ]);
    }

    private function completeVideo(User $user, LearningMaterial $material): void
    {
        MaterialProgress::factory()->completed()->create([
            'user_id' => $user->id,
            'material_id' => $material->id,
        ]);
    }

    private function ratingModalShownJs(): string
    {
        return "document.querySelector('[dusk=\"rating-modal\"]')?.classList.contains('show')";
    }

    /**
     * Pasang mock window.YT.Player agar logika real video-progress.js (rewind, restart,
     * anti-percepat > 1x, anti-skip maju, race condition ENDED) teruji deterministik di headless Chrome.
     */
    private function mountMockYoutubePlayer(Browser $browser, int $initialSeconds, int $durationSeconds): void
    {
        $browser->script(<<<JS
            (function () {
                window.__mockYtState = {
                    currentTime: {$initialSeconds},
                    duration: {$durationSeconds},
                    playbackRate: 1,
                };
                window.__mockYtHandlers = {};
                window.YT = {
                    PlayerState: { ENDED: 0, PLAYING: 1, PAUSED: 2, BUFFERING: 3 },
                    Player: function (iframeId, options) {
                        window.__mockYtHandlers = options?.events || {};
                        window.__mockYtPlayer = {
                            getCurrentTime: () => window.__mockYtState.currentTime,
                            getDuration: () => window.__mockYtState.duration,
                            getPlaybackRate: () => window.__mockYtState.playbackRate,
                            setPlaybackRate: (rate) => { window.__mockYtState.playbackRate = rate; },
                            seekTo: (sec) => { window.__mockYtState.currentTime = sec; },
                            playVideo: () => {},
                        };
                        window.__mockYtHandlers.onReady?.({ target: window.__mockYtPlayer });
                        return window.__mockYtPlayer;
                    },
                };
                if (typeof window.onYouTubeIframeAPIReady === 'function') {
                    window.onYouTubeIframeAPIReady();
                }
            })();
        JS);
    }

    /**
     * @param  array<string, string>  $fields
     */
    private function submitHiddenForm(Browser $browser, string $action, string $method = 'POST', array $fields = []): void
    {
        $payload = json_encode([
            'action' => $action,
            'method' => strtoupper($method),
            'fields' => $fields,
        ], JSON_THROW_ON_ERROR);

        $browser->waitForReload(function (Browser $b) use ($payload) {
            $b->script(<<<JS
                (function (cfg) {
                    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                    const form = document.createElement('form');
                    form.method = 'POST';
                    form.action = cfg.action;
                    const addInput = (name, value) => {
                        const input = document.createElement('input');
                        input.type = 'hidden';
                        input.name = name;
                        input.value = value;
                        form.appendChild(input);
                    };
                    addInput('_token', token);
                    if (cfg.method !== 'POST') {
                        addInput('_method', cfg.method);
                    }
                    Object.entries(cfg.fields).forEach(([k, v]) => addInput(k, v));
                    document.body.appendChild(form);
                    form.submit();
                })({$payload});
            JS);
        });
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array{status: int, body: string, json: ?array<string, mixed>}
     */
    private function fetchJson(Browser $browser, string $url, string $method = 'POST', array $body = []): array
    {
        $payload = json_encode([
            'url' => $url,
            'method' => strtoupper($method),
            'body' => $body,
        ], JSON_THROW_ON_ERROR);

        $browser->script(<<<JS
            window.__duskFetchJson = null;
            (async function (cfg) {
                const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                const res = await fetch(cfg.url, {
                    method: cfg.method,
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': token,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: cfg.method === 'GET' ? undefined : JSON.stringify(cfg.body),
                    credentials: 'same-origin',
                });
                const text = await res.text();
                let parsed = null;
                try { parsed = JSON.parse(text); } catch {}
                window.__duskFetchJson = { status: res.status, body: text, json: parsed };
            })({$payload});
        JS);

        $browser->waitUntil('window.__duskFetchJson !== null', 5);

        return $browser->script('return window.__duskFetchJson;')[0];
    }
}
