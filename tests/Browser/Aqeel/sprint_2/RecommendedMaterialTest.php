<?php

namespace Tests\Browser\Aqeel\sprint_2;

use App\Models\Course;
use App\Models\LearningMaterial;
use App\Models\LearningReview;
use App\Models\RatingOption;
use App\Models\RatingQuestion;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Concerns\CreatesTestUsers;
use Tests\DuskTestCase;

/**
 * PBI #32 — Lihat Materi Berdasarkan Hasil Rating Rekomendasi Pengguna Lain (TC.Rekomendasi.001–011).
 */
#[Group('aqeel')]
#[Group('sprint_2')]
#[Group('sprint2')]
class RecommendedMaterialTest extends DuskTestCase
{
    use CreatesTestUsers, DatabaseMigrations;

    /**
     * Case ID  : TC.Rekomendasi.001
     * Test Case: Pengurutan utama 'Materi Paling Direkomendasikan' di Landing Page berdasarkan
     *            jumlah 'Sangat Merekomendasikan' terbanyak, beserta kelengkapan informasi kartu.
     */
    public function test_tc_rekomendasi_001_pengurutan_utama_landing_page(): void
    {
        $admin = $this->makeAdmin();
        $course = Course::factory()->for($admin, 'admin')->create(['title' => 'Kursus Sukses Karier']);

        // Materi A: 3 suara skor 5 + 1 suara skor 1 (avg 4.0) -> #1
        $this->materialWithRatings('Materi A Top Rekomendasi', [5, 5, 5, 1], [
            'admin_id' => $admin->id,
            'course_id' => $course->id,
        ]);

        // Materi B: 2 suara skor 5 (avg 5.0) -> #2
        $this->materialWithRatings('Materi B Dua Rekomendasi', [5, 5], [
            'admin_id' => $admin->id,
            'course_id' => $course->id,
        ]);

        // Materi C: 5 suara skor 4 (avg 4.0, 0 suara skor 5) -> #3
        $this->materialWithRatings('Materi C Tanpa Skor Lima', [4, 4, 4, 4, 4], [
            'admin_id' => $admin->id,
            'course_id' => $course->id,
        ]);

        $this->browse(function (Browser $browser) {
            $browser->logout()
                ->visit('/')
                ->assertMissing('@recommended-empty')
                ->assertSeeIn('@recommended-materials', 'Materi Paling Direkomendasikan');

            // Langkah 1: Verifikasi urutan kartu #1 -> #2 -> #3.
            $titles = $this->recommendedCardTitles($browser);
            $this->assertSame([
                'Materi A Top Rekomendasi',
                'Materi B Dua Rekomendasi',
                'Materi C Tanpa Skor Lima',
            ], $titles);

            // Langkah 2: Verifikasi detail informasi setiap kartu.
            $cards = $browser->script(<<<'JS'
                return Array.from(document.querySelectorAll('[dusk="recommended-material-card"]')).map((el) => el.innerText);
            JS)[0];

            $this->assertStringContainsString('#1', $cards[0]);
            $this->assertStringContainsString('Kursus Sukses Karier', $cards[0]);
            $this->assertStringContainsString('3 sangat merekomendasikan', $cards[0]);
            $this->assertStringContainsString('4.0', $cards[0]);
            $this->assertStringContainsString('(4)', $cards[0]);
            $this->assertStringContainsString('Mulai Belajar', $cards[0]);

            $this->assertStringContainsString('#2', $cards[1]);
            $this->assertStringContainsString('2 sangat merekomendasikan', $cards[1]);
            $this->assertStringContainsString('5.0', $cards[1]);
            $this->assertStringContainsString('(2)', $cards[1]);

            $this->assertStringContainsString('#3', $cards[2]);
            $this->assertStringContainsString('0 sangat merekomendasikan', $cards[2]);
            $this->assertStringContainsString('4.0', $cards[2]);
            $this->assertStringContainsString('(5)', $cards[2]);

            $browser->scrollIntoView('@recommended-materials')
                ->shot('Aqeel/sprint_2/TC.Rekomendasi.001-step2');
        });
    }

