<?php

namespace Tests\Browser\Oktavia\sprint_2;

use App\Enums\OrganizationType;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Concerns\BuildsSprint2Data;
use Tests\Browser\Concerns\CreatesTestUsers;
use Tests\Browser\Concerns\SendsRawRequests;
use Tests\DuskTestCase;

/**
 * PBI-27 — Super Admin melihat daftar & detail akun Admin (TC.AdminView.001–006).
 */
#[Group('oktavia')]
#[Group('sprint2')]
class AdminAccountViewTest extends DuskTestCase
{
    use BuildsSprint2Data, CreatesTestUsers, DatabaseMigrations, OktaviaSprint2Helpers, SendsRawRequests;

    /**
     * Case ID  : TC.AdminView.001
     * Test Case: Daftar hanya berisi role admin, urut terbaru (created_at DESC, id DESC), paginasi 10.
     * Expected : 10 baris di halaman 1 lengkap dengan nama, email, organisasi, status, jumlah konten, tanggal;
     *            halaman 2 berisi 2 admin tersisa; akun User & Super Admin tidak muncul.
     */
    public function test_tc_admin_view_001_daftar_hanya_admin_urut_paginasi(): void
    {
        $super = $this->makeSuperAdmin(['name' => 'Super Tidak Tampil', 'email' => 'super.hidden@abislulus.test']);
        foreach (range(1, 3) as $i) {
            $this->makeUser(['name' => "User Tidak Tampil {$i}", 'email' => "user.hidden{$i}@abislulus.test"]);
        }

        $base = now()->subDays(1)->startOfMinute();
        $admins = collect();
        foreach (range(1, 12) as $i) {
            // Admin 11 & 12 memakai created_at yang sama untuk menguji urutan cadangan id DESC.
            $createdAt = $i >= 11 ? $base->copy()->addMinutes(11) : $base->copy()->addMinutes($i);
            $admins->push($this->makeAdmin([
                'name' => sprintf('Admin Urut %02d', $i),
                'email' => sprintf('admin.urut%02d@abislulus.test', $i),
                'created_at' => $createdAt,
            ]));
        }

        // Admin terbaru punya organisasi & konten agar kolom tabel bisa diperiksa.
        $top = $admins->last();
        $top->profile->update(['organization_type' => OrganizationType::Community, 'organization_name' => 'Komunitas Urut Bandung']);
        $material = $this->materialFor($top);
        $this->courseFor($top);
        $this->quizFor($top, $material);
        $this->eventFor($top);

        $expected = User::where('role', 'admin')->orderByDesc('created_at')->orderByDesc('id')->pluck('id')->all();

        $this->browse(function (Browser $browser) use ($super, $expected, $top) {
            // Langkah 1
            $browser->loginAs($super)->visit('/super-admin/admins')
                ->assertDontSeeIn('@admin-table', 'Super Tidak Tampil')
                ->assertDontSeeIn('@admin-table', 'super.hidden@abislulus.test')
                ->assertDontSee('User Tidak Tampil');

            $this->assertSame(array_slice($expected, 0, 10), $this->adminRowIds($browser));
            $this->assertSame(10, $this->countElements($browser, '[dusk^="admin-row-"]'));

            $row = '@admin-row-'.$top->id;
            $browser->assertSeeIn($row, 'Admin Urut 12')
                ->assertSeeIn($row, 'admin.urut12@abislulus.test')
                ->assertSeeIn($row, 'Komunitas Urut Bandung')
                ->assertSeeIn($row, 'Komunitas')
                ->assertSeeIn($row, 'Aktif')
                ->assertSeeIn($row, '4')
                ->assertSeeIn($row, 'konten')
                ->assertSeeIn($row, $top->created_at->format('d M Y'))
                ->shot('Oktavia/sprint_2/TC.AdminView.001-step1');

            // Judul kolom (CSS mengubahnya menjadi huruf kapital, jadi dibaca dari textContent).
            $headers = $browser->script("return Array.from(document.querySelectorAll('[dusk=\"admin-table\"] thead th')).map(th => th.textContent.trim());")[0];
            $this->assertSame(['Foto', 'Nama', 'Email', 'Organisasi / Komunitas', 'Status', 'Jumlah Konten', 'Tanggal Dibuat', 'Aksi'], $headers);

            // Langkah 2
            $this->clickVisibleAndWaitForReload($browser, '[dusk="pagination"] a[href*="page=2"]');
            $browser->assertQueryStringHas('page', '2');
            $this->assertSame(array_slice($expected, 10), $this->adminRowIds($browser));
            $browser->assertSee('Admin Urut 02')
                ->assertSee('Admin Urut 01')
                ->assertDontSeeIn('@admin-table', 'Super Tidak Tampil')
                ->assertDontSee('User Tidak Tampil')
                ->shot('Oktavia/sprint_2/TC.AdminView.001-step2');
        });

        // id DESC untuk created_at kembar: admin 12 tampil sebelum admin 11.
        $this->assertSame($admins[11]->id, $expected[0]);
        $this->assertSame($admins[10]->id, $expected[1]);
    }

