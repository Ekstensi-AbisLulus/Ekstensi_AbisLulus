<?php

namespace Tests\Browser\Fakhri\sprint_2;

use App\Enums\OrganizationType;
use App\Enums\RegistrationStatus;
use App\Models\MaterialProgress;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Concerns\BuildsSprint2Data;
use Tests\Browser\Concerns\CreatesTestUsers;
use Tests\Browser\Concerns\SendsRawRequests;
use Tests\DuskTestCase;

/**
 * PBI-39 / L2 / L3 — Profil Organisasi/Komunitas, halaman Komunitas, dan Riwayat Pengguna Terhubung
 * (TC.CommHist.001–007).
 */
#[Group('fakhri')]
#[Group('sprint2')]
class CommunityHistoryTest extends DuskTestCase
{
    use BuildsSprint2Data, CreatesTestUsers, DatabaseMigrations, FakhriSprint2Helpers, SendsRawRequests;

    /**
     * Case ID  : TC.CommHist.001
     * Test Case: Simpan profil Komunitas & Organisasi oleh Admin, dan profil Institusi oleh Super Admin.
     * Expected : Admin Komunitas tersimpan ('Profil berhasil disimpan'), tampil di /komunitas, dan nama pengunggah
     *            publik memakai nama komunitas; Admin Organisasi tersimpan tanpa join_url; Super Admin tidak melihat
     *            kartu Organisasi/Komunitas dan menyimpan field institusi.
     */
    public function test_tc_comm_hist_001_profil_komunitas_organisasi_institusi(): void
    {
        $adminA = $this->makeAdmin(['name' => 'Admin Komunitas Satu']);
        $adminB = $this->makeAdmin(['name' => 'Admin Organisasi Dua']);
        $superAdmin = $this->makeSuperAdmin();
        $course = $this->makeCourseWithMaterials(1, ['title' => 'Kursus Dari Komunitas'], $adminA);

        $this->browse(function (Browser $browser) use ($adminA, $adminB, $superAdmin, $course) {
            // Langkah 1: Admin menyimpan profil bertipe Komunitas.
            $browser->loginAs($adminA)
                ->visit('/admin/profil')
                ->assertVisible('@organization-card')
                ->assertMissing('@institution-input');
            $this->clickCentered($browser, '@organization-type-komunitas');
            $browser->type('@organization-name-input', 'Komunitas Digital Talent Bandung')
                ->type('@organization-description-input', 'Wadah belajar karier digital untuk lulusan baru di Bandung.')
                ->type('@instagram-url-input', 'https://instagram.com/digitaltalentbdg')
                ->type('@website-url-input', 'https://digitaltalent.id')
                ->type('@join-url-input', 'https://t.me/komunitas')
                ->shot('Fakhri/sprint_2/TC.CommHist.001-step1-form');
            $this->clickCentered($browser, '@profile-submit');
            $browser->waitForText('Profil berhasil disimpan')
                ->shot('Fakhri/sprint_2/TC.CommHist.001-step1');

            $this->assertDatabaseHas('user_profiles', [
                'user_id' => $adminA->id,
                'organization_type' => OrganizationType::Community->value,
                'organization_name' => 'Komunitas Digital Talent Bandung',
                'instagram_url' => 'https://instagram.com/digitaltalentbdg',
                'website_url' => 'https://digitaltalent.id',
                'join_url' => 'https://t.me/komunitas',
            ]);

            $browser->visit('/komunitas')
                ->assertSeeIn('@community-card-'.$adminA->id, 'Komunitas Digital Talent Bandung')
                ->assertAttribute('@community-card-'.$adminA->id.' [dusk="join-button"]', 'href', 'https://t.me/komunitas')
                ->shot('Fakhri/sprint_2/TC.CommHist.001-step1-komunitas')
                ->visit('/e-learning')
                ->assertSeeIn('@course-card [dusk="course-uploader"]', 'Komunitas Digital Talent Bandung')
                ->assertDontSeeIn('@course-card [dusk="course-uploader"]', 'Admin Komunitas Satu')
                ->shot('Fakhri/sprint_2/TC.CommHist.001-step1-nama-pengunggah');
            $this->assertNotNull($course);

            // Langkah 2: Admin lain bertipe Organisasi tanpa join_url.
            $browser->loginAs($adminB)->visit('/admin/profil');
            $this->clickCentered($browser, '@organization-type-organisasi');
            $browser->type('@organization-name-input', 'Organisasi Mahasiswa Karier')
                ->clear('@join-url-input');
            $this->clickCentered($browser, '@profile-submit');
            $browser->waitForText('Profil berhasil disimpan')
                ->shot('Fakhri/sprint_2/TC.CommHist.001-step2-organisasi');

            $this->assertDatabaseHas('user_profiles', [
                'user_id' => $adminB->id,
                'organization_type' => OrganizationType::Organization->value,
                'organization_name' => 'Organisasi Mahasiswa Karier',
                'join_url' => null,
            ]);
            $browser->visit('/komunitas')
                ->assertMissing('@community-card-'.$adminB->id)
                ->assertDontSee('Organisasi Mahasiswa Karier');

            // Super Admin: tanpa kartu Organisasi/Komunitas, memakai field institusi.
            $browser->loginAs($superAdmin)
                ->visit('/admin/profil')
                ->assertMissing('@organization-card')
                ->assertVisible('@institution-input')
                ->type('@institution-input', 'Telkom University');
            $this->clickCentered($browser, '@profile-submit');
            $browser->waitForText('Profil berhasil disimpan')
                ->assertInputValue('@institution-input', 'Telkom University')
                ->shot('Fakhri/sprint_2/TC.CommHist.001-step2-superadmin');

            $this->assertDatabaseHas('user_profiles', [
                'user_id' => $superAdmin->id,
                'institution' => 'Telkom University',
                'organization_type' => null,
            ]);
        });
    }

