<?php

namespace Tests\Browser\Oktavia\sprint_2;

use App\Enums\EventStatus;
use App\Enums\OrganizationType;
use App\Enums\RegistrationStatus;
use App\Enums\UserStatus;
use App\Models\User;
use App\Support\PlatformStats;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Concerns\BuildsSprint2Data;
use Tests\Browser\Concerns\CreatesTestUsers;
use Tests\Browser\Concerns\SendsRawRequests;
use Tests\DuskTestCase;

/**
 * PBI-37 — Dashboard Admin (TC.DashAdmin.001–006).
 */
#[Group('oktavia')]
#[Group('sprint2')]
class AdminDashboardTest extends DuskTestCase
{
    use BuildsSprint2Data, CreatesTestUsers, DatabaseMigrations, OktaviaSprint2Helpers, SendsRawRequests;

    private function hrefPath(Browser $browser, string $selector): string
    {
        return (string) parse_url((string) $browser->attribute($selector, 'href'), PHP_URL_PATH);
    }

    /**
     * Admin dengan profil lengkap (No. HP + nama organisasi) agar alert profil tidak mengganggu.
     */
    private function completeAdmin(array $attributes = []): User
    {
        return $this->makeOrganizationAdmin($attributes, ['phone' => '081234567890', 'organization_name' => 'Organisasi Lengkap'], OrganizationType::Organization);
    }

    /**
     * @return array<string, string>
     */
    private function platformTotals(Browser $browser): array
    {
        $totals = [];
        foreach (['users', 'admins', 'elearning', 'events'] as $card) {
            $totals[$card] = trim($browser->text("@stat-{$card}-total"));
        }

        return $totals;
    }

    /**
     * Case ID  : TC.DashAdmin.001
     * Test Case: Ringkasan Platform di Dashboard Admin (mode ringkas) dibandingkan dengan PlatformStats & Dashboard
     *            Super Admin.
     * Expected : (Diperbarui 23 Des 2026 atas keputusan tim) Ringkasan Platform DIHAPUS dari Dashboard Admin dan hanya
     *            tampil di Dashboard Super Admin dengan total sesuai PlatformStats. Dashboard Admin tetap tanpa rincian
     *            aktif/nonaktif, tanpa link 'Kelola Admin', dan tanpa daftar pengguna terbaru.
     * Catatan  : Berbeda dari Expected Result CSV (kartu ringkas di Dashboard Admin); CSV/PRD PBI-37 perlu diperbarui.
     */
    public function test_tc_dash_admin_001_ringkasan_platform_mode_ringkas(): void
    {
        $super = $this->makeSuperAdmin();
        $adminA = $this->completeAdmin(['name' => 'Admin A']);
        $this->makeAdmin(['status' => UserStatus::Inactive]);
        $this->makeUser();
        $this->makeUser(['status' => UserStatus::Inactive]);
        $this->materialFor($adminA);
        $this->materialFor($adminA, ['is_published' => false]);
        $this->courseFor($adminA);
        $this->eventFor($adminA, [], 2 * 1440);
        $this->eventFor($adminA, [], -2 * 1440);
        $this->eventFor($adminA, ['status' => EventStatus::Draft], 3 * 1440);

        $summary = PlatformStats::summary();
        $expected = [
            'users' => (string) $summary['users']['total'],
            'admins' => (string) $summary['admins']['total'],
            'elearning' => (string) $summary['elearning']['total'],
            'events' => (string) $summary['events']['total'],
        ];
        $this->assertSame(['users' => '2', 'admins' => '2', 'elearning' => '2', 'events' => '3'], $expected);

        $this->browse(function (Browser $adminBrowser, Browser $superBrowser) use ($adminA, $super, $expected) {
            $adminBrowser->loginAs($adminA)->visit('/admin/dashboard')
                ->assertPathIs('/admin/dashboard')
                ->assertVisible('@own-stat-courses-total')
                ->assertMissing('@platform-stats')
                ->assertDontSee('Ringkasan Platform');

            foreach (['users', 'admins', 'elearning', 'events'] as $card) {
                $adminBrowser->assertMissing("@stat-{$card}-details")->assertMissing("@stat-{$card}-link");
            }
            $adminBrowser->assertDontSee('Kelola Admin')
                ->assertDontSee('aktif · ')
                ->assertDontSee('5 Pengguna Terbaru')
                ->assertMissing('@recent-users-card')
                ->shot('Oktavia/sprint_2/TC.DashAdmin.001-step1');

            // Pembanding: Dashboard Super Admin.
            $superBrowser->loginAs($super)->visit('/super-admin/dashboard');
            $this->assertSame($expected, $this->platformTotals($superBrowser));
            $superBrowser->shot('Oktavia/sprint_2/TC.DashAdmin.001-step1-pembanding-super-admin');
        });
    }