    /**
     * Case ID  : TC.AdminView.002
     * Test Case: Pencarian nama/email, filter status, dan empty state pencarian.
     * Expected : Hanya admin yang cocok yang tampil (User/Super Admin bernama mirip tidak bocor); filter status
     *            menyaring sesuai pilihan dan query string terbawa saat paginasi; pencarian tanpa hasil menampilkan
     *            empty state khusus pencarian.
     */
    public function test_tc_admin_view_002_cari_filter_status_empty_state(): void
    {
        $super = $this->makeSuperAdmin(['name' => 'Rina Super', 'email' => 'rina.super@abislulus.test']);
        $rina = $this->makeAdmin(['name' => 'Rina Komunitas', 'email' => 'rina@abislulus.test']);
        $dedi = $this->makeAdmin(['name' => 'Dedi Nonaktif', 'email' => 'dedi@abislulus.test', 'status' => UserStatus::Inactive]);
        $this->makeUser(['name' => 'Rina Pengguna', 'email' => 'rina.user@abislulus.test']);
        $this->makeSuperAdmin(['name' => 'Rina Super Kedua', 'email' => 'rina.super2@abislulus.test']);

        // 10 admin nonaktif tambahan → filter nonaktif punya 2 halaman.
        foreach (range(1, 10) as $i) {
            $this->makeAdmin(['name' => "Nonaktif Tambahan {$i}", 'email' => "nonaktif{$i}@abislulus.test", 'status' => UserStatus::Inactive]);
        }

        $this->browse(function (Browser $browser) use ($super, $rina, $dedi) {
            // Langkah 1: cari nama lalu potongan email.
            $browser->loginAs($super)->visit('/super-admin/admins')
                ->type('@search-input', 'Rina')
                ->clickAndWaitForReload('@search-submit')
                ->assertQueryStringHas('search', 'Rina')
                ->assertVisible('@admin-row-'.$rina->id)
                ->assertDontSee('Rina Pengguna')
                ->assertDontSee('Rina Super Kedua');
            $this->assertSame([$rina->id], $this->adminRowIds($browser));
            $browser->shot('Oktavia/sprint_2/TC.AdminView.002-step1-nama');

            $browser->clear('@search-input')
                ->type('@search-input', 'dedi@abislulus')
                ->clickAndWaitForReload('@search-submit');
            $this->assertSame([$dedi->id], $this->adminRowIds($browser));
            $browser->shot('Oktavia/sprint_2/TC.AdminView.002-step1-email');

            // Langkah 2: filter status aktif lalu nonaktif.
            $browser->visit('/super-admin/admins')
                ->select('@status-filter', 'active')
                ->clickAndWaitForReload('@search-submit')
                ->assertQueryStringHas('status', 'active');
            $this->assertSame([$rina->id], $this->adminRowIds($browser));
            $browser->assertDontSee('Dedi Nonaktif')
                ->shot('Oktavia/sprint_2/TC.AdminView.002-step2-aktif');

            $browser->select('@status-filter', 'inactive')
                ->clickAndWaitForReload('@search-submit')
                ->assertQueryStringHas('status', 'inactive')
                ->assertDontSee('Rina Komunitas');
            $this->assertSame(10, $this->countElements($browser, '[dusk^="admin-row-"]'));
            $this->assertStringContainsString('status=inactive', $this->visibleHref($browser, '[dusk="pagination"] a[href*="page=2"]'));

            $this->clickVisibleAndWaitForReload($browser, '[dusk="pagination"] a[href*="page=2"]');
            $browser->assertQueryStringHas('status', 'inactive')
                ->assertQueryStringHas('page', '2')
                ->assertSelected('@status-filter', 'inactive')
                ->assertDontSee('Rina Komunitas');
            $this->assertSame(1, $this->countElements($browser, '[dusk^="admin-row-"]'));
            $browser->shot('Oktavia/sprint_2/TC.AdminView.002-step2-nonaktif-hal2');

            // Pencarian tanpa hasil.
            $browser->visit('/super-admin/admins')
                ->type('@search-input', 'TidakAdaNamaIni')
                ->clickAndWaitForReload('@search-submit')
                ->assertVisible('@empty-state')
                ->assertSeeIn('@empty-state', 'Tidak ada akun admin yang cocok')
                ->assertVisible('@empty-reset-button')
                ->assertMissing('@empty-create-button')
                ->assertMissing('@admin-table')
                ->shot('Oktavia/sprint_2/TC.AdminView.002-step2-kosong');
        });
    }