    /**
     * Case ID  : TC.CommHist.002
     * Test Case: Halaman publik /komunitas (pencarian, paginasi 9, kartu) dan detail /komunitas/{user}.
     * Expected : Hanya admin aktif bertipe komunitas tampil; halaman 1 memuat 9 kartu lengkap (deskripsi, sosmed,
     *            jumlah materi & kegiatan, tombol 'Gabung Komunitas' ke join_url); detail menampilkan profil, kursus
     *            published, dan kegiatan upcoming.
     */
    public function test_tc_comm_hist_002_daftar_dan_detail_komunitas(): void
    {
        $communities = collect(range(1, 10))->map(function (int $i) {
            $number = str_pad((string) $i, 2, '0', STR_PAD_LEFT);
            $admin = $this->makeOrganizationAdmin(['name' => 'Pengelola '.$number], [
                'organization_name' => 'Komunitas Alpha '.$number,
                'organization_description' => 'Deskripsi komunitas Alpha '.$number.'.',
                'join_url' => 'https://t.me/alpha'.$number,
            ]);
            $this->makeCourseWithMaterials(1, ['title' => 'Kursus Alpha '.$number], $admin);
            $this->makeEvent(['title' => 'Kegiatan Alpha '.$number], 1440, 120, $admin);

            return $admin;
        });
        $organization = $this->makeOrganizationAdmin([], ['organization_name' => 'Organisasi Beta'], OrganizationType::Organization);
        $inactive = $this->makeOrganizationAdmin([], ['organization_name' => 'Komunitas Nonaktif Gamma'], OrganizationType::Community, false);
        $target = $communities[6];

        $this->browse(function (Browser $browser) use ($organization, $inactive, $target) {
            // Langkah 1: daftar, paginasi 9, kartu lengkap.
            $browser->visit('/komunitas')
                ->assertMissing('@community-card-'.$organization->id)
                ->assertMissing('@community-card-'.$inactive->id)
                ->assertDontSee('Organisasi Beta')
                ->assertDontSee('Komunitas Nonaktif Gamma');
            $this->assertSame(9, $this->countElements($browser, '[dusk^="community-card-"]'), 'Halaman 1 memuat maksimal 9 kartu.');
            $browser->shot('Fakhri/sprint_2/TC.CommHist.002-step1-halaman1');

            $this->clickVisibleAndWaitForReload($browser, '.pagination a[href*="page=2"]');
            $browser->assertQueryStringHas('page', '2');
            $this->assertSame(1, $this->countElements($browser, '[dusk^="community-card-"]'), 'Halaman 2 memuat 1 kartu sisa.');
            $browser->shot('Fakhri/sprint_2/TC.CommHist.002-step1-halaman2');

            $card = '@community-card-'.$target->id;
            $browser->type('@community-search-input', 'Alpha 07')
                ->clickAndWaitForReload('@community-search-submit')
                ->assertQueryStringHas('q', 'Alpha 07')
                ->assertSeeIn($card, 'Komunitas Alpha 07')
                ->assertSeeIn($card, 'Deskripsi komunitas Alpha 07.')
                ->assertSeeIn($card.' [dusk="community-stats"]', '1 materi')
                ->assertSeeIn($card.' [dusk="community-stats"]', '1 kegiatan')
                ->assertPresent($card.' [dusk="community-socials"] [dusk="social-instagram"]')
                ->assertSeeIn($card.' [dusk="join-button"]', 'Gabung Komunitas')
                ->assertAttribute($card.' [dusk="join-button"]', 'href', 'https://t.me/alpha07')
                ->assertAttribute($card.' [dusk="join-button"]', 'target', '_blank');
            $this->assertSame(1, $this->countElements($browser, '[dusk^="community-card-"]'));
            $browser->shot('Fakhri/sprint_2/TC.CommHist.002-step1-cari');

            // Pencarian berdasarkan nama admin (pengelola).
            $browser->visit('/komunitas?q='.urlencode('Pengelola 07'))
                ->assertVisible($card);
            $this->assertSame(1, $this->countElements($browser, '[dusk^="community-card-"]'));

            // Langkah 2: detail komunitas.
            $browser->visit('/komunitas?q='.urlencode('Alpha 07'));
            $this->clickCentered($browser, $card.' [dusk="detail-button"]');
            $browser->waitForLocation('/komunitas/'.$target->id)
                ->assertSeeIn('@community-name', 'Komunitas Alpha 07')
                ->assertSeeIn('@community-profile', 'Deskripsi komunitas Alpha 07.')
                ->assertSeeIn('@community-courses', 'Kursus Alpha 07')
                ->assertDontSeeIn('@community-courses', 'Kursus Alpha 01')
                ->assertSeeIn('@community-events', 'Kegiatan Alpha 07')
                ->assertDontSeeIn('@community-events', 'Kegiatan Alpha 01')
                ->shot('Fakhri/sprint_2/TC.CommHist.002-step2');
        });
    }

