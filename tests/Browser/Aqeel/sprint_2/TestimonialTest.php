<?php

namespace Tests\Browser\Aqeel\sprint_2;

use App\Enums\EducationLevel;
use App\Enums\EventStatus;
use App\Enums\RegistrationStatus;
use App\Models\CareerEvent;
use App\Models\LearningMaterial;
use App\Models\MaterialProgress;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\Testimonial;
use App\Models\TestimonialQuestion;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Concerns\BuildsSprint2Data;
use Tests\Browser\Concerns\CreatesTestUsers;
use Tests\Browser\Concerns\SendsRawRequests;
use Tests\DuskTestCase;

/**
 * PBI #31 — Melihat Testimoni (TC.Testimoni.001–013).
 */
#[Group('aqeel')]
#[Group('sprint_2')]
#[Group('sprint2')]
class TestimonialTest extends DuskTestCase
{
    use BuildsSprint2Data, CreatesTestUsers, DatabaseMigrations, SendsRawRequests;

    /**
     * Case ID  : TC.Testimoni.001
     * Test Case: Super Admin melihat pertanyaan testimoni default dan memperbaruinya dengan teks
     *            pertanyaan baru yang valid (1–500 karakter), lalu pop-up Pengguna menampilkannya.
     */
    public function test_tc_testimoni_001_pengelolaan_master_pertanyaan_testimoni(): void
    {
        $superAdmin = $this->makeSuperAdmin();
        $eligibleUser = $this->makeUser(['name' => 'Aqeel Pembelajar']);
        $this->seedCompletedVideos($eligibleUser, 5);

        $newQuestion = 'Ceritakan pengalaman paling berkesan selama belajar dan mengikuti mentoring di AbisLulus!';

        $this->browse(function (Browser $browser) use ($superAdmin, $eligibleUser, $newQuestion) {
            // Langkah 1: Super Admin melihat halaman Manajemen Testimoni & teks default.
            $browser->loginAs($superAdmin)
                ->visit('/super-admin/testimonials')
                ->assertSee('Master Pertanyaan Testimoni')
                ->assertInputValue('@testimonial-question-input', TestimonialQuestion::DEFAULT_QUESTION)
                ->shot('Aqeel/sprint_2/TC.Testimoni.001-step1');

            // Langkah 2: Perbarui teks pertanyaan lalu simpan.
            $browser->clear('@testimonial-question-input')
                ->type('@testimonial-question-input', $newQuestion)
                ->clickAndWaitForReload('@testimonial-question-submit')
                ->assertPathIs('/super-admin/testimonials')
                ->assertSee('Pertanyaan master testimoni berhasil diperbarui.')
                ->assertInputValue('@testimonial-question-input', $newQuestion)
                ->shot('Aqeel/sprint_2/TC.Testimoni.001-step2');

            // Langkah 3: Login sebagai Pengguna (>= 5 aktivitas) & cek pertanyaan baru di pop-up.
            $browser->loginAs($eligibleUser)
                ->visit('/')
                ->waitUntil($this->testimonialModalFullyShownJs(), 5)->pause(150)
                ->assertSeeIn('@testimonial-question-text', $newQuestion)
                ->shot('Aqeel/sprint_2/TC.Testimoni.001-step3');
        });

        $question = TestimonialQuestion::activeConfig();
        $this->assertSame($newQuestion, $question->question_text);
        $this->assertSame($superAdmin->id, $question->updated_by);
    }

    /**
     * Case ID  : TC.Testimoni.002
     * Test Case: Super Admin mengosongkan pertanyaan (0 karakter / hanya spasi) atau memasukkan
     *            teks 501 karakter (> batas maksimal 500 karakter).
     */
    public function test_tc_testimoni_002_validasi_panjang_master_pertanyaan(): void
    {
        $superAdmin = $this->makeSuperAdmin();
        $originalQuestion = TestimonialQuestion::activeConfig()->question_text;

        $this->browse(function (Browser $browser) use ($superAdmin) {
            // Langkah 1: Hanya spasi (0 karakter setelah trim).
            $browser->loginAs($superAdmin)
                ->visit('/super-admin/testimonials')
                ->disableHtmlValidation()
                ->clear('@testimonial-question-input')
                ->type('@testimonial-question-input', '     ')
                ->clickAndWaitForReload('@testimonial-question-submit')
                ->assertPathIs('/super-admin/testimonials')
                ->assertSee('Pertanyaan testimoni wajib diisi.')
                ->shot('Aqeel/sprint_2/TC.Testimoni.002-step1');

            // Langkah 2: Tepat 501 karakter (hapus maxlength di browser untuk menguji validasi server).
            $browser->visit('/super-admin/testimonials')
                ->disableHtmlValidation();

            $browser->script("document.querySelector('[dusk=\"testimonial-question-input\"]').removeAttribute('maxlength');");

            $browser->clear('@testimonial-question-input')
                ->type('@testimonial-question-input', str_repeat('a', 501))
                ->clickAndWaitForReload('@testimonial-question-submit')
                ->assertPathIs('/super-admin/testimonials')
                ->assertSee('Pertanyaan testimoni maksimal 500 karakter.')
                ->shot('Aqeel/sprint_2/TC.Testimoni.002-step2');
        });

        $this->assertSame($originalQuestion, TestimonialQuestion::activeConfig()->question_text);
    }