    /**
     * Case ID  : TC.AdminView.003
     * Test Case: Detail admin dengan profil organisasi dan 7 konten lintas jenis.
     * Expected : Data akun & organisasi tampil, kartu hitungan per jenis akurat, dan '5 Konten Terbaru' berisi tepat
     *            5 item terbaru lintas jenis dengan badge jenis dan tautan ke detail konten.
     */
    public function test_tc_admin_view_003_detail_hitungan_dan_5_konten_terbaru(): void
    {
        $super = $this->makeSuperAdmin();
        $admin = $this->makeOrganizationAdmin(
            ['name' => 'Rina Kartika', 'email' => 'rina.kartika@abislulus.test'],
            ['organization_name' => 'Komunitas Karier Bandung', 'organization_description' => 'Komunitas pengembangan karier.', 'phone' => '081234567890'],
        );

        $t = fn (int $hoursAgo) => now()->subHours($hoursAgo)->startOfMinute();
        // Urutan dari terlama (7 jam lalu) sampai terbaru (1 jam lalu).
        $course1 = $this->courseFor($admin, ['title' => 'Kursus Terlama', 'created_at' => $t(7)]);
        $material1 = $this->materialFor($admin, ['title' => 'Materi Kedua Terlama', 'created_at' => $t(6)]);
        $event1 = $this->eventFor($admin, ['title' => 'Kegiatan Tengah', 'created_at' => $t(5)]);
        $course2 = $this->courseFor($admin, ['title' => 'Kursus Tengah', 'created_at' => $t(4)]);
        $material2 = $this->materialFor($admin, ['title' => 'Materi Baru', 'created_at' => $t(3)]);
        $quiz = $this->quizFor($admin, $material2, ['title' => 'Kuis Baru', 'created_at' => $t(2)]);
        $event2 = $this->eventFor($admin, ['title' => 'Kegiatan Terbaru', 'created_at' => $t(1)]);

        $this->browse(function (Browser $browser) use ($super, $admin, $course2, $material2, $quiz, $event1, $event2) {
            $browser->loginAs($super)->visit('/super-admin/admins');
            $browser->clickAndWaitForReload('@view-'.$admin->id)
                ->assertPathIs('/super-admin/admins/'.$admin->id)
                ->assertSeeIn('@admin-name', 'Rina Kartika')
                ->assertSeeIn('@admin-status', 'Aktif')
                ->assertSee('rina.kartika@abislulus.test')
                ->assertSeeIn('@profile-card', '081234567890')
                ->assertSeeIn('@organization-card', 'Komunitas Karier Bandung')
                ->assertSeeIn('@organization-card', 'Komunitas')
                ->assertSeeIn('@organization-card', 'Komunitas pengembangan karier.')
                ->assertSeeIn('@stat-courses', '2')
                ->assertSeeIn('@stat-materials', '2')
                ->assertSeeIn('@stat-quizzes', '1')
                ->assertSeeIn('@stat-events', '2');

            $this->assertSame(5, $this->countElements($browser, '[dusk="recent-contents-table"] tbody tr'));
            $rows = $browser->script(<<<'JS'
                return Array.from(document.querySelectorAll('[dusk="recent-contents-table"] tbody tr')).map(tr => ({
                    type: tr.querySelector('.badge').textContent.trim(),
                    title: tr.children[1].textContent.trim(),
                    href: tr.querySelector('a').getAttribute('href'),
                }));
            JS)[0];

            $expected = [
                ['Kegiatan', 'Kegiatan Terbaru', '/admin/events/'.$event2->id],
                ['Kuis', 'Kuis Baru', '/admin/quizzes/'.$quiz->id],
                ['Materi', 'Materi Baru', '/admin/materials/'.$material2->id],
                ['Kursus', 'Kursus Tengah', '/admin/courses/'.$course2->id],
                ['Kegiatan', 'Kegiatan Tengah', '/admin/events/'.$event1->id],
            ];
            foreach ($expected as $i => [$type, $title, $path]) {
                $this->assertSame($type, $rows[$i]['type'], "Baris {$i} jenis");
                $this->assertSame($title, $rows[$i]['title'], "Baris {$i} judul");
                $this->assertSame($path, parse_url($rows[$i]['href'], PHP_URL_PATH), "Baris {$i} tautan");
            }

            $browser->assertDontSeeIn('@recent-contents-card', 'Kursus Terlama')
                ->assertDontSeeIn('@recent-contents-card', 'Materi Kedua Terlama')
                ->shot('Oktavia/sprint_2/TC.AdminView.003-step1');

            // Tautan konten benar-benar membuka detail konten.
            $browser->click('[dusk="recent-contents-table"] tbody tr:nth-child(2) a')
                ->waitForLocation('/admin/quizzes/'.$quiz->id)
                ->assertSee('Kuis Baru');
        });
    }