    /**
     * Case ID  : TC.CommHist.003
     * Test Case: Riwayat E-Learning & Kegiatan pengguna: ringkasan 4 angka, grup per kursus, pencarian, 5 status kehadiran.
     * Expected : Ringkasan (2 materi selesai, 1 kuis, rata-rata 62,5, 1 kegiatan hadir penuh); riwayat dikelompokkan per
     *            kursus dengan progres & nilai kuis terakhir; pencarian materi/kursus/kuis/kegiatan akurat; kelima badge
     *            kehadiran tampil sesuai data registrasi.
     */
    public function test_tc_comm_hist_003_riwayat_ringkasan_dan_5_status_kehadiran(): void
    {
        $admin = $this->makeAdmin();
        $courseA = $this->makeCourseWithMaterials(2, ['title' => 'Kursus Persiapan Karier'], $admin);
        [$m1, $m2] = $courseA->materials->sortBy('sort_order')->values()->all();
        $m1->update(['title' => 'Video Menulis CV']);
        $m2->update(['title' => 'Video Personal Branding']);
        $courseB = $this->makeCourseWithMaterials(1, ['title' => 'Kursus Wawancara Kerja'], $admin);
        $m3 = $courseB->materials->first();
        $m3->update(['title' => 'Video Simulasi Wawancara']);

        $user = $this->makeLearner();
        $p1 = $this->completeVideo($user, $m1);
        $p2 = MaterialProgress::factory()->create([
            'user_id' => $user->id, 'material_id' => $m2->id,
            'max_watched_seconds' => 300, 'duration_seconds' => 600, 'last_seen_at' => now()->subHour(),
        ]);
        $p3 = $this->completeVideo($user, $m3);
        $quiz = $this->makeQuizWithQuestions(4, 3, ['title' => 'Kuis Struktur CV'], $m1);
        $this->makeAttempt($user, $quiz, 2, now()->subDays(2));   // 50
        $this->makeAttempt($user, $quiz, 3, now()->subDay());     // 75 (terakhir)
        $this->rateMaterial($user, $m1);
        $this->rateMaterial($user, $m3);

        $past = fn (string $title) => $this->makeEvent(['title' => $title], -2880, 120, $admin);
        $future = fn (string $title) => $this->makeEvent(['title' => $title], 2880, 120, $admin);
        $rows = [
            'Hadir penuh' => $this->registerUser($user, $past('Webinar Hadir Penuh'), RegistrationStatus::Registered, ['checked_in_at' => now()->subDays(2), 'checked_out_at' => now()->subDays(2)->addHour()]),
            'Tidak lengkap' => $this->registerUser($user, $past('Webinar Tidak Lengkap'), RegistrationStatus::Registered, ['checked_in_at' => now()->subDays(2)]),
            'Tidak hadir' => $this->registerUser($user, $past('Webinar Tidak Hadir'), RegistrationStatus::Absent),
            'Dibatalkan' => $this->registerUser($user, $future('Webinar Dibatalkan'), RegistrationStatus::Cancelled),
            'Belum berlangsung' => $this->registerUser($user, $future('Webinar Mendatang'), RegistrationStatus::Registered),
        ];

        $this->browse(function (Browser $browser) use ($user, $courseA, $courseB, $p1, $p2, $p3, $rows) {
            // Langkah 1: ringkasan & riwayat E-Learning.
            $browser->loginAs($user)
                ->visit('/profil/riwayat/e-learning')
                ->assertSeeIn('@summary-materials-completed', '2')
                ->assertSeeIn('@summary-quizzes-done', '1')
                ->assertSeeIn('@summary-average-score', '62,5')
                ->assertSeeIn('@summary-events-attended', '1')
                ->assertSeeIn('@course-group-'.$courseA->id, 'Kursus Persiapan Karier')
                ->assertSeeIn('@course-group-'.$courseA->id, '2 materi')
                ->assertSeeIn('@course-group-'.$courseB->id, 'Kursus Wawancara Kerja')
                ->assertSeeIn('@progress-row-'.$p1->id.' [dusk="progress-percent"]', '100%')
                ->assertSeeIn('@progress-row-'.$p1->id.' [dusk="score-badge"]', '75')
                ->assertSeeIn('@progress-row-'.$p1->id, 'Kuis Struktur CV')
                ->assertSeeIn('@progress-row-'.$p2->id.' [dusk="progress-percent"]', '50%')
                ->assertSeeIn('@progress-row-'.$p2->id.' [dusk="quiz-not-done"]', 'Belum dikerjakan')
                ->assertPresent('@course-group-'.$courseA->id.' [dusk="progress-row-'.$p1->id.'"]')
                ->assertPresent('@course-group-'.$courseA->id.' [dusk="progress-row-'.$p2->id.'"]')
                ->assertPresent('@course-group-'.$courseB->id.' [dusk="progress-row-'.$p3->id.'"]')
                ->shot('Fakhri/sprint_2/TC.CommHist.003-step1');

            // Pencarian: judul materi, judul kursus, judul kuis.
            $searches = [
                'Personal Branding' => [$p2],
                'Wawancara Kerja' => [$p3],
                'Struktur CV' => [$p1],
            ];
            foreach ($searches as $keyword => $expected) {
                $browser->visit('/profil/riwayat/e-learning?q='.urlencode($keyword));
                $this->assertSame(count($expected), $this->countElements($browser, '[dusk^="progress-row-"]'), "Pencarian '{$keyword}'.");
                foreach ($expected as $progress) {
                    $browser->assertPresent('@progress-row-'.$progress->id);
                }
            }
            $browser->shot('Fakhri/sprint_2/TC.CommHist.003-step1-cari');

            // Langkah 2: riwayat kegiatan & 5 status kehadiran.
            $browser->visit('/profil/riwayat/kegiatan');
            foreach ($rows as $label => $registration) {
                $browser->assertSeeIn('@registration-row-'.$registration->id.' [dusk="attendance-status"]', $label);
            }
            $browser->assertPresent('@registration-row-'.$rows['Belum berlangsung']->id.' [dusk="meeting-link"]')
                ->assertPresent('@registration-row-'.$rows['Dibatalkan']->id.' [dusk="no-meeting-link"]')
                ->shot('Fakhri/sprint_2/TC.CommHist.003-step2');

            $browser->type('@history-search-input', 'Tidak Lengkap')
                ->clickAndWaitForReload('@history-search-submit')
                ->assertPresent('@registration-row-'.$rows['Tidak lengkap']->id);
            $this->assertSame(1, $this->countElements($browser, '[dusk^="registration-row-"]'));
            $browser->shot('Fakhri/sprint_2/TC.CommHist.003-step2-cari');
        });
    }