    /**
     * Case ID  : TC.Rekomendasi.002
     * Test Case: Aturan pemecah seri (tie-breaker): top_count -> avg -> reviews_count -> id DESC.
     */
    public function test_tc_rekomendasi_002_aturan_tie_breaker_urutan_materi(): void
    {
        // Semua 0 suara skor 5.
        $this->materialWithRatings('Materi W Tiga Skor Tiga', [3, 3, 3]);     // avg 3.0, 3 rating -> #4
        $this->materialWithRatings('Materi Y Satu Skor Empat Lama', [4]);     // avg 4.0, 1 rating, ID lebih kecil -> #3
        $this->materialWithRatings('Materi Z Satu Skor Empat Baru', [4]);     // avg 4.0, 1 rating, ID lebih besar -> #2
        $this->materialWithRatings('Materi X Dua Skor Empat', [4, 4]);        // avg 4.0, 2 rating -> #1

        $this->browse(function (Browser $browser) {
            $browser->logout()
                ->visit('/')
                ->scrollIntoView('@recommended-materials');

            $titles = $this->recommendedCardTitles($browser);
            $this->assertSame([
                'Materi X Dua Skor Empat',
                'Materi Z Satu Skor Empat Baru',
                'Materi Y Satu Skor Empat Lama',
                'Materi W Tiga Skor Tiga',
            ], $titles);

            $browser->shot('Aqeel/sprint_2/TC.Rekomendasi.002-step1');
        });
    }

    /**
     * Case ID  : TC.Rekomendasi.003
     * Test Case: Batas jumlah tampilan kartu di Landing Page: 0 (empty state), 1, 6, dan 10 (dipotong 6).
     */
    public function test_tc_rekomendasi_003_batas_jumlah_tampilan_kartu_landing_page(): void
    {
        $this->browse(function (Browser $browser) {
            // Langkah 1: 0 materi ber-rating -> empty state.
            LearningMaterial::factory()->create(['title' => 'Materi Belum Berating']);

            $browser->logout()
                ->visit('/')
                ->scrollIntoView('@recommended-materials')
                ->assertVisible('@recommended-empty')
                ->assertSeeIn('@recommended-materials', 'Belum ada materi yang direkomendasikan.')
                ->shot('Aqeel/sprint_2/TC.Rekomendasi.003-step1-empty');

            // Langkah 2a: 1 materi ber-rating -> tepat 1 kartu (#1).
            $this->materialWithRatings('Video Rating Lima 1', [5]);

            $browser->visit('/')
                ->assertMissing('@recommended-empty');
            $this->assertCount(1, $this->recommendedCardTitles($browser));
            $browser->assertSeeIn('@recommended-rank', '#1');

            // Langkah 2b: Tepat 6 materi ber-rating (2 rating 5 + 4 rating 4).
            $this->materialWithRatings('Video Rating Lima 2', [5]);
            foreach (range(1, 4) as $i) {
                $this->materialWithRatings("Video Rating Empat {$i}", [4]);
            }

            $browser->visit('/')
                ->scrollIntoView('@recommended-materials');
            $this->assertCount(6, $this->recommendedCardTitles($browser));
            $browser->shot('Aqeel/sprint_2/TC.Rekomendasi.003-step2-six');

            // Langkah 3: Tambah 4 video rating 3 (total 10 materi ber-rating) -> tetap dipotong tepat 6 teratas.
            foreach (range(1, 4) as $i) {
                $this->materialWithRatings("Video Rating Tiga {$i}", [3]);
            }

            $browser->visit('/')
                ->scrollIntoView('@recommended-materials');

            $titles = $this->recommendedCardTitles($browser);
            $this->assertCount(6, $titles);
            $this->assertContains('Video Rating Lima 1', array_slice($titles, 0, 2));
            $this->assertContains('Video Rating Lima 2', array_slice($titles, 0, 2));

            foreach (range(1, 4) as $i) {
                $this->assertContains("Video Rating Empat {$i}", array_slice($titles, 2, 4));
                $this->assertNotContains("Video Rating Tiga {$i}", $titles);
            }

            $browser->shot('Aqeel/sprint_2/TC.Rekomendasi.003-step3-top6');
        });
    }