    /**
     * Case ID  : TC.Testimoni.003
     * Test Case: Pemicu pop-up testimoni pada batas minimum tepat 3 riwayat aktivitas (tunggal, gabungan,
     *            dan aktivitas ke-3 lewat penyelesaian video yang punya kuis) serta batas valid esai 20 & 500 karakter.
     * Expected : Pop-up muncul otomatis menampilkan "3 riwayat aktivitas", pertanyaan master aktif, field esai
     *            tanpa rating bintang, tombol "Nanti Saja" & "Kirim Testimoni". Bila aktivitas ke-3 selesai lewat
     *            video berkuis, POST /e-learning/{material}/progres mengembalikan testimonial_ready: true dan halaman
     *            reload otomatis memunculkan pop-up. Esai 20/500 karakter tersimpan (is_visible = false, rating = null)
     *            dengan flash "Terima kasih! Testimonimu berhasil dikirim dan menunggu kurasi Super Admin."
     */
    public function test_tc_testimoni_003_pemicu_popup_3_aktivitas_dan_batas_valid_esai(): void
    {
        // Partisi aktivitas yang tepat berjumlah 3 (BVA batas bawah valid).
        $partitions = [
            '3-elearning' => [3, 0, 0],
            '3-kuis' => [0, 3, 0],
            '3-kegiatan' => [0, 0, 3],
            '2-kegiatan-1-kuis' => [0, 1, 2],
            '2-video-1-kuis' => [2, 1, 0],
            '1-video-1-kuis-1-kegiatan' => [1, 1, 1],
        ];

        $users = [];
        foreach ($partitions as $label => [$videos, $quizzes, $events]) {
            $users[$label] = $this->makeUser(['name' => 'User '.str_replace('-', ' ', $label)]);
            if ($videos > 0) {
                $this->seedCompletedVideos($users[$label], $videos);
            }
            if ($quizzes > 0) {
                $this->seedCompletedQuizzes($users[$label], $quizzes);
            }
            if ($events > 0) {
                $this->seedActiveEvents($users[$label], $events);
            }
            $this->assertSame(3, $users[$label]->completedActivityCount(), "Partisi {$label} harus tepat 3 aktivitas.");
        }

        // Partisi video: 2 aktivitas, lalu aktivitas ke-3 = menyelesaikan video yang punya kuis aktif.
        // (a) lewat request langsung ke endpoint progres, (b) lewat video-progress.js dengan player tiruan.
        $videoMaterials = [];
        $videoUsers = [];
        foreach (['endpoint', 'auto-reload'] as $label) {
            $videoUsers[$label] = $this->makeUser(['name' => "User video ke-3 {$label}"]);
            $this->seedCompletedVideos($videoUsers[$label], 1);
            $this->seedCompletedQuizzes($videoUsers[$label], 1);
            $this->assertSame(2, $videoUsers[$label]->completedActivityCount());

            $videoMaterials[$label] = LearningMaterial::factory()->create([
                'is_published' => true,
                'video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
                'duration_seconds' => 10,
            ]);
            Quiz::factory()->withQuestions(2, 2)->create([
                'material_id' => $videoMaterials[$label]->id,
                'created_by' => $videoMaterials[$label]->admin_id,
            ]);
        }

        $minEssay = 'AbisLulus sangat ok!'; // tepat 20 karakter
        $maxEssay = str_repeat('B', 500);     // tepat 500 karakter

        $this->assertSame(20, mb_strlen($minEssay));
        $this->assertSame(500, mb_strlen($maxEssay));

        $this->browse(function (Browser $browser) use ($users, $videoUsers, $videoMaterials, $minEssay, $maxEssay) {
            // Langkah 1: Semua partisi 3 aktivitas memicu pop-up otomatis tanpa rating bintang.
            foreach ($users as $label => $candidate) {
                $browser->loginAs($candidate)->visit('/');
                $this->waitForTestimonialModalFullyShown($browser);
                $browser->assertSeeIn('@testimonial-prompt-modal', '3 riwayat aktivitas')
                    ->assertSeeIn('@testimonial-question-text', TestimonialQuestion::DEFAULT_QUESTION)
                    ->assertVisible('@testimonial-content-input')
                    ->assertVisible('@testimonial-dismiss-button')
                    ->assertVisible('@testimonial-submit-button')
                    ->assertMissing('[dusk="testimonial-prompt-modal"] input[name="rating"]')
                    ->shot("Aqeel/sprint_2/TC.Testimoni.003-step1-{$label}");
            }

            // Langkah 1 (video, a): aktivitas ke-3 diselesaikan lewat POST progres -> testimonial_ready: true.
            $material = $videoMaterials['endpoint'];
            $browser->loginAs($videoUsers['endpoint'])
                ->visit("/e-learning/{$material->id}")
                ->assertMissing('@testimonial-prompt-modal');

            $progressRes = $this->fetchJson($browser, "/e-learning/{$material->id}/progres", 'POST', [
                'watched_seconds' => 10,
                'duration_seconds' => 10,
                'ended' => true,
            ]);

            $this->assertSame(200, $progressRes['status']);
            $this->assertTrue($progressRes['json']['just_completed']);
            $this->assertTrue($progressRes['json']['quiz_unlocked']);
            $this->assertFalse($progressRes['json']['rating_unlocked']);
            $this->assertTrue($progressRes['json']['testimonial_ready']);

            $browser->visit("/e-learning/{$material->id}");
            $this->waitForTestimonialModalFullyShown($browser);
            $browser->assertSeeIn('@testimonial-prompt-modal', '3 riwayat aktivitas')
                ->shot('Aqeel/sprint_2/TC.Testimoni.003-step1-video-endpoint');

            // Langkah 1 (video, b): video-progress.js menerima testimonial_ready lalu memuat ulang halaman sendiri.
            $material = $videoMaterials['auto-reload'];
            $browser->loginAs($videoUsers['auto-reload'])
                ->visit("/e-learning/{$material->id}")
                ->assertMissing('@testimonial-prompt-modal');

            // Simulasikan pemutaran normal 0 -> 10 detik (naik 1 detik tiap 300 ms, di bawah batas anti-skip 1,8 detik
            // per polling), lalu event ENDED. video-progress.js mengirim progres sendiri dan reload saat testimonial_ready.
            $this->mountMockYoutubePlayer($browser, 0, 10);
            $browser->waitForReload(function (Browser $b) {
                $b->script(<<<'JS'
                    const state = window.__mockYtState;
                    const handlers = window.__mockYtHandlers;
                    handlers.onStateChange?.({ target: window.__mockYtPlayer, data: window.YT.PlayerState.PLAYING });
                    const timer = window.setInterval(() => {
                        state.currentTime = Math.min(state.duration, state.currentTime + 1);
                        if (state.currentTime >= state.duration) {
                            window.clearInterval(timer);
                            window.setTimeout(() => {
                                handlers.onStateChange?.({ target: window.__mockYtPlayer, data: window.YT.PlayerState.ENDED });
                            }, 400);
                        }
                    }, 300);
                JS);
            }, 15);
            $this->waitForTestimonialModalFullyShown($browser);
            $browser->assertSeeIn('@testimonial-prompt-modal', '3 riwayat aktivitas')
                ->shot('Aqeel/sprint_2/TC.Testimoni.003-step1-video-auto-reload');

            // Langkah 2a: Submit tepat 20 karakter (batas bawah valid).
            $browser->loginAs($users['3-elearning'])->visit('/');
            $this->waitForTestimonialModalFullyShown($browser);
            $browser->type('@testimonial-content-input', $minEssay)
                ->clickAndWaitForReload('@testimonial-submit-button')
                ->assertSee('Terima kasih! Testimonimu berhasil dikirim dan menunggu kurasi Super Admin.')
                ->shot('Aqeel/sprint_2/TC.Testimoni.003-step2-min20');

            // Langkah 2b: Akun lain submit tepat 500 karakter (batas atas valid).
            $browser->loginAs($users['1-video-1-kuis-1-kegiatan'])->visit('/');
            $this->waitForTestimonialModalFullyShown($browser);
            $browser->type('@testimonial-content-input', $maxEssay)
                ->clickAndWaitForReload('@testimonial-submit-button')
                ->assertSee('Terima kasih! Testimonimu berhasil dikirim dan menunggu kurasi Super Admin.')
                ->shot('Aqeel/sprint_2/TC.Testimoni.003-step2-max500');
        });

        $this->assertDatabaseHas('testimonials', [
            'user_id' => $users['3-elearning']->id,
            'content' => $minEssay,
            'rating' => null,
            'is_visible' => false,
        ]);

        $this->assertDatabaseHas('testimonials', [
            'user_id' => $users['1-video-1-kuis-1-kegiatan']->id,
            'content' => $maxEssay,
            'rating' => null,
            'is_visible' => false,
        ]);
    }