    /**
     * Case ID  : TC.CommHist.004
     * Test Case: Validasi profil Komunitas (join_url wajib, nama > 150 karakter, URL non-http(s)).
     * Expected : Tiga pesan validasi tampil dan profil di database tidak berubah.
     * Catatan  : Atribut maxlength (150) pada input nama dihapus lewat script agar 151 karakter bisa dikirim.
     */
    public function test_tc_comm_hist_004_validasi_profil_komunitas(): void
    {
        $admin = $this->makeOrganizationAdmin([], [
            'organization_name' => 'Organisasi Awal',
            'website_url' => 'https://awal.test',
            'join_url' => null,
        ], OrganizationType::Organization);

        $this->browse(function (Browser $browser) use ($admin) {
            $browser->loginAs($admin)
                ->visit('/admin/profil')
                ->disableHtmlValidation()
                ->script("document.querySelector('[dusk=\"organization-name-input\"]').removeAttribute('maxlength');");
            $this->clickCentered($browser, '@organization-type-komunitas');
            $browser->clear('@join-url-input')
                ->type('@organization-name-input', str_repeat('N', 151))
                ->type('@website-url-input', 'ftp://invalid.test');
            $this->clickCentered($browser, '@profile-submit');
            $browser->waitForText('Link gabung wajib diisi untuk komunitas.')
                ->assertSee('Nama organisasi/komunitas maksimal 150 karakter.')
                ->assertSee('Link website harus berupa URL yang valid (diawali http:// atau https://).')
                ->assertDontSee('Profil berhasil disimpan')
                ->shot('Fakhri/sprint_2/TC.CommHist.004-step1');
        });

        $this->assertDatabaseHas('user_profiles', [
            'user_id' => $admin->id,
            'organization_type' => OrganizationType::Organization->value,
            'organization_name' => 'Organisasi Awal',
            'website_url' => 'https://awal.test',
            'join_url' => null,
        ]);
    }