    /**
     * Case ID  : TC.Rekomendasi.004
     * Test Case: Pengecualian materi draf, materi kursus draf/terhapus, materi soft-deleted,
     *            dan materi published tanpa rating di Landing Page.
     */
    public function test_tc_rekomendasi_004_pengecualian_materi_tidak_publik_dan_tanpa_rating(): void
    {
        $user = $this->makeUser();
        $this->materialWithRatings('Materi Publik Valid', [5]);

        // (a) Materi Draf dengan 10 rating skor 5
        $this->materialWithRatings('Materi Draf Sepuluh Rating', array_fill(0, 10, 5), ['is_published' => false]);

        // (b) Materi Published milik Kursus Draf dengan 8 rating skor 5
        $draftCourse = Course::factory()->unpublished()->create();
        $this->materialWithRatings('Materi Kursus Draf', array_fill(0, 8, 5), ['course_id' => $draftCourse->id]);

        // (b2) Materi Published milik Kursus yang sudah dihapus (soft-delete) dengan 6 rating skor 5
        $deletedCourse = Course::factory()->create();
        $this->materialWithRatings('Materi Kursus Terhapus', array_fill(0, 6, 5), ['course_id' => $deletedCourse->id]);
        $deletedCourse->delete();

        // (c) Materi soft-deleted dengan 7 rating skor 5
        $this->materialWithRatings('Materi Soft Deleted', array_fill(0, 7, 5))->delete();

        // (d) Materi Published dengan 0 rating
        LearningMaterial::factory()->create(['title' => 'Materi Nol Rating', 'is_published' => true]);

        $this->browse(function (Browser $browser) use ($user) {
            foreach (['guest' => null, 'user' => $user] as $label => $actor) {
                if ($actor === null) {
                    $browser->logout();
                } else {
                    $browser->loginAs($actor);
                }

                $browser->visit('/')
                    ->scrollIntoView('@recommended-materials')
                    ->assertSeeIn('@recommended-materials', 'Materi Publik Valid')
                    ->assertDontSeeIn('@recommended-materials', 'Materi Draf Sepuluh Rating')
                    ->assertDontSeeIn('@recommended-materials', 'Materi Kursus Draf')
                    ->assertDontSeeIn('@recommended-materials', 'Materi Kursus Terhapus')
                    ->assertDontSeeIn('@recommended-materials', 'Materi Soft Deleted')
                    ->assertDontSeeIn('@recommended-materials', 'Materi Nol Rating')
                    ->shot("Aqeel/sprint_2/TC.Rekomendasi.004-step1-{$label}");

                $this->assertSame(['Materi Publik Valid'], $this->recommendedCardTitles($browser));
            }
        });
    }