    /**
     * Case ID  : TC.Testimoni.004
     * Test Case: Pengguna yang baru memiliki 2 riwayat aktivitas (atau 3 kegiatan yang seluruhnya
     *            dibatalkan) tidak melihat pop-up dan ditolak bila mengirim request langsung POST /testimoni.
     * Expected : Pop-up tidak dirender di Beranda, E-Learning, dan Riwayat (aktivitas valid < 3);
     *            POST /testimoni ditolak dengan flash error "Diperlukan minimal 3 riwayat aktivitas ...",
     *            tidak ada data baru di tabel testimonials.
     */
    public function test_tc_testimoni_004_penolakan_di_bawah_3_aktivitas(): void
    {
        // Partisi 1: tepat 2 aktivitas valid (BVA batas bawah invalid).
        $twoActivitiesUser = $this->makeUser(['name' => 'User Dua Aktivitas']);
        $this->seedCompletedVideos($twoActivitiesUser, 1);
        $this->seedCompletedQuizzes($twoActivitiesUser, 1);

        // Partisi 2: 3 kegiatan yang seluruhnya dibatalkan (tidak dihitung).
        $cancelledUser = $this->makeUser(['name' => 'User Tiga Kegiatan Batal']);
        foreach (range(1, 3) as $i) {
            $cancelledEvent = CareerEvent::factory()->create([
                'status' => EventStatus::Published,
                'start_at' => now()->addDays($i),
                'end_at' => now()->addDays($i)->addHours(2),
            ]);
            $cancelledEvent->registrations()->create([
                'user_id' => $cancelledUser->id,
                'status' => RegistrationStatus::Cancelled,
                'registered_at' => now(),
                'cancelled_at' => now(),
            ]);
        }

        $this->assertSame(2, $twoActivitiesUser->completedActivityCount());
        $this->assertSame(0, $cancelledUser->completedActivityCount());

        $this->browse(function (Browser $browser) use ($twoActivitiesUser, $cancelledUser) {
            foreach (['dua-aktivitas' => $twoActivitiesUser, 'kegiatan-batal' => $cancelledUser] as $label => $candidate) {
                // Langkah 1: Pop-up tidak dirender di Beranda, E-Learning, maupun Riwayat.
                foreach (['/', '/e-learning', '/profil/riwayat/e-learning'] as $path) {
                    $browser->loginAs($candidate)
                        ->visit($path)
                        ->assertMissing('@testimonial-prompt-modal');
                }
                $browser->shot("Aqeel/sprint_2/TC.Testimoni.004-step1-{$label}");

                // Langkah 2: Bypass POST /testimoni langsung dari browser session.
                $browser->visit('/');
                $this->submitHiddenForm($browser, '/testimoni', 'POST', [
                    'content' => 'Pengalaman belajar bersama AbisLulus sangat bermanfaat dan mudah dipahami.',
                ]);

                $browser->assertSee('Diperlukan minimal 3 riwayat aktivitas (E-Learning, kuis, atau kegiatan) untuk mengirim testimoni.')
                    ->shot("Aqeel/sprint_2/TC.Testimoni.004-step2-{$label}");
            }
        });

        $this->assertDatabaseCount('testimonials', 0);
    }

    /**
     * Case ID  : TC.Testimoni.005
     * Test Case: Validasi batas panjang esai testimoni 0, 19, dan 501 karakter (client & server).
     */
    public function test_tc_testimoni_005_validasi_batas_panjang_esai_testimoni(): void
    {
        $user = $this->makeUser();
        $this->seedCompletedVideos($user, 5);

        $shortEssay = 'Platform bagus bgt!'; // tepat 19 karakter
        $this->assertSame(19, mb_strlen($shortEssay));

        $this->browse(function (Browser $browser) use ($user, $shortEssay) {
            // Langkah 1: Kosong (0 karakter) -> validasi client-side langsung menolak.
            $browser->loginAs($user)
                ->visit('/')
                ->waitUntil($this->testimonialModalFullyShownJs(), 5)->pause(150)
                ->clear('@testimonial-content-input')
                ->click('@testimonial-submit-button')
                ->waitForText('Isi testimoni wajib diisi.')
                ->shot('Aqeel/sprint_2/TC.Testimoni.005-step1');

            // Langkah 2: Tepat 19 karakter -> validasi menampilkan pesan minimal 20 karakter.
            $browser->clear('@testimonial-content-input')
                ->type('@testimonial-content-input', $shortEssay)
                ->click('@testimonial-submit-button')
                ->waitForText('Isi testimoni minimal 20 karakter.')
                ->shot('Aqeel/sprint_2/TC.Testimoni.005-step2');

            // Langkah 1 & 2 (bypass ke server): StoreTestimonialRequest menolak dengan pesan yang sama.
            $this->submitHiddenForm($browser, '/testimoni', 'POST', ['content' => '']);
            $browser->waitUntil($this->testimonialModalFullyShownJs(), 5)->pause(150)
                ->assertSeeIn('@testimonial-prompt-modal', 'Isi testimoni wajib diisi.')
                ->shot('Aqeel/sprint_2/TC.Testimoni.005-step1-server');

            $this->submitHiddenForm($browser, '/testimoni', 'POST', ['content' => $shortEssay]);
            $browser->waitUntil($this->testimonialModalFullyShownJs(), 5)->pause(150)
                ->assertSeeIn('@testimonial-prompt-modal', 'Isi testimoni minimal 20 karakter.')
                ->shot('Aqeel/sprint_2/TC.Testimoni.005-step2-server');

            // Langkah 3: Bypass maxlength & kirim tepat 501 karakter ke server.
            $this->submitHiddenForm($browser, '/testimoni', 'POST', [
                'content' => str_repeat('x', 501),
            ]);

            $browser->waitUntil($this->testimonialModalFullyShownJs(), 5)->pause(150)
                ->assertSee('Isi testimoni maksimal 500 karakter.')
                ->shot('Aqeel/sprint_2/TC.Testimoni.005-step3');
        });

        $this->assertDatabaseCount('testimonials', 0);
    }