    /**
     * Case ID  : TC.CommHist.005
     * Test Case: /komunitas/{id} untuk User biasa, Super Admin, Admin Organisasi, dan Admin Komunitas nonaktif.
     * Expected : Keempatnya 404; komunitas aktif tetap bisa dibuka (kontrol).
     */
    public function test_tc_comm_hist_005_detail_404_non_komunitas(): void
    {
        $accounts = [
            'user' => $this->makeLearner(['name' => 'Pengguna Biasa Delta']),
            'superadmin' => $this->makeSuperAdmin(['name' => 'Super Admin Epsilon']),
            'organisasi' => $this->makeOrganizationAdmin(['name' => 'Admin Org Zeta'], ['organization_name' => 'Organisasi Zeta'], OrganizationType::Organization),
            'nonaktif' => $this->makeOrganizationAdmin(['name' => 'Admin Nonaktif Eta'], ['organization_name' => 'Komunitas Nonaktif Eta'], OrganizationType::Community, false),
        ];
        $active = $this->makeOrganizationAdmin([], ['organization_name' => 'Komunitas Aktif Theta']);

        $this->browse(function (Browser $browser) use ($accounts, $active) {
            foreach ($accounts as $key => $account) {
                $browser->visit('/komunitas/'.$account->id)
                    ->assertSee('404')
                    ->assertDontSee($account->name)
                    ->shot('Fakhri/sprint_2/TC.CommHist.005-step1-'.$key);
            }

            $browser->visit('/komunitas/'.$active->id)
                ->assertSeeIn('@community-name', 'Komunitas Aktif Theta')
                ->shot('Fakhri/sprint_2/TC.CommHist.005-step1-kontrol');
        });
    }

