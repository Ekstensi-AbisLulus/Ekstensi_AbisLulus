<?php

namespace Tests\Browser\Oktavia\sprint_2;

use App\Enums\EventPlatform;
use App\Enums\EventStatus;
use App\Enums\UserStatus;
use App\Models\CareerEvent;
use App\Models\Course;
use App\Models\LearningMaterial;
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
 * PBI-38 — Dashboard Super Admin (TC.DashSuperAdmin.001–005).
 */
#[Group('oktavia')]
#[Group('sprint2')]
class SuperAdminDashboardTest extends DuskTestCase
{
    use BuildsSprint2Data, CreatesTestUsers, DatabaseMigrations, OktaviaSprint2Helpers, SendsRawRequests;

    /**
     * Hitungan dari database di dalam test (tanpa PlatformStats) sebagai pembanding angka kartu.
     *
     * @return array<string, int>
     */
    private function databaseCounts(): array
    {
        $now = now();

        return [
            'users' => User::where('role', 'user')->count(),
            'users_active' => User::where('role', 'user')->where('status', UserStatus::Active)->count(),
            'users_inactive' => User::where('role', 'user')->where('status', UserStatus::Inactive)->count(),
            'admins' => User::where('role', 'admin')->count(),
            'admins_active' => User::where('role', 'admin')->where('status', UserStatus::Active)->count(),
            'admins_inactive' => User::where('role', 'admin')->where('status', UserStatus::Inactive)->count(),
            'materials' => LearningMaterial::count(),
            'materials_published' => LearningMaterial::where('is_published', true)->count(),
            'materials_draft' => LearningMaterial::where('is_published', false)->count(),
            'courses' => Course::count(),
            'events' => CareerEvent::count(),
            'events_upcoming' => CareerEvent::where('status', EventStatus::Published)->where('start_at', '>', $now)->count(),
            'events_completed' => CareerEvent::where('end_at', '<', $now)
                ->whereNotIn('status', [EventStatus::Cancelled, EventStatus::Draft])->count(),
        ];
    }

    private function assertCards(Browser $browser, array $c): void
    {
        $browser->assertSeeIn('@stat-users-total', (string) $c['users'])
            ->assertSeeIn('@stat-users-details', "{$c['users_active']} aktif · {$c['users_inactive']} nonaktif")
            ->assertSeeIn('@stat-admins-total', (string) $c['admins'])
            ->assertSeeIn('@stat-admins-details', "{$c['admins_active']} aktif · {$c['admins_inactive']} nonaktif")
            ->assertSeeIn('@stat-elearning-total', (string) $c['materials'])
            ->assertSeeIn('@stat-elearning-details', "{$c['materials_published']} dipublikasikan · {$c['materials_draft']} draf · {$c['courses']} kursus")
            ->assertSeeIn('@stat-events-total', (string) $c['events'])
            ->assertSeeIn('@stat-events-details', "{$c['events_upcoming']} mendatang · {$c['events_completed']} selesai");

        foreach (['users' => 'users', 'admins' => 'admins', 'elearning' => 'materials', 'events' => 'events'] as $card => $key) {
            $this->assertSame((string) $c[$key], trim($browser->text("@stat-{$card}-total")), "Total kartu {$card}");
        }
    }

    private function hrefPath(Browser $browser, string $selector): string
    {
        return (string) parse_url((string) $browser->attribute($selector, 'href'), PHP_URL_PATH);
    }

    /**
     * Case ID  : TC.DashSuperAdmin.001
     * Test Case: Akurasi 4 kartu statistik pada data campuran.
     * Expected : Pengguna 3 (2 aktif · 1 nonaktif), Admin 2 (1 aktif · 1 nonaktif + 'Kelola Admin'), E-Learning 3
     *            (2 dipublikasikan · 1 draf · 2 kursus + 'Kelola E-Learning'), Kegiatan 4 (1 mendatang · 1 selesai +
     *            'Kelola Kegiatan'); angka sama dengan hitungan database.
     */
    public function test_tc_dash_super_admin_001_akurasi_4_kartu_data_campuran(): void
    {
        $super = $this->makeSuperAdmin();
        $this->makeUser();
        $this->makeUser();
        $this->makeUser(['status' => UserStatus::Inactive]);
        $admin = $this->makeAdmin();
        $this->makeAdmin(['status' => UserStatus::Inactive]);

        $this->materialFor($admin);
        $this->materialFor($admin);
        $this->materialFor($admin, ['is_published' => false]);
        $this->courseFor($admin);
        $this->courseFor($admin);

        $this->eventFor($admin, ['title' => 'Webinar Mendatang'], 2 * 1440);
        $this->eventFor($admin, ['title' => 'Webinar Selesai'], -2 * 1440);
        $this->eventFor($admin, ['title' => 'Webinar Batal', 'status' => EventStatus::Cancelled], -3 * 1440);
        $this->eventFor($admin, ['title' => 'Webinar Draf', 'status' => EventStatus::Draft], 4 * 1440);

        $counts = $this->databaseCounts();
        $this->assertSame([3, 2, 1, 2, 1, 1, 3, 2, 1, 2, 4, 1, 1], array_values($counts));

        $this->browse(function (Browser $browser) use ($super, $counts) {
            $browser->loginAs($super)->visit('/super-admin/dashboard')
                ->assertVisible('@platform-stats');
            $this->assertCards($browser, $counts);

            $browser->assertSeeIn('@stat-admins-link', 'Kelola Admin')
                ->assertSeeIn('@stat-elearning-link', 'Kelola E-Learning')
                ->assertSeeIn('@stat-events-link', 'Kelola Kegiatan')
                ->assertMissing('@stat-users-link');
            $this->assertSame('/super-admin/admins', $this->hrefPath($browser, '@stat-admins-link'));
            $this->assertSame('/admin/materials', $this->hrefPath($browser, '@stat-elearning-link'));
            $this->assertSame('/admin/events', $this->hrefPath($browser, '@stat-events-link'));
            $browser->shot('Oktavia/sprint_2/TC.DashSuperAdmin.001-step1');

            // Tautan kartu benar-benar membuka halaman kelola.
            $this->clickCentered($browser, '@stat-admins-link');
            $browser->waitForLocation('/super-admin/admins')->assertSee('Daftar Akun Admin');
        });

        $summary = PlatformStats::summary();
        $this->assertSame(3, $summary['users']['total']);
        $this->assertSame(2, $summary['admins']['total']);
    }