    /**
     * Case ID  : TC.Testimoni.006
     * Test Case: Siklus tunda pop-up ('Nanti Saja') di aktivitas ke-3, tidak muncul di ke-4 & ke-5,
     *            muncul lagi di ke-6 (3+3), dan berhenti permanen setelah submit.
     * Expected : POST /testimoni/tunda menyimpan testimonial_prompt_dismissed_at_count = 3; pop-up tidak
     *            muncul di 4 & 5; muncul kembali dengan "6 riwayat aktivitas"; setelah submit
     *            dismissed_at_count direset ke NULL dan pop-up tidak muncul lagi (aktivitas 7..9).
     */
    public function test_tc_testimoni_006_siklus_tunda_nanti_saja_dan_reprompt_plus_3(): void
    {
        $user = $this->makeUser();
        $this->seedCompletedVideos($user, 3);

        $this->browse(function (Browser $browser) use ($user) {
            // Langkah 1: Muncul di aktivitas ke-3 -> klik "Nanti Saja".
            $browser->loginAs($user)->visit('/');
            $this->waitForTestimonialModalFullyShown($browser);
            $browser->assertSeeIn('@testimonial-prompt-modal', '3 riwayat aktivitas')
                ->click('@testimonial-dismiss-button')
                ->waitUntilMissing('@testimonial-prompt-modal.show', 5)
                // POST /testimoni/tunda dikirim asinkron (fetch) setelah modal tertutup: tunggu sampai tersimpan.
                ->waitUsing(5, 100, fn () => $user->fresh()->testimonial_prompt_dismissed_at_count !== null)
                ->shot('Aqeel/sprint_2/TC.Testimoni.006-step1');

            $this->assertSame(3, $user->fresh()->testimonial_prompt_dismissed_at_count);

            // Langkah 2: Tambah aktivitas ke-4 dan ke-5 -> pop-up tidak muncul (5 < 6).
            $this->seedCompletedVideos($user, 1); // total = 4
            $browser->visit('/')->assertMissing('@testimonial-prompt-modal');

            $this->seedCompletedQuizzes($user, 1); // total = 5
            $browser->visit('/')
                ->assertMissing('@testimonial-prompt-modal')
                ->shot('Aqeel/sprint_2/TC.Testimoni.006-step2');

            // Langkah 3: Tambah aktivitas ke-6 (3 + 3) -> pop-up muncul kembali.
            $this->seedActiveEvents($user, 1); // total = 6
            $browser->visit('/');
            $this->waitForTestimonialModalFullyShown($browser);
            $browser->assertSeeIn('@testimonial-prompt-modal', '6 riwayat aktivitas')
                ->shot('Aqeel/sprint_2/TC.Testimoni.006-step3');

            // Langkah 4: Submit testimoni valid -> berhenti permanen meski aktivitas bertambah (7..9).
            $browser->type('@testimonial-content-input', 'AbisLulus sangat membantu persiapan kerja dan latihan wawancara saya!')
                ->clickAndWaitForReload('@testimonial-submit-button')
                ->assertSee('Terima kasih! Testimonimu berhasil dikirim dan menunggu kurasi Super Admin.');

            $this->assertNull($user->fresh()->testimonial_prompt_dismissed_at_count);

            $this->seedCompletedVideos($user, 3); // total = 9
            $browser->visit('/')
                ->assertMissing('@testimonial-prompt-modal')
                ->shot('Aqeel/sprint_2/TC.Testimoni.006-step4');
        });
    }

    /**
     * Case ID  : TC.Testimoni.007
     * Test Case: Sifat 1x pengisian (immutable): POST kedua dan PUT /testimoni ditolak.
     */
    public function test_tc_testimoni_007_testimoni_hanya_satu_kali_immutable(): void
    {
        $user = $this->makeUser();
        $this->seedCompletedVideos($user, 5);

        $originalContent = 'Testimoni pertama saya yang sudah tersimpan dan bersifat permanen.';
        Testimonial::create([
            'user_id' => $user->id,
            'testimonial_question_id' => TestimonialQuestion::activeConfig()->id,
            'content' => $originalContent,
            'rating' => null,
            'is_visible' => false,
        ]);

        $this->browse(function (Browser $browser) use ($user) {
            // Langkah 1: POST /testimoni kedua ditolak.
            $browser->loginAs($user)
                ->visit('/');

            $this->submitHiddenForm($browser, '/testimoni', 'POST', [
                'content' => 'Mencoba mengirim testimoni kedua yang seharusnya ditolak sistem.',
            ]);

            $browser->assertSee('Kamu sudah pernah mengirim testimoni. Testimoni hanya dapat diisi satu kali.')
                ->shot('Aqeel/sprint_2/TC.Testimoni.007-step1');

            // Langkah 2: PUT /testimoni ditolak 403 Forbidden.
            $browser->visit('/');
            $putStatus = $this->fetchStatus($browser, '/testimoni', 'PUT', [
                'content' => 'Mencoba menimpa testimoni lama melalui method PUT.',
            ]);

            $this->assertSame(403, $putStatus['status']);
            $this->assertStringContainsString('Testimoni hanya dapat diisi satu kali dan tidak dapat diubah.', $putStatus['body']);
            $browser->shot('Aqeel/sprint_2/TC.Testimoni.007-step2');
        });

        $this->assertSame(1, Testimonial::where('user_id', $user->id)->count());
        $this->assertDatabaseHas('testimonials', [
            'user_id' => $user->id,
            'content' => $originalContent,
        ]);
    }