    /**
     * Case ID  : TC.AdminView.004
     * Test Case: Detail akun non-admin (User & Super Admin).
     * Expected : Keduanya HTTP 404.
     */
    public function test_tc_admin_view_004_detail_non_admin_404(): void
    {
        $super = $this->makeSuperAdmin(['name' => 'Super Utama']);
        $user = $this->makeUser(['name' => 'Pengguna Biasa']);

        $this->browse(function (Browser $browser) use ($super, $user) {
            $browser->loginAs($super)->visit('/super-admin/admins/'.$user->id);
            $this->assertNotFoundPage($browser);
            $browser->assertDontSee('Pengguna Biasa')
                ->shot('Oktavia/sprint_2/TC.AdminView.004-step1-user');

            $browser->visit('/super-admin/admins/'.$super->id);
            $this->assertNotFoundPage($browser);
            $browser->assertMissing('@admin-name')
                ->shot('Oktavia/sprint_2/TC.AdminView.004-step1-super-admin');
        });
    }

    /**
     * Case ID  : TC.AdminView.005
     * Test Case: Admin, User, Guest membuka daftar & detail akun admin.
     * Expected : Admin & User 403; Guest diarahkan ke /login.
     */
    public function test_tc_admin_view_005_rbac_daftar_detail(): void
    {
        $target = $this->makeAdmin(['name' => 'Admin Target']);
        $admin = $this->makeAdmin();
        $user = $this->makeUser();

        $this->browse(function (Browser $browser) use ($target, $admin, $user) {
            foreach (['admin' => $admin, 'user' => $user] as $label => $actor) {
                $browser->loginAs($actor);
                foreach (['/super-admin/admins' => 'daftar', '/super-admin/admins/'.$target->id => 'detail'] as $url => $page) {
                    $browser->visit($url);
                    $this->assertForbiddenPage($browser);
                    $browser->assertDontSee('Admin Target')
                        ->shot("Oktavia/sprint_2/TC.AdminView.005-step1-{$label}-{$page}");
                }
                $browser->logout();
            }

            foreach (['/super-admin/admins' => 'daftar', '/super-admin/admins/'.$target->id => 'detail'] as $url => $page) {
                $browser->visit($url)->assertPathIs('/login')
                    ->shot("Oktavia/sprint_2/TC.AdminView.005-step1-guest-{$page}");
            }
        });
    }