    /**
     * Case ID  : TC.CommHist.006
     * Test Case: Isolasi riwayat antar-pengguna dan RBAC halaman riwayat.
     * Expected : User A hanya melihat data miliknya (bukan milik User B); Admin & Super Admin 403; Guest ke /login.
     */
    public function test_tc_comm_hist_006_isolasi_dan_rbac_riwayat(): void
    {
        $admin = $this->makeAdmin();
        $materialA = $this->makeMaterial($admin, 'Materi Milik User A');
        $materialB = $this->makeMaterial($admin, 'Materi Milik User B');
        $eventA = $this->makeEvent(['title' => 'Kegiatan User A'], 2880, 120, $admin);
        $eventB = $this->makeEvent(['title' => 'Kegiatan User B'], -2880, 120, $admin);

        $userA = $this->makeLearner(['name' => 'Pengguna A']);
        $userB = $this->makeLearner(['name' => 'Pengguna B']);
        $progressA = $this->completeVideo($userA, $materialA);
        $progressB = $this->completeVideo($userB, $materialB);
        $this->rateMaterial($userB, $materialB);
        $registrationA = $this->registerUser($userA, $eventA);
        $registrationB = $this->registerUser($userB, $eventB, RegistrationStatus::Attended);

        $this->browse(function (Browser $browser) use ($admin, $userA, $progressA, $progressB, $registrationA, $registrationB) {
            // Langkah 1: User A.
            $browser->loginAs($userA)
                ->visit('/profil/riwayat/e-learning')
                ->assertPresent('@progress-row-'.$progressA->id)
                ->assertMissing('@progress-row-'.$progressB->id)
                ->assertSee('Materi Milik User A')
                ->assertDontSee('Materi Milik User B')
                ->assertSeeIn('@summary-materials-completed', '1')
                ->assertSeeIn('@summary-events-attended', '0')
                ->shot('Fakhri/sprint_2/TC.CommHist.006-step1-elearning')
                ->visit('/profil/riwayat/kegiatan')
                ->assertPresent('@registration-row-'.$registrationA->id)
                ->assertMissing('@registration-row-'.$registrationB->id)
                ->assertDontSee('Kegiatan User B')
                ->shot('Fakhri/sprint_2/TC.CommHist.006-step1-kegiatan');

            // Langkah 2: Admin, Super Admin, Guest.
            foreach (['admin' => $admin, 'superadmin' => $this->makeSuperAdmin()] as $key => $account) {
                $browser->loginAs($account);
                foreach (['e-learning', 'kegiatan'] as $page) {
                    $browser->visit('/profil/riwayat/'.$page)
                        ->assertSee('403')
                        ->assertDontSee('Materi Milik User A')
                        ->shot('Fakhri/sprint_2/TC.CommHist.006-step2-'.$key.'-'.$page);
                }
            }

            $browser->logout();
            foreach (['e-learning', 'kegiatan'] as $page) {
                $browser->visit('/profil/riwayat/'.$page)->assertPathIs('/login');
            }
            $browser->shot('Fakhri/sprint_2/TC.CommHist.006-step2-guest');
        });
    }