    /**
     * Case ID  : TC.Testimoni.008
     * Test Case: Pembatasan hak akses berdasarkan peran (RBAC) pada fitur Testimoni.
     */
    public function test_tc_testimoni_008_rbac_fitur_testimoni(): void
    {
        $user = $this->makeUser();
        $admin = $this->makeAdmin();
        $superAdmin = $this->makeSuperAdmin();

        $testimonial = Testimonial::create([
            'user_id' => $user->id,
            'testimonial_question_id' => TestimonialQuestion::activeConfig()->id,
            'content' => 'Testimoni contoh untuk pengujian otorisasi manajemen Super Admin.',
            'is_visible' => false,
        ]);

        $this->browse(function (Browser $browser) use ($user, $admin, $superAdmin, $testimonial) {
            // Langkah 1a: Guest tidak melihat pop-up & POST dialihkan ke /login.
            $browser->logout()
                ->visit('/')
                ->assertMissing('@testimonial-prompt-modal');

            $this->submitHiddenForm($browser, '/testimoni', 'POST', [
                'content' => 'Guest mencoba mengirim testimoni tanpa login.',
            ]);
            $browser->assertPathIs('/login');

            $browser->visit('/');
            $this->submitHiddenForm($browser, '/testimoni/tunda', 'POST');
            $browser->assertPathIs('/login')
                ->shot('Aqeel/sprint_2/TC.Testimoni.008-step1-guest');

            // Langkah 1b: Admin & Super Admin tidak melihat pop-up & ditolak 403 saat POST /testimoni & /testimoni/tunda.
            foreach ([$admin, $superAdmin] as $staff) {
                $browser->loginAs($staff)
                    ->visit('/')
                    ->assertMissing('@testimonial-prompt-modal');

                $storeRes = $this->fetchStatus($browser, '/testimoni', 'POST', [
                    'content' => 'Staff tidak boleh mengirim testimoni pengguna.',
                ]);
                $dismissRes = $this->fetchStatus($browser, '/testimoni/tunda', 'POST');

                $this->assertSame(403, $storeRes['status']);
                $this->assertSame(403, $dismissRes['status']);
            }
            $browser->shot('Aqeel/sprint_2/TC.Testimoni.008-step1-staff');

            // Langkah 2: User & Admin ditolak 403 pada panel & endpoint Super Admin.
            foreach ([$user, $admin] as $actor) {
                $browser->loginAs($actor)
                    ->visit('/super-admin/testimonials')
                    ->assertSee('403');

                $questionRes = $this->fetchStatus($browser, '/super-admin/testimonials/question', 'PUT', [
                    'question_text' => 'Diubah tanpa hak akses',
                ]);
                $toggleRes = $this->fetchStatus($browser, "/super-admin/testimonials/{$testimonial->id}/toggle", 'PATCH');

                $this->assertSame(403, $questionRes['status']);
                $this->assertSame(403, $toggleRes['status']);
            }
            $browser->shot('Aqeel/sprint_2/TC.Testimoni.008-step2');
        });

        $this->assertFalse($testimonial->fresh()->is_visible);
        $this->assertSame(TestimonialQuestion::DEFAULT_QUESTION, TestimonialQuestion::activeConfig()->question_text);
    }

    /**
     * Case ID  : TC.Testimoni.009
     * Test Case: Pencarian, filter visibilitas, paginasi, dan kurasi maksimal 10 testimoni tampil.
     */
    public function test_tc_testimoni_009_pencarian_filter_dan_kurasi_10_testimoni(): void
    {
        $superAdmin = $this->makeSuperAdmin();
        $question = TestimonialQuestion::activeConfig();

        $testimonials = collect(range(1, 11))->map(function (int $i) use ($question) {
            $name = $i === 1 ? 'Siti Nurhaliza' : "Peserta Uji {$i}";
            $content = $i === 1
                ? 'Materi Excel dan persiapan CV di AbisLulus sangat membantu saya.'
                : "Pengalaman belajar bersama AbisLulus sangat memuaskan untuk peserta nomor {$i}.";

            return Testimonial::create([
                'user_id' => $this->makeUser(['name' => $name])->id,
                'testimonial_question_id' => $question->id,
                'content' => $content,
                'is_visible' => false,
            ]);
        });

        $this->browse(function (Browser $browser) use ($superAdmin, $testimonials) {
            // Langkah 1: Paginasi 10 item, pencarian, & filter visibilitas.
            $browser->loginAs($superAdmin)
                ->visit('/super-admin/testimonials')
                ->assertSeeIn('@visible-quota-badge', '0 / 10')
                ->assertVisible('@pagination')
                ->type('@testimonial-search-input', 'Excel')
                ->clickAndWaitForReload('@testimonial-filter-submit')
                ->assertQueryStringHas('search', 'Excel')
                ->assertSee('Siti Nurhaliza')
                ->assertDontSee('Peserta Uji 11')
                ->shot('Aqeel/sprint_2/TC.Testimoni.009-step1-search');

            // Pencarian berdasarkan nama pengguna.
            $browser->clear('@testimonial-search-input')
                ->type('@testimonial-search-input', 'Siti')
                ->clickAndWaitForReload('@testimonial-filter-submit')
                ->assertQueryStringHas('search', 'Siti')
                ->assertSee('Siti Nurhaliza')
                ->assertDontSee('Peserta Uji 2')
                ->shot('Aqeel/sprint_2/TC.Testimoni.009-step1-search-nama');

            // Filter "Belum / Disembunyikan" menjaga query string.
            $browser->visit('/super-admin/testimonials')
                ->select('@testimonial-visibility-filter', 'hidden')
                ->clickAndWaitForReload('@testimonial-filter-submit')
                ->assertQueryStringHas('visibility', 'hidden')
                ->assertVisible('@pagination');

            // Paginasi 10 item per halaman dan query visibilitas tetap terbawa ke halaman 2.
            $page2 = $browser->script(<<<'JS'
                const link = Array.from(document.querySelectorAll('[dusk="pagination"] a[href*="page=2"]')).find((a) => a.offsetParent !== null);
                return link ? link.href : '';
            JS)[0];
            $this->assertStringContainsString('visibility=hidden', $page2);
            $browser->visit($page2)
                ->assertQueryStringHas('visibility', 'hidden')
                ->assertQueryStringHas('page', '2')
                ->shot('Aqeel/sprint_2/TC.Testimoni.009-step1-filter-hal2');

            // Langkah 2: Pilih tepat 10 testimoni secara bertahap untuk tampil di Landing Page.
            $tenToActivate = $testimonials->sortByDesc('id')->take(10)->values();

            $browser->visit('/super-admin/testimonials');
            foreach ($tenToActivate as $index => $item) {
                $browser->clickAndWaitForReload("@toggle-testimonial-{$item->id}")
                    ->assertSee('Testimoni berhasil dipilih untuk tampil di Landing Page.')
                    ->assertSeeIn("@testimonial-status-{$item->id}", 'Tampil di Landing')
                    ->assertSeeIn('@visible-quota-badge', ($index + 1).' / 10');
            }

            // Uji filter "Tampil di Landing" menampilkan 10 testimoni aktif.
            $browser->select('@testimonial-visibility-filter', 'visible')
                ->clickAndWaitForReload('@testimonial-filter-submit')
                ->assertQueryStringHas('visibility', 'visible')
                ->assertSeeIn('@visible-quota-badge', '10 / 10')
                ->shot('Aqeel/sprint_2/TC.Testimoni.009-step2');
        });

        $this->assertSame(10, Testimonial::visible()->count());
    }