    /**
     * Case ID  : TC.Rekomendasi.005
     * Test Case: Tampilan rekap & rincian rating rekomendasi di panel Admin
     *            (/admin/courses/{course} dan /admin/materials/{material}).
     */
    public function test_tc_rekomendasi_005_tampilan_rekap_dan_rincian_rating_panel_admin(): void
    {
        $admin = $this->makeAdmin(['name' => 'Admin Pemilik']);
        $course = Course::factory()->for($admin, 'admin')->create(['title' => 'Kursus Persiapan Kerja']);
        $video1 = LearningMaterial::factory()->forCourse($course, 1)->create([
            'admin_id' => $admin->id,
            'title' => 'Video Membuat CV ATS',
        ]);
        $video2 = LearningMaterial::factory()->forCourse($course, 2)->create([
            'admin_id' => $admin->id,
            'title' => 'Video Negosiasi Gaji',
        ]);

        $question = RatingQuestion::activeConfig();
        $optFive = $question->options->firstWhere('score', 5);
        $optFour = $question->options->firstWhere('score', 4);

        $raterA = $this->makeUser(['name' => 'Siti Pelajar']);
        $raterB = $this->makeUser(['name' => 'Budi Santoso']);

        $reviewA = LearningReview::create([
            'user_id' => $raterA->id,
            'material_id' => $video1->id,
            'rating' => $optFive->score,
            'rating_option_id' => $optFive->id,
        ]);
        $reviewB = LearningReview::create([
            'user_id' => $raterB->id,
            'material_id' => $video1->id,
            'rating' => $optFour->score,
            'rating_option_id' => $optFour->id,
        ]);

        $this->browse(function (Browser $browser) use ($admin, $course, $video1, $video2, $reviewA, $reviewB) {
            // Langkah 1: Detail Kursus Admin.
            $browser->loginAs($admin)
                ->visit("/admin/courses/{$course->id}")
                ->assertSeeIn('@course-rating-summary', 'Ringkasan Rating Kursus')
                ->assertSeeIn('@course-rating-summary', '4.5 / 5.0')
                ->assertSeeIn("@course-material-item-{$video1->id}", 'Video Membuat CV ATS')
                ->assertSeeIn("@course-material-rating-{$video1->id}", '4.5 / 5.0')
                ->assertSeeIn("@course-material-rating-{$video1->id}", '1 Sangat Merekomendasikan')
                ->assertSeeIn("@course-material-rating-{$video1->id}", '(2 rating)')
                ->assertSeeIn("@course-material-item-{$video2->id}", 'Video Negosiasi Gaji')
                ->assertSeeIn("@course-material-rating-{$video2->id}", 'Belum ada rating')
                ->shot('Aqeel/sprint_2/TC.Rekomendasi.005-step1');

            // Ringkasan dibaca per pasangan label -> nilai agar angka tidak cocok secara kebetulan.
            $summary = $browser->script(<<<'JS'
                const dts = Array.from(document.querySelectorAll('[dusk="course-rating-summary"] dt'));
                return Object.fromEntries(dts.map((dt) => [dt.textContent.trim(), dt.nextElementSibling.textContent.trim()]));
            JS)[0];
            $this->assertSame('4.5 / 5.0', $summary['Rata-rata Rating']);
            $this->assertSame('2', $summary['Total Pemberi Rating']);
            $this->assertCount(3, $summary);
            $topLabel = collect(array_keys($summary))->first(fn ($k) => str_contains($k, 'Sangat Merekomendasikan'));
            $this->assertNotNull($topLabel, 'Ringkasan harus memuat jumlah opsi rekomendasi tertinggi.');
            $this->assertSame('1', $summary[$topLabel]);

            // Badge nomor urut video 1, 2 sejajar judul.
            $numbers = $browser->script(<<<'JS'
                return Array.from(document.querySelectorAll('[dusk^="course-material-item-"]')).map((li) => li.querySelector('.me-auto > .badge').textContent.trim());
            JS)[0];
            $this->assertSame(['1', '2'], $numbers);

            // Langkah 2a: Klik "Lihat Rincian Rating" -> collapsible terbuka menampilkan distribusi & daftar penilai tanpa kolom ulasan.
            $browser->click("@toggle-rating-detail-{$video1->id}")
                ->waitUntil("document.querySelector('[dusk=\"course-material-rating-detail-{$video1->id}\"]')?.classList.contains('show')", 5)
                ->assertSeeIn("@course-material-rating-detail-{$video1->id}", 'Distribusi Jawaban')
                ->assertSeeIn("@course-material-rating-detail-{$video1->id}", 'Siti Pelajar')
                ->assertSeeIn("@course-material-rating-detail-{$video1->id}", 'Budi Santoso')
                ->assertSeeIn("@course-material-rating-detail-{$video1->id}", '5 · Sangat Merekomendasikan')
                ->assertSeeIn("@course-material-rating-detail-{$video1->id}", '4 · Merekomendasikan')
                ->assertSeeIn("@course-material-rating-detail-{$video1->id}", $reviewA->updated_at->format('d M Y, H:i'))
                ->assertSeeIn("@course-material-rating-detail-{$video1->id}", $reviewB->updated_at->format('d M Y, H:i'))
                ->assertDontSeeIn("@course-material-rating-detail-{$video1->id}", 'Ulasan Tambahan')
                ->shot('Aqeel/sprint_2/TC.Rekomendasi.005-step2-course');

            // Langkah 2b: Detail Materi Admin (/admin/materials/{material}).
            $browser->visit("/admin/materials/{$video1->id}")
                ->assertSeeIn('@admin-material-ratings', 'Rating Rekomendasi Pengguna')
                ->assertSeeIn('@admin-material-ratings', '4.5 / 5.0')
                ->assertSeeIn('@admin-material-ratings', '1 Sangat Merekomendasikan')
                ->assertSeeIn('@admin-material-ratings', 'Siti Pelajar')
                ->assertSeeIn('@admin-material-ratings', 'Budi Santoso')
                ->assertDontSeeIn('@admin-material-ratings', 'Ulasan Tambahan')
                ->shot('Aqeel/sprint_2/TC.Rekomendasi.005-step2-material');
        });
    }