    /**
     * Case ID  : TC.DashAdmin.002
     * Test Case: Kartu 'Konten Saya' terisolasi per admin dan daftar maks 5 'Kegiatan Saya Mendatang'.
     * Expected : Kartu hanya menghitung konten aktif milik Admin A (tanpa konten Admin B / soft-deleted) dengan tautan
     *            'Kelola ...'; tepat 5 kegiatan terdekat (kegiatan ke-6 tidak tampil) dan '2 pendaftar' (cancelled
     *            tidak dihitung).
     */
    public function test_tc_dash_admin_002_konten_saya_dan_5_kegiatan_mendatang(): void
    {
        $adminA = $this->completeAdmin(['name' => 'Admin A']);
        $adminB = $this->completeAdmin(['name' => 'Admin B']);

        $courseA = $this->courseFor($adminA, ['title' => 'Kursus Milik A']);
        $materialA1 = $this->materialFor($adminA, ['course_id' => $courseA->id, 'sort_order' => 1]);
        $this->materialFor($adminA, ['course_id' => $courseA->id, 'sort_order' => 2]);
        $this->quizFor($adminA, $materialA1);
        $this->courseFor($adminA, ['title' => 'Kursus A Terhapus'])->delete();

        $eventsA = collect();
        foreach (range(1, 6) as $i) {
            $eventsA->push($this->eventFor($adminA, ['title' => "Kegiatan A {$i}"], $i * 1440 + 120));
        }
        $first = $eventsA[0];
        $this->registerUser($this->makeUser(), $first, RegistrationStatus::Registered);
        $this->registerUser($this->makeUser(), $first, RegistrationStatus::Registered);
        $this->registerUser($this->makeUser(), $first, RegistrationStatus::Cancelled);

        $courseB = $this->courseFor($adminB);
        $materialB = $this->materialFor($adminB, ['course_id' => $courseB->id, 'sort_order' => 1]);
        $this->quizFor($adminB, $materialB);
        $eventB = $this->eventFor($adminB, ['title' => 'Kegiatan Milik B'], 60 * 3);

        $this->browse(function (Browser $browser) use ($adminA, $eventsA, $first, $eventB) {
            // Langkah 1
            $browser->loginAs($adminA)->visit('/admin/dashboard')
                ->assertSeeIn('@own-stat-courses-total', '1')
                ->assertSeeIn('@own-stat-materials-total', '2')
                ->assertSeeIn('@own-stat-quizzes-total', '1')
                ->assertSeeIn('@own-stat-events-total', '6')
                ->assertSeeIn('@own-stat-courses-link', 'Kelola Kursus')
                ->assertSeeIn('@own-stat-materials-link', 'Kelola Materi')
                ->assertSeeIn('@own-stat-quizzes-link', 'Kelola Kuis')
                ->assertSeeIn('@own-stat-events-link', 'Kelola Kegiatan')
                ->assertMissing('@create-first-course-cta');

            foreach (['courses' => '1', 'materials' => '2', 'quizzes' => '1', 'events' => '6'] as $key => $value) {
                $this->assertSame($value, trim($browser->text("@own-stat-{$key}-total")));
            }
            $this->assertSame('/admin/courses', $this->hrefPath($browser, '@own-stat-courses-link'));
            $this->assertSame('/admin/materials', $this->hrefPath($browser, '@own-stat-materials-link'));
            $this->assertSame('/admin/quizzes', $this->hrefPath($browser, '@own-stat-quizzes-link'));
            $this->assertSame('/admin/events', $this->hrefPath($browser, '@own-stat-events-link'));
            $browser->shot('Oktavia/sprint_2/TC.DashAdmin.002-step1');

            // Langkah 2
            $this->assertSame(5, $this->countElements($browser, '[dusk^="own-upcoming-event-row-"]'));
            foreach ($eventsA->take(5) as $event) {
                $browser->assertVisible('@own-upcoming-event-row-'.$event->id);
            }
            $browser->assertMissing('@own-upcoming-event-row-'.$eventsA[5]->id)
                ->assertMissing('@own-upcoming-event-row-'.$eventB->id)
                ->assertDontSee('Kegiatan Milik B')
                ->assertSeeIn('@own-upcoming-event-registrants-'.$first->id, '2 pendaftar');
            $this->assertSame('2 pendaftar', trim($browser->text('@own-upcoming-event-registrants-'.$first->id)));

            $titles = $browser->script("return Array.from(document.querySelectorAll('[dusk^=\"own-upcoming-event-row-\"] .fw-semibold')).map(e => e.textContent.trim());")[0];
            $this->assertSame(['Kegiatan A 1', 'Kegiatan A 2', 'Kegiatan A 3', 'Kegiatan A 4', 'Kegiatan A 5'], $titles);
            $browser->shot('Oktavia/sprint_2/TC.DashAdmin.002-step2');
        });
    }