    /**
     * Case ID  : TC.Testimoni.010
     * Test Case: Batas maksimal 10 testimoni saat mencoba mengaktifkan ke-11 (ditolak),
     *            lalu sembunyikan 1 dan aktifkan ke-11 (berhasil).
     */
    public function test_tc_testimoni_010_batas_maksimal_10_testimoni_kuota_penuh(): void
    {
        $superAdmin = $this->makeSuperAdmin();
        $question = TestimonialQuestion::activeConfig();

        $testimonials = collect(range(1, 11))->map(fn (int $i) => Testimonial::create([
            'user_id' => $this->makeUser(['name' => "Alumni Kuota {$i}"])->id,
            'testimonial_question_id' => $question->id,
            'content' => "Testimoni alumni kuota nomor {$i} selama mengikuti program AbisLulus.",
            'is_visible' => $i <= 10,
        ]));

        $firstActive = $testimonials->first();
        $eleventhHidden = $testimonials->last();

        $this->browse(function (Browser $browser) use ($superAdmin, $firstActive, $eleventhHidden) {
            // Langkah 1: Filter hidden -> tombol ke-11 nonaktif, dan bypass PATCH ditolak server.
            $browser->loginAs($superAdmin)
                ->visit('/super-admin/testimonials?visibility=hidden')
                ->assertSeeIn('@visible-quota-badge', '10 / 10')
                ->assertDisabled("@toggle-testimonial-{$eleventhHidden->id}");

            $this->submitHiddenForm($browser, "/super-admin/testimonials/{$eleventhHidden->id}/toggle", 'PATCH');

            $browser->assertSee('Maksimal 10 testimoni yang dapat ditampilkan di Landing Page. Sembunyikan salah satu testimoni terlebih dahulu.')
                ->assertSeeIn('@visible-quota-badge', '10 / 10')
                ->shot('Aqeel/sprint_2/TC.Testimoni.010-step1');

            $this->assertFalse($eleventhHidden->fresh()->is_visible);

            // Langkah 2: Sembunyikan 1 testimoni aktif (10 -> 9), lalu tampilkan ke-11 (9 -> 10).
            $browser->visit('/super-admin/testimonials?visibility=visible')
                ->clickAndWaitForReload("@toggle-testimonial-{$firstActive->id}")
                ->assertSee('Testimoni disembunyikan dari Landing Page.')
                ->assertSeeIn('@visible-quota-badge', '9 / 10');

            $browser->visit('/super-admin/testimonials?visibility=hidden')
                ->clickAndWaitForReload("@toggle-testimonial-{$eleventhHidden->id}")
                ->assertSee('Testimoni berhasil dipilih untuk tampil di Landing Page.')
                ->assertSeeIn('@visible-quota-badge', '10 / 10')
                ->shot('Aqeel/sprint_2/TC.Testimoni.010-step2');
        });

        $this->assertFalse($firstActive->fresh()->is_visible);
        $this->assertTrue($eleventhHidden->fresh()->is_visible);
        $this->assertSame(10, Testimonial::visible()->count());
    }

    /**
     * Case ID  : TC.Testimoni.011
     * Test Case: Tampilan section Testimoni di Landing Page untuk 0 (empty state),
     *            1–3 (single slide tanpa navigasi), dan 4–10 (slider multi-kartu responsif).
     * Catatan  : Desktop/tablet/mobile diuji dengan mengubah ukuran jendela browser (1280, 820, 390 px), bukan
     *            perangkat fisik.
     */
    public function test_tc_testimoni_011_tampilan_landing_page_empty_single_dan_carousel(): void
    {
        $question = TestimonialQuestion::activeConfig();

        $this->browse(function (Browser $browser) use ($question) {
            // Langkah 1: 0 testimoni aktif -> empty state.
            $browser->logout()
                ->visit('/')
                ->assertVisible('@testimonials-empty')
                ->assertSeeIn('@landing-testimonials', 'Belum ada testimoni pengguna.')
                ->assertMissing('@testimonial-carousel')
                ->shot('Aqeel/sprint_2/TC.Testimoni.011-step1-empty');

            // Langkah 2: 3 testimoni aktif -> 1 slide tanpa kontrol Prev/Next.
            foreach (range(1, 3) as $i) {
                // Alumni Slide 1 tanpa jenjang/institusi -> subjudul fallback 'Pengguna AbisLulus'.
                $profile = $i === 1 ? $this->emptyProfile() : ['education_level' => EducationLevel::cases()[0], 'institution' => "Kampus Slide {$i}"];
                Testimonial::create([
                    'user_id' => $this->makeUser(['name' => "Alumni Slide {$i}"], $profile)->id,
                    'testimonial_question_id' => $question->id,
                    'content' => "Testimoni bermanfaat ke-{$i} dari pengguna AbisLulus.",
                    'is_visible' => true,
                ]);
            }

            $browser->visit('/')
                ->assertMissing('@testimonials-empty')
                ->assertVisible('@testimonial-carousel')
                ->assertPresent('@testimonial-slide-0')
                ->assertMissing('@testimonial-slide-1')
                ->assertMissing('@testimonial-carousel-controls')
                ->assertSeeIn('@landing-testimonials', 'Alumni Slide 1')
                ->assertSeeIn('@landing-testimonials', 'Alumni Slide 3')
                ->shot('Aqeel/sprint_2/TC.Testimoni.011-step2-single');

            $this->assertSame(3, count($browser->elements('[dusk="landing-testimonial-card"]')));

            // Isi kartu: nama, subjudul (jenjang · institusi atau fallback), avatar, kutipan, tanpa bintang.
            $cards = $browser->script(<<<'JS'
                return Array.from(document.querySelectorAll('[dusk="landing-testimonial-card"]')).map((card) => ({
                    text: card.innerText,
                    avatar: card.querySelector('img, [class*="avatar"]') !== null,
                    stars: card.querySelectorAll('.bi-star, .bi-star-fill, .bi-star-half').length,
                }));
            JS)[0];
            foreach ($cards as $card) {
                $this->assertTrue($card['avatar'], 'Setiap kartu testimoni harus menampilkan avatar.');
                $this->assertSame(0, $card['stars'], 'Kartu testimoni tidak boleh menampilkan rating bintang.');
            }
            $byName = collect($cards)->keyBy(fn ($c) => collect(['Alumni Slide 1', 'Alumni Slide 2', 'Alumni Slide 3'])->first(fn ($n) => str_contains($c['text'], $n)));
            $this->assertStringContainsString('Pengguna AbisLulus', $byName['Alumni Slide 1']['text']);
            $this->assertStringContainsString('Kampus Slide 2', $byName['Alumni Slide 2']['text']);
            $this->assertStringContainsString('Testimoni bermanfaat ke-2', $byName['Alumni Slide 2']['text']);

            // Langkah 3: Tambah 4 lagi (total 7 testimoni = 3 slide: 3 + 3 + 1) -> kontrol aktif & responsif.
            foreach (range(4, 7) as $i) {
                Testimonial::create([
                    'user_id' => $this->makeUser(['name' => "Alumni Slide {$i}"])->id,
                    'testimonial_question_id' => $question->id,
                    'content' => "Testimoni bermanfaat ke-{$i} dari pengguna AbisLulus.",
                    'is_visible' => true,
                ]);
            }

            $browser->resize(1280, 900)
                ->visit('/')
                ->assertVisible('@testimonial-carousel-controls')
                ->assertPresent('@testimonial-slide-0')
                ->assertPresent('@testimonial-slide-1')
                ->assertPresent('@testimonial-slide-2');

            $this->assertSame(7, count($browser->elements('[dusk="landing-testimonial-card"]')));

            // Klik Next -> berpindah ke slide kedua.
            $browser->scrollIntoView('@testimonial-next')
                ->click('@testimonial-next')
                ->waitUntil("document.querySelector('[dusk=\"testimonial-slide-1\"]')?.classList.contains('active')", 5)
                ->shot('Aqeel/sprint_2/TC.Testimoni.011-step3-desktop');

            // Prev -> kembali ke slide pertama; indikator ke-3 -> slide ketiga.
            // Autoplay (7 detik) dimatikan dulu agar perpindahan otomatis tidak bertabrakan dengan klik test.
            $browser->script(<<<'JS'
                const carousel = window.bootstrap.Carousel.getOrCreateInstance(document.querySelector('[dusk="testimonial-carousel"]'));
                carousel._config.ride = false;
                carousel._config.interval = false;
                carousel.pause();
            JS);
            $this->waitCarouselIdle($browser);
            $browser->click('@testimonial-prev')
                ->waitUntil("document.querySelector('[dusk=\"testimonial-slide-0\"]')?.classList.contains('active')", 5);
            $this->waitCarouselIdle($browser);
            $this->assertSame(3, count($browser->elements('[dusk="testimonial-carousel-controls"] [data-bs-slide-to]')));
            $browser->click('[dusk="testimonial-carousel-controls"] [data-bs-slide-to="2"]')
                ->waitUntil("document.querySelector('[dusk=\"testimonial-slide-2\"]')?.classList.contains('active')", 5)
                ->shot('Aqeel/sprint_2/TC.Testimoni.011-step3-indikator');
            $this->waitCarouselIdle($browser);

            // 3 kartu per baris di desktop.
            $browser->visit('/');
            $this->assertSame(3, $this->cardsInFirstRowOfActiveSlide($browser));

            // Cek tampilan tablet & mobile tanpa horizontal overflow.
            foreach (['tablet' => [820, 1180], 'mobile' => [390, 844]] as $label => [$width, $height]) {
                $browser->resize($width, $height)
                    ->visit('/')
                    ->assertVisible('@testimonial-carousel-controls');

                $overflow = $browser->script('return document.documentElement.scrollWidth > window.innerWidth + 1;')[0];
                $this->assertFalse($overflow, "Landing page tidak boleh overflow pada viewport {$label}.");
                $this->assertSame($label === 'tablet' ? 2 : 1, $this->cardsInFirstRowOfActiveSlide($browser), "Jumlah kolom kartu pada viewport {$label}.");
                $browser->shot("Aqeel/sprint_2/TC.Testimoni.011-step3-{$label}");
            }

            $browser->resize(1920, 1080);
        });
    }