    /**
     * Case ID  : TC.AdminView.006
     * Test Case: Pencarian wildcard SQL (%, _), status tidak valid, dan pencegahan N+1.
     * Expected : '%' dan '_' dicocokkan literal; status ilegal diabaikan menjadi semua status.
     * Catatan  : Langkah 2 (jumlah query SQL konstan 2 → 10 admin) tidak bisa diukur dari browser (dusk.md aturan 16);
     *            diverifikasi Feature test SuperAdmin/AdminViewTest::test_index_avoids_n_plus_one_queries.
     *            Di sini hanya tampilan daftar dengan banyak admin berkonten yang diuji.
     */
    public function test_tc_admin_view_006_wildcard_dan_status_invalid(): void
    {
        $super = $this->makeSuperAdmin();
        $percent = $this->makeAdmin(['name' => 'Diskon 100% Admin', 'email' => 'diskon@abislulus.test']);
        $underscore = $this->makeAdmin(['name' => 'Ana Garis', 'email' => 'ana_garis@abislulus.test']);
        $plain = $this->makeAdmin(['name' => 'Budi Biasa', 'email' => 'budibiasa@abislulus.test']);
        $inactive = $this->makeAdmin(['name' => 'Citra Nonaktif', 'email' => 'citra@abislulus.test', 'status' => UserStatus::Inactive]);

        foreach ([$percent, $underscore, $plain, $inactive] as $owner) {
            $material = $this->materialFor($owner);
            $this->courseFor($owner);
            $this->quizFor($owner, $material);
        }

        $this->browse(function (Browser $browser) use ($super, $percent, $underscore, $plain, $inactive) {
            // Langkah 1: '%' dan status ilegal.
            $browser->loginAs($super)->visit('/super-admin/admins?search=%25&status=ngawur')
                ->assertInputValue('@search-input', '%')
                ->assertSelected('@status-filter', '');
            $this->assertSame([$percent->id], $this->adminRowIds($browser));
            $browser->shot('Oktavia/sprint_2/TC.AdminView.006-step1-persen');

            $browser->visit('/super-admin/admins?search=_');
            $this->assertSame([$underscore->id], $this->adminRowIds($browser));
            $browser->shot('Oktavia/sprint_2/TC.AdminView.006-step1-garis-bawah');

            $browser->visit('/super-admin/admins?status=ngawur')
                ->assertSelected('@status-filter', '')
                ->assertVisible('@admin-row-'.$plain->id)
                ->assertVisible('@admin-row-'.$inactive->id);
            $this->assertSame(4, $this->countElements($browser, '[dusk^="admin-row-"]'));

            // Langkah 2 (bagian tampilan): setiap baris menampilkan jumlah konten masing-masing (3 konten).
            foreach ([$percent, $underscore, $plain, $inactive] as $owner) {
                $browser->assertSeeIn('@admin-row-'.$owner->id, '3');
            }
            $browser->shot('Oktavia/sprint_2/TC.AdminView.006-step2-tampilan');
        });
    }
}