    /**
     * Case ID  : TC.Rekomendasi.006
     * Test Case: Isolasi hak akses Admin lain vs Super Admin vs User pada halaman rating materi & kursus.
     */
    public function test_tc_rekomendasi_006_isolasi_hak_akses_admin_super_admin_dan_user(): void
    {
        $ownerAdmin = $this->makeAdmin(['name' => 'Admin A']);
        $otherAdmin = $this->makeAdmin(['name' => 'Admin B']);
        $superAdmin = $this->makeSuperAdmin();
        $user = $this->makeUser(['name' => 'Pengguna Biasa']);

        $course = Course::factory()->for($ownerAdmin, 'admin')->create(['title' => 'Kursus Rahasia Admin A']);
        $material = LearningMaterial::factory()->forCourse($course, 1)->create([
            'admin_id' => $ownerAdmin->id,
            'title' => 'Video Khusus Admin A',
        ]);

        $optFive = RatingQuestion::activeConfig()->options->firstWhere('score', 5);
        LearningReview::create([
            'user_id' => $user->id,
            'material_id' => $material->id,
            'rating' => $optFive->score,
            'rating_option_id' => $optFive->id,
        ]);

        $this->browse(function (Browser $browser) use ($otherAdmin, $superAdmin, $user, $course, $material) {
            // Langkah 1: Admin B ditolak 403 pada kursus & materi milik Admin A.
            $browser->loginAs($otherAdmin)
                ->visit("/admin/courses/{$course->id}")
                ->assertSee('403')
                ->assertDontSee('Kursus Rahasia Admin A')
                ->visit("/admin/materials/{$material->id}")
                ->assertSee('403')
                ->assertDontSee('Video Khusus Admin A')
                ->shot('Aqeel/sprint_2/TC.Rekomendasi.006-step1');

            // Langkah 2a: User ditolak 403.
            $browser->loginAs($user)
                ->visit("/admin/courses/{$course->id}")
                ->assertSee('403')
                ->visit("/admin/materials/{$material->id}")
                ->assertSee('403');

            // Langkah 2b: Super Admin diizinkan melihat seluruh rating milik Admin A.
            $browser->loginAs($superAdmin)
                ->visit("/admin/courses/{$course->id}")
                ->assertSee('Kursus Rahasia Admin A')
                ->assertSee('1 Sangat Merekomendasikan')
                ->visit("/admin/materials/{$material->id}")
                ->assertSee('Video Khusus Admin A')
                ->assertSeeIn('@admin-material-ratings', $user->name)
                ->shot('Aqeel/sprint_2/TC.Rekomendasi.006-step2');
        });
    }