    /**
     * Case ID  : TC.Testimoni.012
     * Test Case: Ketahanan UI & keamanan terhadap input tak terduga:
     *            spasi saja, payload XSS <script>, dan string 300 karakter tanpa spasi.
     */
    public function test_tc_testimoni_012_keamanan_xss_spasi_dan_teks_tanpa_spasi(): void
    {
        $superAdmin = $this->makeSuperAdmin();
        $userSpace = $this->makeUser(['name' => 'User Spasi']);
        $userXss = $this->makeUser(['name' => 'User XSS']);
        $userLongWord = $this->makeUser(['name' => 'User Tanpa Spasi']);

        $this->seedCompletedVideos($userSpace, 5);
        $this->seedCompletedVideos($userXss, 5);
        $this->seedCompletedVideos($userLongWord, 5);

        $xssPayload = '<script>window.__xssExecuted = true;</script> sangat membantu persiapan kerja!';
        $longWord = str_repeat('a', 300);

        $this->browse(function (Browser $browser) use ($superAdmin, $userSpace, $userXss, $userLongWord, $xssPayload, $longWord) {
            // Langkah 1: 25 spasi -> dianggap kosong setelah trim.
            $browser->loginAs($userSpace)
                ->visit('/')
                ->waitUntil($this->testimonialModalFullyShownJs(), 5)->pause(150)
                ->type('@testimonial-content-input', str_repeat(' ', 25))
                ->click('@testimonial-submit-button')
                ->waitForText('Isi testimoni wajib diisi.')
                ->shot('Aqeel/sprint_2/TC.Testimoni.012-step1');

            // Langkah 2: Kirim payload XSS -> tidak pernah dieksekusi di Super Admin maupun Landing Page.
            $browser->loginAs($userXss)
                ->visit('/')
                ->waitUntil($this->testimonialModalFullyShownJs(), 5)->pause(150)
                ->type('@testimonial-content-input', $xssPayload)
                ->clickAndWaitForReload('@testimonial-submit-button')
                ->assertSee('Terima kasih! Testimonimu berhasil dikirim dan menunggu kurasi Super Admin.');

            $xssRecord = Testimonial::where('user_id', $userXss->id)->firstOrFail();

            // Langkah 3: Kirim 300 huruf bersambung tanpa spasi.
            $browser->loginAs($userLongWord)
                ->visit('/')
                ->waitUntil($this->testimonialModalFullyShownJs(), 5)->pause(150)
                ->type('@testimonial-content-input', $longWord)
                ->clickAndWaitForReload('@testimonial-submit-button')
                ->assertSee('Terima kasih! Testimonimu berhasil dikirim dan menunggu kurasi Super Admin.');

            $longRecord = Testimonial::where('user_id', $userLongWord->id)->firstOrFail();

            // Super Admin mengaktifkan keduanya dan memeriksa keamanan & layout.
            $browser->loginAs($superAdmin)
                ->visit('/super-admin/testimonials')
                ->clickAndWaitForReload("@toggle-testimonial-{$xssRecord->id}")
                ->clickAndWaitForReload("@toggle-testimonial-{$longRecord->id}")
                ->assertSee($xssPayload);

            $xssRanInAdmin = $browser->script('return Boolean(window.__xssExecuted);')[0];
            $this->assertFalse($xssRanInAdmin, 'Script XSS tidak boleh dieksekusi di panel Super Admin.');

            $adminOverflow = $browser->script('return document.documentElement.scrollWidth > window.innerWidth + 1;')[0];
            $this->assertFalse($adminOverflow, 'Teks panjang tanpa spasi tidak boleh menyebabkan overflow di panel Super Admin.');
            $browser->shot('Aqeel/sprint_2/TC.Testimoni.012-step2-admin');

            // Periksa di Landing Page.
            $browser->logout()
                ->visit('/')
                ->assertSeeIn('@landing-testimonials', $xssPayload);

            $xssRanInLanding = $browser->script('return Boolean(window.__xssExecuted);')[0];
            $this->assertFalse($xssRanInLanding, 'Script XSS tidak boleh dieksekusi di Landing Page.');

            $landingOverflow = $browser->script('return document.documentElement.scrollWidth > window.innerWidth + 1;')[0];
            $this->assertFalse($landingOverflow, 'Teks panjang tanpa spasi tidak boleh merusak tata letak Landing Page.');
            $browser->shot('Aqeel/sprint_2/TC.Testimoni.012-step3-landing');
        });
    }