    /**
     * Case ID  : TC.DashSuperAdmin.002
     * Test Case: Daftar '5 Pengguna Terbaru' dan '5 Kegiatan Mendatang Terdekat' dari 7 data masing-masing.
     * Expected : Tepat 5 pengguna terbaru (created_at DESC) dan tepat 5 kegiatan published terdekat (start_at ASC)
     *            lengkap dengan jadwal, platform, tombol 'Detail' ke /admin/events/{id}, dan 'Lihat Semua'.
     */
    public function test_tc_dash_super_admin_002_lima_pengguna_terbaru_dan_kegiatan_terdekat(): void
    {
        $super = $this->makeSuperAdmin(['name' => 'Super Dashboard']);
        $admin = $this->makeAdmin(['name' => 'Admin Bukan Pengguna', 'created_at' => now()]);

        foreach (range(1, 7) as $i) {
            $this->makeUser(['name' => "Pengguna Baru {$i}", 'created_at' => now()->subDays(10 - $i)]);
        }

        $events = collect();
        foreach (range(1, 7) as $i) {
            $events->push($this->eventFor($admin, [
                'title' => "Kegiatan Terdekat {$i}",
                'platform' => EventPlatform::Zoom,
            ], $i * 1440 + 60));
        }
        // Kegiatan draf yang lebih dekat tidak boleh tampil.
        $this->eventFor($admin, ['title' => 'Kegiatan Draf Dekat', 'status' => EventStatus::Draft], 60);

        $this->browse(function (Browser $browser) use ($super, $events) {
            $browser->loginAs($super)->visit('/super-admin/dashboard');

            $names = $browser->script("return Array.from(document.querySelectorAll('[dusk=\"recent-users-list\"] .list-group-item .fw-medium')).map(e => e.textContent.trim());")[0];
            $this->assertSame(['Pengguna Baru 7', 'Pengguna Baru 6', 'Pengguna Baru 5', 'Pengguna Baru 4', 'Pengguna Baru 3'], $names);
            $browser->assertDontSeeIn('@recent-users-card', 'Admin Bukan Pengguna')
                ->assertDontSeeIn('@recent-users-card', 'Super Dashboard')
                ->assertDontSeeIn('@recent-users-card', 'Pengguna Baru 2');

            $this->assertSame(5, $this->countElements($browser, '[dusk="upcoming-events-list"] .list-group-item'));
            $titles = $browser->script("return Array.from(document.querySelectorAll('[dusk=\"upcoming-events-list\"] .list-group-item .fw-medium')).map(e => e.textContent.trim());")[0];
            $this->assertSame(['Kegiatan Terdekat 1', 'Kegiatan Terdekat 2', 'Kegiatan Terdekat 3', 'Kegiatan Terdekat 4', 'Kegiatan Terdekat 5'], $titles);

            foreach ($events->take(5) as $event) {
                $browser->assertSeeIn('@upcoming-events-list', $event->start_at->format('d M Y, H:i'))
                    ->assertSeeIn('@upcoming-event-'.$event->id, 'Detail');
                $this->assertSame('/admin/events/'.$event->id, $this->hrefPath($browser, '@upcoming-event-'.$event->id));
            }
            $browser->assertSeeIn('@upcoming-events-list', 'Zoom')
                ->assertMissing('@upcoming-event-'.$events[5]->id)
                ->assertDontSeeIn('@upcoming-events-card', 'Kegiatan Draf Dekat')
                ->assertSeeIn('@upcoming-events-all-link', 'Lihat Semua');
            $this->assertSame('/admin/events', $this->hrefPath($browser, '@upcoming-events-all-link'));
            $browser->shot('Oktavia/sprint_2/TC.DashSuperAdmin.002-step1');

            $this->clickCentered($browser, '@upcoming-event-'.$events[0]->id);
            $browser->waitForLocation('/admin/events/'.$events[0]->id)->assertSee('Kegiatan Terdekat 1');
        });
    }