    /**
     * Case ID  : TC.CommHist.007
     * Test Case: Riwayat dengan materi, kursus, kuis, dan kegiatan yang sudah di-soft-delete; pencarian '%'; anti N+1.
     * Expected : Konten terhapus tetap tampil & terhitung di ringkasan dengan badge 'Konten sudah dihapus', tanpa tautan
     *            rusak maupun link meeting; '?q=%25' hanya cocok dengan judul yang mengandung '%' literal.
     * Catatan  : Status Sebagian — kestabilan jumlah query SQL (2 → 10 item) tidak diukur di Dusk (aturan 16);
     *            terverifikasi di ProfileHistoryLinkedTest::test_history_pages_have_no_n_plus_one_queries.
     */
    public function test_tc_comm_hist_007_konten_terhapus_dan_wildcard(): void
    {
        $admin = $this->makeAdmin();
        $course = $this->makeCourseWithMaterials(1, ['title' => 'Kursus Yang Dihapus'], $admin);
        $material = $course->materials->first();
        $material->update(['title' => 'Materi Yang Dihapus']);
        $quiz = $this->makeQuizWithQuestions(4, 3, ['title' => 'Kuis Yang Dihapus'], $material);
        $event = $this->makeEvent(['title' => 'Kegiatan Yang Dihapus', 'meeting_url' => 'https://zoom.us/j/98765432100'], 2880, 120, $admin);
        $percentMaterial = $this->makeMaterial($admin, 'Peluang Kerja Naik 100% Untuk Lulusan');

        $user = $this->makeLearner();
        $progress = $this->completeVideo($user, $material);
        $percentProgress = MaterialProgress::factory()->create([
            'user_id' => $user->id, 'material_id' => $percentMaterial->id,
            'max_watched_seconds' => 60, 'duration_seconds' => 600,
        ]);
        $this->makeAttempt($user, $quiz, 2); // 50
        $registration = $this->registerUser($user, $event);

        $quiz->delete();
        $material->delete();
        $course->delete();
        $event->delete();
        $this->assertSoftDeleted('quizzes', ['id' => $quiz->id]);
        $this->assertSoftDeleted('learning_materials', ['id' => $material->id]);
        $this->assertSoftDeleted('courses', ['id' => $course->id]);
        $this->assertSoftDeleted('career_events', ['id' => $event->id]);

        $this->browse(function (Browser $browser) use ($user, $course, $material, $event, $progress, $percentProgress, $registration) {
            // Langkah 1: riwayat E-Learning dengan konten terhapus.
            $row = '@progress-row-'.$progress->id;
            $browser->loginAs($user)
                ->visit('/profil/riwayat/e-learning')
                ->assertSeeIn('@summary-materials-completed', '1')
                ->assertSeeIn('@summary-quizzes-done', '1')
                ->assertSeeIn('@summary-average-score', '50')
                ->assertSeeIn('@course-group-'.$course->id, 'Kursus Yang Dihapus')
                ->assertSeeIn('@course-group-'.$course->id.' h2 [dusk="deleted-badge"]', 'Konten sudah dihapus')
                ->assertSeeIn($row, 'Materi Yang Dihapus')
                ->assertSeeIn($row, 'Kuis Yang Dihapus')
                ->assertSeeIn($row.' [dusk="score-badge"]', '50')
                ->assertPresent($row.' [dusk="no-continue"]')
                ->assertMissing($row.' [dusk="continue-button"]');
            $this->assertSame(2, $this->countElements($browser, '[dusk="progress-row-'.$progress->id.'"] [dusk="deleted-badge"]'), 'Badge pada materi dan kuis terhapus.');
            $this->assertSame(0, $this->countLinksEndingWith($browser, '/e-learning/'.$material->id), 'Tanpa tautan ke materi terhapus.');
            $this->assertSame(0, $this->countLinksEndingWith($browser, '/e-learning/kursus/'.$course->slug), 'Tanpa tautan ke kursus terhapus.');
            $browser->shot('Fakhri/sprint_2/TC.CommHist.007-step1-elearning');

            // Pencarian wildcard '%' di-escape literal.
            $browser->visit('/profil/riwayat/e-learning?q=%25')
                ->assertPresent('@progress-row-'.$percentProgress->id)
                ->assertMissing($row);
            $this->assertSame(1, $this->countElements($browser, '[dusk^="progress-row-"]'));
            $browser->shot('Fakhri/sprint_2/TC.CommHist.007-step1-wildcard');

            // Riwayat kegiatan dengan kegiatan terhapus.
            $eventRow = '@registration-row-'.$registration->id;
            $browser->visit('/profil/riwayat/kegiatan')
                ->assertSeeIn($eventRow, 'Kegiatan Yang Dihapus')
                ->assertSeeIn($eventRow.' [dusk="deleted-badge"]', 'Konten sudah dihapus')
                ->assertMissing($eventRow.' [dusk="event-title-link"]')
                ->assertMissing($eventRow.' [dusk="meeting-link"]')
                ->assertPresent($eventRow.' [dusk="no-meeting-link"]')
                ->assertSourceMissing('https://zoom.us/j/98765432100');
            $this->assertSame(0, $this->countLinksEndingWith($browser, '/kegiatan/'.$event->id));
            $browser->shot('Fakhri/sprint_2/TC.CommHist.007-step1-kegiatan');

            $browser->visit('/profil/riwayat/kegiatan?q=%25')
                ->assertMissing($eventRow)
                ->assertPresent('@history-empty')
                ->shot('Fakhri/sprint_2/TC.CommHist.007-step1-kegiatan-wildcard');
        });
    }
}