    /**
     * Case ID  : TC.Testimoni.013
     * Test Case: Konflik pop-up Testimoni vs Mandatory Rating (Testimoni mengalah) &
     *            submit invalid saat aktivitas < 3 tidak memicu pop-up muncul.
     */
    public function test_tc_testimoni_013_konflik_mandatory_rating_dan_submit_invalid_under_threshold(): void
    {
        // User A: >= 3 aktivitas sekaligus lulus kuis (mandatory_rating aktif).
        $userA = $this->makeUser(['name' => 'User Konflik Modal']);
        $this->seedCompletedVideos($userA, 4);

        $material = LearningMaterial::factory()->create(['is_published' => true]);
        MaterialProgress::factory()->completed()->create([
            'user_id' => $userA->id,
            'material_id' => $material->id,
        ]);

        $quiz = Quiz::factory()->withQuestions(2, 2)->create([
            'material_id' => $material->id,
            'created_by' => $material->admin_id,
        ]);

        $attempt = QuizAttempt::create([
            'user_id' => $userA->id,
            'quiz_id' => $quiz->id,
            'score' => 100,
            'correct_count' => 2,
            'incorrect_count' => 0,
            'started_at' => now()->subMinutes(3),
            'completed_at' => now(),
        ]);

        $this->assertGreaterThanOrEqual(5, $userA->completedActivityCount());

        // User B: baru 2 aktivitas (< 3).
        $userB = $this->makeUser(['name' => 'User Dua Aktivitas']);
        $this->seedCompletedVideos($userB, 2);

        $this->browse(function (Browser $browser) use ($userA, $userB, $attempt) {
            // Langkah 1: User A membuka hasil kuis -> session mandatory_rating aktif; modal testimoni ditahan.
            $browser->loginAs($userA)
                ->visit("/kuis/hasil/{$attempt->id}")
                ->assertPresent('@rating-modal')
                ->assertMissing('@testimonial-prompt-modal')
                ->shot('Aqeel/sprint_2/TC.Testimoni.013-step1');

            // Langkah 2: User B (2 aktivitas) kirim POST /testimoni dengan 'abc' -> validasi panjang teks menolak,
            // modal tetap tidak muncul.
            // Sesi User A (berisi penanda mandatory rating) dibuang dulu, seperti pengguna lain di perangkat lain.
            $browser->driver->manage()->deleteAllCookies();
            $browser->loginAs($userB)
                ->visit('/');

            $jsonRes = $this->fetchJson($browser, '/testimoni', 'POST', ['content' => 'abc']);
            $this->assertSame(422, $jsonRes['status']);
            $this->assertContains('Isi testimoni minimal 20 karakter.', $jsonRes['json']['errors']['content'] ?? []);

            $this->submitHiddenForm($browser, '/testimoni', 'POST', [
                'content' => 'abc',
            ]);

            $browser->assertMissing('@testimonial-prompt-modal')
                ->shot('Aqeel/sprint_2/TC.Testimoni.013-step2');
        });
    }

    /**
     * Tunggu transisi slide carousel testimoni selesai (Bootstrap mengabaikan klik selama transisi).
     */
    private function waitCarouselIdle(Browser $browser): void
    {
        $browser->waitUntil("document.querySelector('[dusk=\"testimonial-carousel\"] .carousel-item-next, [dusk=\"testimonial-carousel\"] .carousel-item-prev') === null", 5)
            ->pause(400);
    }

    /**
     * Jumlah kartu yang berada di baris pertama slide aktif (3 desktop, 2 tablet, 1 mobile).
     */
    private function cardsInFirstRowOfActiveSlide(Browser $browser): int
    {
        return (int) $browser->script(<<<'JS'
            const cards = Array.from(document.querySelectorAll('[dusk="testimonial-carousel"] .carousel-item.active [dusk="landing-testimonial-card"]'));
            if (cards.length === 0) { return 0; }
            const top = Math.round(cards[0].getBoundingClientRect().top);
            return cards.filter((c) => Math.abs(Math.round(c.getBoundingClientRect().top) - top) <= 2).length;
        JS)[0];
    }

    private function testimonialModalShownJs(): string
    {
        return "document.querySelector('[dusk=\"testimonial-prompt-modal\"]')?.classList.contains('show')";
    }

    /**
     * Modal tampil penuh: kelas "show" terpasang DAN animasi fade-in selesai (opacity 1).
     */
    private function testimonialModalFullyShownJs(): string
    {
        return $this->testimonialModalShownJs()
            ." && getComputedStyle(document.querySelector('[dusk=\"testimonial-prompt-modal\"]')).opacity === '1'";
    }

    /**
     * Tunggu pop-up testimoni tampil penuh (animasi fade-in selesai). Selama fade-in, teks modal
     * belum dianggap terlihat oleh WebDriver dan Bootstrap mengabaikan klik tombol tutup.
     */
    private function waitForTestimonialModalFullyShown(Browser $browser): void
    {
        $browser->waitUntil($this->testimonialModalFullyShownJs(), 5)->pause(150);
    }

    private function seedCompletedVideos(User $user, int $count): void
    {
        foreach (range(1, $count) as $unused) {
            $material = LearningMaterial::factory()->create(['is_published' => true]);
            MaterialProgress::factory()->completed()->create([
                'user_id' => $user->id,
                'material_id' => $material->id,
            ]);
        }
    }

    private function seedCompletedQuizzes(User $user, int $count): void
    {
        $quiz = Quiz::factory()->create();
        foreach (range(1, $count) as $unused) {
            QuizAttempt::create([
                'user_id' => $user->id,
                'quiz_id' => $quiz->id,
                'score' => 85,
                'correct_count' => 4,
                'incorrect_count' => 1,
                'started_at' => now()->subMinutes(5),
                'completed_at' => now(),
            ]);
        }
    }

    private function seedActiveEvents(User $user, int $count): void
    {
        foreach (range(1, $count) as $i) {
            $event = CareerEvent::factory()->create([
                'status' => EventStatus::Published,
                'start_at' => now()->addDays($i),
                'end_at' => now()->addDays($i)->addHours(2),
            ]);
            $event->registrations()->create([
                'user_id' => $user->id,
                'status' => RegistrationStatus::Registered,
                'registered_at' => now(),
            ]);
        }
    }
}