    /**
     * Case ID  : TC.Rekomendasi.007
     * Test Case: Sinkronisasi label & ranking saat opsi 'Rekomendasi Tertinggi' diubah di Master Rating.
     */
    public function test_tc_rekomendasi_007_sinkronisasi_perubahan_opsi_rekomendasi_tertinggi(): void
    {
        $superAdmin = $this->makeSuperAdmin();
        $admin = $this->makeAdmin();
        $course = Course::factory()->for($admin, 'admin')->create(['title' => 'Kursus Dinamis']);

        $materialOldFive = $this->materialWithRatings('Materi Tiga Skor Lima', [5, 5, 5], [
            'admin_id' => $admin->id,
            'course_id' => $course->id,
        ]);

        $materialNewSix = LearningMaterial::factory()->forCourse($course, 2)->create([
            'admin_id' => $admin->id,
            'title' => 'Materi Wajib Ditonton',
            'is_published' => true,
        ]);

        $this->browse(function (Browser $browser) use ($superAdmin, $admin, $course, $materialOldFive, $materialNewSix) {
            // Langkah 1: Super Admin menambah opsi skor 6 "Wajib Ditonton" & menandainya sebagai rekomendasi tertinggi.
            $browser->loginAs($superAdmin)
                ->visit('/super-admin/master-rating')
                ->click('@add-option-button')
                ->waitFor('@option-row-5');

            $browser->clear('[dusk="option-row-5"] [data-field="score"]')
                ->type('[dusk="option-row-5"] [data-field="score"]', '6')
                ->type('[dusk="option-row-5"] [data-field="label"]', 'Wajib Ditonton')
                ->click('[dusk="option-row-5"] [data-field="top"]')
                ->clickAndWaitForReload('@submit-button')
                ->assertSee('Konfigurasi master rating berhasil diperbarui.')
                ->shot('Aqeel/sprint_2/TC.Rekomendasi.007-step1');

            $topSix = RatingQuestion::activeConfig()->options->firstWhere('score', 6);
            $this->assertNotNull($topSix);
            $this->assertTrue($topSix->is_top_recommendation);
            $this->assertFalse(RatingQuestion::activeConfig()->options->firstWhere('score', 5)->is_top_recommendation);
            $this->assertSame(1, RatingQuestion::activeConfig()->options->where('is_top_recommendation', true)->count());

            // Beri 1 rating skor 6 pada Materi Baru.
            LearningReview::create([
                'user_id' => $this->makeUser()->id,
                'material_id' => $materialNewSix->id,
                'rating' => $topSix->score,
                'rating_option_id' => $topSix->id,
            ]);

            // Langkah 2: Landing Page & Detail Kursus Admin otomatis memakai label & urutan baru.
            $browser->logout()
                ->visit('/')
                ->scrollIntoView('@recommended-materials')
                ->assertSeeIn('@recommended-materials', '1 wajib ditonton');

            $this->assertSame([
                $materialNewSix->title,
                $materialOldFive->title,
            ], $this->recommendedCardTitles($browser));

            $browser->shot('Aqeel/sprint_2/TC.Rekomendasi.007-step2-landing');

            $browser->loginAs($admin)
                ->visit("/admin/courses/{$course->id}")
                ->assertSeeIn('@course-rating-summary', 'Wajib Ditonton')
                ->assertSeeIn("@course-material-rating-{$materialNewSix->id}", '1 Wajib Ditonton')
                ->shot('Aqeel/sprint_2/TC.Rekomendasi.007-step2-admin');
        });
    }

    /**
     * Case ID  : TC.Rekomendasi.008
     * Test Case: Navigasi dari kartu 'Materi Paling Direkomendasikan' ke halaman detail pembelajaran.
     */
    public function test_tc_rekomendasi_008_navigasi_kartu_rekomendasi_ke_detail_materi(): void
    {
        $user = $this->makeUser();
        $material = $this->materialWithRatings('Video Strategi Wawancara HRD', [5, 5], [
            'description' => 'Pembahasan tuntas menjawab pertanyaan wawancara HRD secara terstruktur.',
        ]);

        $this->browse(function (Browser $browser) use ($user, $material) {
            foreach (['guest' => null, 'user' => $user] as $label => $actor) {
                if ($actor === null) {
                    $browser->logout();
                } else {
                    $browser->loginAs($actor);
                }

                $browser->visit('/')
                    ->scrollIntoView('@recommended-materials')
                    ->clickAndWaitForReload('[dusk="recommended-material-card"] a.btn-primary')
                    ->assertPathIs("/e-learning/{$material->id}")
                    ->assertVisible('@video-embed')
                    ->assertSeeIn('@title', $material->title)
                    ->assertSeeIn('@description', 'Pembahasan tuntas menjawab pertanyaan wawancara HRD')
                    ->assertSeeIn('@reviews', '5.0 / 5.0')
                    ->shot("Aqeel/sprint_2/TC.Rekomendasi.008-step1-{$label}");
            }
        });
    }