    /**
     * Case ID  : TC.DashSuperAdmin.003
     * Test Case: Dashboard saat hanya ada 1 akun Super Admin tanpa data lain.
     * Expected : HTTP 200 bersih; keempat kartu bernilai 0 dan kedua daftar menampilkan empty state.
     */
    public function test_tc_dash_super_admin_003_nilai_nol_dan_empty_state(): void
    {
        $super = $this->makeSuperAdmin();
        $this->assertSame(1, User::count());

        $this->browse(function (Browser $browser) use ($super) {
            $browser->loginAs($super)->visit('/super-admin/dashboard')
                ->assertPathIs('/super-admin/dashboard')
                ->assertDontSee('Exception')
                ->assertDontSee('NULL');

            $this->assertCards($browser, array_fill_keys(array_keys($this->databaseCounts()), 0));

            $browser->assertVisible('@recent-users-empty')
                ->assertSeeIn('@recent-users-empty', 'Belum ada pengguna yang terdaftar.')
                ->assertVisible('@upcoming-events-empty')
                ->assertSeeIn('@upcoming-events-empty', 'Belum ada kegiatan mendatang yang dijadwalkan.')
                ->assertMissing('@recent-users-list')
                ->assertMissing('@upcoming-events-list')
                ->shot('Oktavia/sprint_2/TC.DashSuperAdmin.003-step1');
        });
    }

    /**
     * Case ID  : TC.DashSuperAdmin.004
     * Test Case: Admin, User, Guest membuka /super-admin/dashboard.
     * Expected : Admin & User 403; Guest diarahkan ke /login.
     */
    public function test_tc_dash_super_admin_004_rbac(): void
    {
        $admin = $this->makeAdmin();
        $user = $this->makeUser();

        $this->browse(function (Browser $browser) use ($admin, $user) {
            foreach (['admin' => $admin, 'user' => $user] as $label => $actor) {
                $browser->loginAs($actor)->visit('/super-admin/dashboard');
                $this->assertForbiddenPage($browser);
                $browser->assertMissing('@platform-stats')
                    ->shot("Oktavia/sprint_2/TC.DashSuperAdmin.004-step1-{$label}");
                $browser->logout();
            }

            $browser->visit('/super-admin/dashboard')->assertPathIs('/login')
                ->shot('Oktavia/sprint_2/TC.DashSuperAdmin.004-step1-guest');
        });
    }

    /**
     * Case ID  : TC.DashSuperAdmin.005
     * Test Case: Super Admin ekstra serta materi/kursus/kegiatan soft-deleted tidak ikut terhitung.
     * Expected : Kedua Super Admin tidak masuk hitungan Pengguna/Admin; data soft-deleted tidak dihitung; kegiatan
     *            cancelled/draft yang sudah lewat tidak masuk 'selesai'.
     */
    public function test_tc_dash_super_admin_005_pengecualian_super_admin_dan_soft_delete(): void
    {
        $super = $this->makeSuperAdmin();
        $this->makeSuperAdmin(['name' => 'Super Admin Kedua']);
        $this->makeUser();
        $admin = $this->makeAdmin();

        $this->materialFor($admin);
        $this->materialFor($admin)->delete();
        $this->courseFor($admin);
        $this->courseFor($admin)->delete();
        $this->eventFor($admin, ['title' => 'Selesai Aktif'], -2 * 1440);
        $this->eventFor($admin, ['title' => 'Selesai Terhapus'], -3 * 1440)->delete();
        $this->eventFor($admin, ['title' => 'Lewat Batal', 'status' => EventStatus::Cancelled], -4 * 1440);
        $this->eventFor($admin, ['title' => 'Lewat Draf', 'status' => EventStatus::Draft], -5 * 1440);

        $counts = $this->databaseCounts();
        $this->assertSame(1, $counts['users']);
        $this->assertSame(1, $counts['admins']);
        $this->assertSame(1, $counts['materials']);
        $this->assertSame(1, $counts['courses']);
        $this->assertSame(3, $counts['events']);
        $this->assertSame(1, $counts['events_completed']);
        $this->assertSame(2, User::where('role', 'super_admin')->count());

        $this->browse(function (Browser $browser) use ($super, $counts) {
            $browser->loginAs($super)->visit('/super-admin/dashboard');
            $this->assertCards($browser, $counts);
            $browser->assertSeeIn('@stat-users-total', '1')
                ->assertSeeIn('@stat-admins-total', '1')
                ->assertSeeIn('@stat-events-details', '0 mendatang · 1 selesai')
                ->shot('Oktavia/sprint_2/TC.DashSuperAdmin.005-step1');
        });
    }
}