    /**
     * Case ID  : TC.DashAdmin.003
     * Test Case: Alert 'Profil pengelola belum lengkap' berdasarkan No. HP & nama organisasi.
     * Expected : Alert + tombol 'Lengkapi Profil' (/admin/profil) tampil bila salah satu kosong; hilang setelah
     *            keduanya dilengkapi.
     */
    public function test_tc_dash_admin_003_alert_profil_belum_lengkap(): void
    {
        $noPhone = $this->makeOrganizationAdmin(
            ['name' => 'Admin Tanpa HP'],
            ['phone' => null, 'organization_name' => 'Organisasi Alpha'],
            OrganizationType::Organization,
        );
        $noOrg = $this->makeAdmin(['name' => 'Admin Tanpa Organisasi'], ['phone' => '081298765432', 'organization_name' => null]);
        $complete = $this->completeAdmin(['name' => 'Admin Lengkap']);

        $this->browse(function (Browser $browser) use ($noPhone, $noOrg, $complete) {
            // Langkah 1: (a) No. HP kosong, (b) nama organisasi kosong.
            foreach (['tanpa-hp' => $noPhone, 'tanpa-organisasi' => $noOrg] as $label => $admin) {
                $browser->loginAs($admin)->visit('/admin/dashboard')
                    ->assertVisible('@incomplete-profile-alert')
                    ->assertSeeIn('@incomplete-profile-alert', 'Profil pengelola belum lengkap')
                    ->assertSeeIn('@complete-profile-link', 'Lengkapi Profil');
                $this->assertSame('/admin/profil', $this->hrefPath($browser, '@complete-profile-link'));
                $browser->shot("Oktavia/sprint_2/TC.DashAdmin.003-step1-{$label}");
                $browser->logout();
            }

            // (c) keduanya terisi.
            $browser->loginAs($complete)->visit('/admin/dashboard')
                ->assertMissing('@incomplete-profile-alert')
                ->shot('Oktavia/sprint_2/TC.DashAdmin.003-step1-lengkap');
            $browser->logout();

            // Langkah 2: admin tanpa HP melengkapi profil lewat tombol 'Lengkapi Profil'.
            $browser->loginAs($noPhone)->visit('/admin/dashboard')
                ->clickAndWaitForReload('@complete-profile-link')
                ->assertPathIs('/admin/profil')
                ->type('@phone-input', '081234567890')
                ->assertInputValue('@organization-name-input', 'Organisasi Alpha');
            $this->clickCentered($browser, '@profile-submit');
            $browser->waitForText('Profil berhasil disimpan')
                ->visit('/admin/dashboard')
                ->assertMissing('@incomplete-profile-alert')
                ->assertDontSee('Profil pengelola belum lengkap')
                ->shot('Oktavia/sprint_2/TC.DashAdmin.003-step2');
        });

        $this->assertDatabaseHas('user_profiles', ['user_id' => $noPhone->id, 'phone' => '081234567890', 'organization_name' => 'Organisasi Alpha']);
    }