    /**
     * Case ID  : TC.Rekomendasi.009
     * Test Case: Ketahanan data rating lama saat opsi rating dihapus (soft-delete) oleh Super Admin.
     */
    public function test_tc_rekomendasi_009_ketahanan_rating_saat_opsi_di_soft_delete(): void
    {
        $superAdmin = $this->makeSuperAdmin();
        $admin = $this->makeAdmin();
        $course = Course::factory()->for($admin, 'admin')->create(['title' => 'Kursus Historis']);
        $material = $this->materialWithRatings('Materi Dengan Opsi Lama', [3, 5], [
            'admin_id' => $admin->id,
            'course_id' => $course->id,
        ]);

        $optionThree = RatingQuestion::activeConfig()->options->firstWhere('score', 3);

        $this->browse(function (Browser $browser) use ($superAdmin, $admin, $course, $material, $optionThree) {
            // Langkah 1: Hapus opsi skor 3 (baris index 2) di /super-admin/master-rating.
            $browser->loginAs($superAdmin)
                ->visit('/super-admin/master-rating')
                ->click('[dusk="option-row-2"] [data-remove-option]')
                ->clickAndWaitForReload('@submit-button')
                ->assertSee('Konfigurasi master rating berhasil diperbarui.')
                ->shot('Aqeel/sprint_2/TC.Rekomendasi.009-step1');

            $this->assertSoftDeleted('rating_options', ['id' => $optionThree->id]);

            // Langkah 2: Landing Page, Detail Kursus Admin, & Detail Materi Admin tetap tampil utuh tanpa HTTP 500.
            $browser->logout()
                ->visit('/')
                ->scrollIntoView('@recommended-materials')
                ->assertSeeIn('@recommended-materials', 'Materi Dengan Opsi Lama')
                ->assertSeeIn('@recommended-materials', '4.0');

            $browser->loginAs($admin)
                ->visit("/admin/courses/{$course->id}")
                ->assertSee('Materi Dengan Opsi Lama')
                ->click("@toggle-rating-detail-{$material->id}")
                ->waitUntil("document.querySelector('[dusk=\"course-material-rating-detail-{$material->id}\"]')?.classList.contains('show')", 5)
                ->assertSeeIn("@course-material-rating-detail-{$material->id}", 'Netral')
                ->assertSeeIn("@course-material-rating-detail-{$material->id}", 'Opsi lama')
                ->visit("/admin/materials/{$material->id}")
                ->assertSeeIn('@admin-material-ratings', 'Netral')
                ->assertSeeIn('@admin-material-ratings', 'Opsi lama')
                ->shot('Aqeel/sprint_2/TC.Rekomendasi.009-step2');
        });
    }

    /**
     * Case ID  : TC.Rekomendasi.010
     * Test Case: Materi mandiri tanpa kursus (course_id = null) di Landing Page &
     *            kursus/materi dengan 0 rating di panel Admin tanpa division by zero.
     */
    public function test_tc_rekomendasi_010_materi_mandiri_dan_kursus_nol_rating(): void
    {
        $admin = $this->makeAdmin();

        // Materi mandiri published tanpa kursus dengan rating skor 5.
        $this->materialWithRatings('Materi Mandiri Tanpa Kursus', [5], [
            'admin_id' => $admin->id,
            'course_id' => null,
        ]);

        // Kursus Admin berisi video dengan 0 rating.
        $emptyCourse = Course::factory()->for($admin, 'admin')->create(['title' => 'Kursus Belum Ada Rating']);
        $unratedMaterial = LearningMaterial::factory()->forCourse($emptyCourse, 1)->create([
            'admin_id' => $admin->id,
            'title' => 'Video Tanpa Penilai',
        ]);

        $this->browse(function (Browser $browser) use ($admin, $emptyCourse, $unratedMaterial) {
            // Langkah 1: Kartu materi mandiri menampilkan label fallback "Materi mandiri".
            $browser->logout()
                ->visit('/')
                ->scrollIntoView('@recommended-materials')
                ->assertSeeIn('@recommended-materials', 'Materi Mandiri Tanpa Kursus')
                ->assertSeeIn('@recommended-materials', 'Materi mandiri')
                ->shot('Aqeel/sprint_2/TC.Rekomendasi.010-step1');

            // Langkah 2: Detail kursus & materi 0 rating di Admin tampil normal tanpa division by zero.
            $browser->loginAs($admin)
                ->visit("/admin/courses/{$emptyCourse->id}")
                ->assertSeeIn('@course-rating-summary', '—')
                ->assertSeeIn('@course-rating-summary', '0')
                ->assertSeeIn("@course-material-rating-{$unratedMaterial->id}", 'Belum ada rating')
                ->visit("/admin/materials/{$unratedMaterial->id}")
                ->assertSeeIn('@admin-material-ratings', 'Belum ada rating rekomendasi dari pengguna untuk materi ini.')
                ->shot('Aqeel/sprint_2/TC.Rekomendasi.010-step2');
        });
    }