    /**
     * Case ID  : TC.DashAdmin.004
     * Test Case: User biasa dan Guest membuka /admin/dashboard.
     * Expected : User 403; Guest diarahkan ke /login.
     */
    public function test_tc_dash_admin_004_rbac(): void
    {
        $user = $this->makeUser();

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/admin/dashboard');
            $this->assertForbiddenPage($browser);
            $browser->assertMissing('@own-content-section')
                ->shot('Oktavia/sprint_2/TC.DashAdmin.004-step1-user');
            $browser->logout();

            $browser->visit('/admin/dashboard')->assertPathIs('/login')
                ->shot('Oktavia/sprint_2/TC.DashAdmin.004-step1-guest');
        });
    }

    /**
     * Case ID  : TC.DashAdmin.005
     * Test Case: Admin baru tanpa konten, lalu Super Admin membuka /admin/dashboard.
     * Expected : Admin baru: 4 kartu bernilai 0, CTA 'Buat kursus pertama' (/admin/courses/create), empty state
     *            kegiatan. Super Admin: HTTP 200 dan Konten Saya hanya menghitung kontennya sendiri.
     */
    public function test_tc_dash_admin_005_admin_baru_tanpa_konten_dan_super_admin(): void
    {
        $newAdmin = $this->completeAdmin(['name' => 'Admin Baru']);
        $super = $this->makeSuperAdmin();
        $this->courseFor($super, ['title' => 'Kursus Milik Super Admin']);

        $other = $this->completeAdmin(['name' => 'Admin Lain']);
        $otherCourse = $this->courseFor($other);
        $otherMaterial = $this->materialFor($other, ['course_id' => $otherCourse->id, 'sort_order' => 1]);
        $this->materialFor($other);
        $this->quizFor($other, $otherMaterial);
        $this->eventFor($other);

        $this->browse(function (Browser $browser) use ($newAdmin, $super) {
            // Langkah 1
            $browser->loginAs($newAdmin)->visit('/admin/dashboard');
            foreach (['courses', 'materials', 'quizzes', 'events'] as $key) {
                $this->assertSame('0', trim($browser->text("@own-stat-{$key}-total")));
            }
            $browser->assertVisible('@create-first-course-cta')
                ->assertSeeIn('@create-first-course-cta', 'Belum ada konten yang kamu buat')
                ->assertSeeIn('@create-first-course-button', 'Buat kursus pertama')
                ->assertVisible('@own-upcoming-events-empty')
                ->assertSeeIn('@own-upcoming-events-empty', 'Belum ada kegiatan mendatang yang kamu jadwalkan.');
            $this->assertSame('/admin/courses/create', $this->hrefPath($browser, '@create-first-course-button'));
            $browser->shot('Oktavia/sprint_2/TC.DashAdmin.005-step1');
            $browser->logout();

            // Langkah 2
            $browser->loginAs($super)->visit('/admin/dashboard')
                ->assertPathIs('/admin/dashboard')
                ->assertVisible('@own-content-section')
                ->assertMissing('@create-first-course-cta');
            $this->assertSame('1', trim($browser->text('@own-stat-courses-total')));
            $this->assertSame('0', trim($browser->text('@own-stat-materials-total')));
            $this->assertSame('0', trim($browser->text('@own-stat-quizzes-total')));
            $this->assertSame('0', trim($browser->text('@own-stat-events-total')));
            $browser->shot('Oktavia/sprint_2/TC.DashAdmin.005-step2');
        });
    }

    /**
     * Case ID  : TC.DashAdmin.006
     * Test Case: Dashboard Admin dengan 1 kegiatan vs 5 kegiatan berpendaftar banyak.
     * Expected : Daftar kegiatan dan jumlah pendaftar aktif per kegiatan tetap akurat saat data bertambah.
     * Catatan  : Jumlah query SQL konstan (O(1)) tidak bisa diukur dari browser (dusk.md aturan 16); diverifikasi Feature
     *            test Admin/DashboardTest::test_admin_dashboard_avoids_n_plus_one_queries. Di sini hanya tampilan diuji.
     */
    public function test_tc_dash_admin_006_tampilan_banyak_pendaftar(): void
    {
        $admin = $this->completeAdmin(['name' => 'Admin Ramai']);
        $participants = User::factory()->count(15)->create();

        $first = $this->eventFor($admin, ['title' => 'Kegiatan Ramai 1'], 1440 + 120);
        foreach ($participants->take(3) as $p) {
            $this->registerUser($p, $first);
        }

        $this->browse(function (Browser $browser) use ($admin, $first, $participants) {
            // Kondisi 1 kegiatan.
            $browser->loginAs($admin)->visit('/admin/dashboard');
            $this->assertSame(1, $this->countElements($browser, '[dusk^="own-upcoming-event-row-"]'));
            $this->assertSame('3 pendaftar', trim($browser->text('@own-upcoming-event-registrants-'.$first->id)));
            $browser->shot('Oktavia/sprint_2/TC.DashAdmin.006-step1-satu-kegiatan');

            // Kondisi 5 kegiatan dengan banyak pendaftar (sebagian membatalkan).
            $expected = [$first->id => 3];
            foreach (range(2, 5) as $i) {
                $event = $this->eventFor($admin, ['title' => "Kegiatan Ramai {$i}"], $i * 1440 + 120);
                $cancelled = $i - 1;
                foreach ($participants->values() as $index => $p) {
                    $this->registerUser($p, $event, $index < $cancelled ? RegistrationStatus::Cancelled : RegistrationStatus::Registered);
                }
                $expected[$event->id] = $participants->count() - $cancelled;
            }

            $browser->refresh();
            $this->assertSame(5, $this->countElements($browser, '[dusk^="own-upcoming-event-row-"]'));
            foreach ($expected as $eventId => $count) {
                $this->assertSame("{$count} pendaftar", trim($browser->text('@own-upcoming-event-registrants-'.$eventId)));
            }
            $this->assertSame('5', trim($browser->text('@own-stat-events-total')));
            $browser->shot('Oktavia/sprint_2/TC.DashAdmin.006-step1-lima-kegiatan');
        });
    }
}