    /**
     * Case ID  : TC.Rekomendasi.011
     * Test Case: Skalabilitas & pencegahan N+1 query (O(1)) saat jumlah video & rating bertambah banyak.
     * Catatan  : Jumlah query diukur di dalam proses test (HTTP kernel + DB::enableQueryLog), lalu tampilan diperiksa
     *            di browser. Waktu muat halaman tidak diukur (dusk.md aturan 16).
     *            Lottery pembersihan sesi dimatikan selama pengukuran agar query acak `delete from sessions` tidak ikut terhitung.
     */
    public function test_tc_rekomendasi_011_pencegahan_n_plus_1_query(): void
    {
        $admin = $this->makeAdmin();
        $course = Course::factory()->for($admin, 'admin')->create(['title' => 'Kursus Skala Besar']);

        // Langkah 1: Baseline 2 video ber-rating.
        foreach (range(1, 2) as $i) {
            $this->materialWithRatings("Video Skala {$i}", [5, 4], [
                'admin_id' => $admin->id,
                'course_id' => $course->id,
                'sort_order' => $i,
            ]);
        }

        // Matikan lottery pembersihan sesi (SESSION_DRIVER=database, 2/100) hanya di proses test ini:
        // query `delete from sessions` yang muncul acak bukan N+1 dan membuat hitungan tidak stabil.
        config(['session.lottery' => [0, 100]]);

        // Warmup + hitung baseline SQL query untuk '/' dan '/admin/courses/{course}'.
        $this->get('/')->assertOk();
        $this->actingAs($admin)->get("/admin/courses/{$course->id}")->assertOk();

        DB::enableQueryLog();
        $this->get('/')->assertOk();
        $landingFew = count(DB::getQueryLog());

        DB::flushQueryLog();
        $this->actingAs($admin)->get("/admin/courses/{$course->id}")->assertOk();
        $courseFew = count(DB::getQueryLog());

        // Langkah 2: Tambah 13 video lagi (total 15 video x 5 rating) dan bandingkan jumlah query.
        foreach (range(3, 15) as $i) {
            $this->materialWithRatings("Video Skala {$i}", [5, 5, 4, 4, 3], [
                'admin_id' => $admin->id,
                'course_id' => $course->id,
                'sort_order' => $i,
            ]);
        }

        DB::flushQueryLog();
        $this->get('/')->assertOk();
        $landingMany = count(DB::getQueryLog());

        DB::flushQueryLog();
        $this->actingAs($admin)->get("/admin/courses/{$course->id}")->assertOk();
        $courseMany = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame($landingFew, $landingMany, 'Jumlah query Landing Page harus konstan O(1).');
        $this->assertSame($courseFew, $courseMany, 'Jumlah query Detail Kursus Admin harus konstan O(1).');

        // Verifikasi render browser tetap cepat & lengkap untuk kedua halaman.
        $this->browse(function (Browser $browser) use ($admin, $course) {
            $browser->logout()
                ->visit('/')
                ->scrollIntoView('@recommended-materials')
                ->assertPresent('@recommended-material-card');
            $this->assertCount(6, $this->recommendedCardTitles($browser));

            $browser->loginAs($admin)
                ->visit("/admin/courses/{$course->id}")
                ->assertSee('Video dalam Kursus (15)')
                ->assertSee('Video Skala 15')
                ->shot('Aqeel/sprint_2/TC.Rekomendasi.011-step2');
        });
    }

    /**
     * @param  list<int>  $scores
     * @param  array<string, mixed>  $attributes
     */
    private function materialWithRatings(string $title, array $scores, array $attributes = []): LearningMaterial
    {
        $question = RatingQuestion::activeConfig();
        // $attributes harus menimpa default (mis. ['is_published' => false]); operator "+" justru mempertahankan default.
        $material = LearningMaterial::factory()->create(array_merge(['title' => $title, 'is_published' => true], $attributes));

        foreach ($scores as $score) {
            /** @var RatingOption $option */
            $option = $question->options->firstWhere('score', $score);

            LearningReview::create([
                'user_id' => $this->makeUser()->id,
                'material_id' => $material->id,
                'rating' => $option->score,
                'rating_option_id' => $option->id,
            ]);
        }

        return $material;
    }

    /**
     * @return list<string>
     */
    private function recommendedCardTitles(Browser $browser): array
    {
        return $browser->script(<<<'JS'
            return Array.from(document.querySelectorAll('[dusk="recommended-material-card"] .card-title')).map((el) => el.textContent.trim());
        JS)[0];
    }
}
