<?php

namespace Tests\Browser\Fulca\sprint_2;

use App\Enums\EventStatus;
use App\Enums\RegistrationStatus;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Concerns\BuildsSprint2Data;
use Tests\Browser\Concerns\CreatesTestUsers;
use Tests\Browser\Concerns\SendsRawRequests;
use Tests\DuskTestCase;

/**
 * PBI-19 — Melihat daftar, detail, dan peserta kegiatan di panel Admin (TC.EventView.001–007).
 */
#[Group('fulca')]
#[Group('sprint2')]
class EventViewTest extends DuskTestCase
{
    use BuildsSprint2Data, CreatesTestUsers, DatabaseMigrations, FulcaSprint2Helpers, SendsRawRequests;

    /**
     * Case ID  : TC.EventView.001
     * Test Case: Daftar kegiatan terisolasi untuk Admin vs menyeluruh untuk Super Admin.
     * Expected : Admin A hanya melihat kegiatannya (tanpa kolom Pembuat), urut start_at terbaru, tanggal format Indonesia WIB;
     *            Super Admin melihat semua kegiatan beserta kolom Pembuat.
     */
    public function test_tc_event_view_001_daftar_terisolasi_vs_super_admin(): void
    {
        $adminA = $this->makeAdmin(['name' => 'Admin Kegiatan A']);
        $adminB = $this->makeAdmin(['name' => 'Admin Kegiatan B']);
        $superAdmin = $this->makeSuperAdmin();
        $near = $this->event(['title' => 'Webinar A Terdekat'], 1440, 120, $adminA);
        $far = $this->event(['title' => 'Webinar A Terjauh'], 7 * 1440, 120, $adminA);
        $middle = $this->event(['title' => 'Webinar A Tengah'], 3 * 1440, 120, $adminA);
        $eventB = $this->event(['title' => 'Webinar Milik B'], 2 * 1440, 120, $adminB);

        $this->browse(function (Browser $browser) use ($adminA, $superAdmin, $near, $far, $middle, $eventB) {
            $browser->loginAs($adminA)
                ->visit('/admin/events')
                ->assertVisible('@event-row-'.$near->id)
                ->assertMissing('@event-row-'.$eventB->id)
                ->assertDontSee('Webinar Milik B')
                ->assertDontSeeIn('@events-table thead', 'Pembuat')
                ->assertSeeIn('@event-row-'.$near->id, $near->start_at->locale('id')->translatedFormat('d M Y, H:i').'–'.$near->end_at->format('H:i').' WIB');
            $this->assertSame(
                ['event-row-'.$far->id, 'event-row-'.$middle->id, 'event-row-'.$near->id],
                $browser->script("return Array.from(document.querySelectorAll('[dusk^=\"event-row-\"]')).map(r => r.getAttribute('dusk'));")[0],
                'Urut berdasarkan start_at terbaru.'
            );
            $browser->shot('Fulca/sprint_2/TC.EventView.001-step1');

            $browser->loginAs($superAdmin)
                ->visit('/admin/events')
                ->assertSeeIn('@events-table thead', 'Pembuat')
                ->assertSeeIn('@event-row-'.$near->id, 'Admin Kegiatan A')
                ->assertSeeIn('@event-row-'.$eventB->id, 'Admin Kegiatan B');
            $this->assertSame(4, $this->countElements($browser, '[dusk^="event-row-"]'));
            $browser->shot('Fulca/sprint_2/TC.EventView.001-step2');
        });
    }

    /**
     * Case ID  : TC.EventView.002
     * Test Case: Pencarian judul, filter kategori & status, serta paginasi 10 item dengan query string terjaga.
     * Expected : Hanya kegiatan Admin A yang cocok semua kriteria; halaman 1 = 10 baris, halaman 2 = 2 baris; parameter
     *            ?category=hardskill tetap ada di tautan paginasi.
     */
    public function test_tc_event_view_002_cari_filter_paginasi(): void
    {
        $adminA = $this->makeAdmin();
        $adminB = $this->makeAdmin();
        $match = $this->event(['title' => 'Webinar Excel Lanjutan', 'category' => 'hardskill'], 1 * 1440, 120, $adminA);
        $this->event(['title' => 'Webinar Excel Dasar', 'category' => 'hardskill', 'status' => EventStatus::Draft], 2 * 1440, 120, $adminA);
        $this->event(['title' => 'Webinar Excel Komunikasi', 'category' => 'softskill'], 3 * 1440, 120, $adminA);
        foreach (range(1, 9) as $i) {
            $this->event(['title' => 'Webinar Umum '.$i, 'category' => 'hardskill'], (4 + $i) * 1440, 120, $adminA);
        }
        $this->event(['title' => 'Webinar Excel Admin B', 'category' => 'hardskill'], 1440, 120, $adminB);

        $this->browse(function (Browser $browser) use ($adminA, $match) {
            // Langkah 1: cari + filter.
            $browser->loginAs($adminA)
                ->visit('/admin/events')
                ->type('@event-search-input', 'Excel')
                ->select('@event-category-filter', 'hardskill')
                ->select('@event-status-filter', 'published')
                ->clickAndWaitForReload('@event-filter-submit')
                ->assertQueryStringHas('search', 'Excel')
                ->assertQueryStringHas('category', 'hardskill')
                ->assertQueryStringHas('status', 'published')
                ->assertVisible('@event-row-'.$match->id)
                ->assertDontSee('Webinar Excel Dasar')
                ->assertDontSee('Webinar Excel Komunikasi')
                ->assertDontSee('Webinar Excel Admin B');
            $this->assertSame(1, $this->countElements($browser, '[dusk^="event-row-"]'));
            $browser->shot('Fulca/sprint_2/TC.EventView.002-step1');

            // Langkah 2: paginasi seluruh 12 kegiatan.
            $browser->visit('/admin/events');
            $this->assertSame(10, $this->countElements($browser, '[dusk^="event-row-"]'));
            $this->clickVisibleAndWaitForReload($browser, '.pagination a[href*="page=2"]');
            $this->assertSame(2, $this->countElements($browser, '[dusk^="event-row-"]'));
            $browser->shot('Fulca/sprint_2/TC.EventView.002-step2-halaman2');

            // Paginasi dengan filter kategori: 11 Hard Skill → halaman 2 memuat 1 baris dan filter terjaga.
            $browser->visit('/admin/events?category=hardskill');
            $this->assertSame(10, $this->countElements($browser, '[dusk^="event-row-"]'));
            $this->assertStringContainsString('category=hardskill', $this->visibleHref($browser, '.pagination a[href*="page=2"]'));
            $this->clickVisibleAndWaitForReload($browser, '.pagination a[href*="page=2"]');
            $browser->assertQueryStringHas('category', 'hardskill')->assertQueryStringHas('page', '2');
            $this->assertSame(1, $this->countElements($browser, '[dusk^="event-row-"]'));
            $browser->shot('Fulca/sprint_2/TC.EventView.002-step2-filter-terjaga');
        });
    }

    /**
     * Case ID  : TC.EventView.003
     * Test Case: Detail kegiatan berkuota & berbatas pendaftaran vs tanpa batas.
     * Expected : Detail lengkap (judul, deskripsi, kategori, jadwal, platform, link meeting, pendaftar aktif, sisa kursi
     *            20 - aktif, batas pendaftaran); kegiatan tanpa batas tampil 'Tanpa batas' & 'Sampai kegiatan dimulai'.
     */
    public function test_tc_event_view_003_detail_terbatas_vs_tanpa_batas(): void
    {
        $admin = $this->makeAdmin();
        $limited = $this->event([
            'title' => 'Webinar Kuota Dua Puluh', 'description' => 'Deskripsi webinar berkuota.', 'category' => 'softskill',
            'capacity' => 20, 'platform' => 'google_meet', 'meeting_url' => 'https://meet.google.com/kuota-dua',
            'registration_closes_at' => now()->addDays(2)->setTime(8, 0),
        ], 3 * 1440, 120, $admin);
        $unlimited = $this->event(['title' => 'Webinar Tanpa Batas', 'capacity' => null, 'registration_closes_at' => null], 4 * 1440, 120, $admin);
        foreach (range(1, 3) as $i) {
            $this->registerUser($this->makeUser(), $limited);
        }
        $this->registerUser($this->makeUser(), $limited, RegistrationStatus::Cancelled);

        $this->browse(function (Browser $browser) use ($admin, $limited, $unlimited) {
            $browser->loginAs($admin)
                ->visit('/admin/events/'.$limited->id)
                ->assertSee('Webinar Kuota Dua Puluh')
                ->assertSee('Deskripsi webinar berkuota.')
                ->assertSeeIn('@event-detail-list', 'Soft Skill')
                ->assertSeeIn('@event-detail-list', $limited->start_at->locale('id')->translatedFormat('l, d F Y, H:i').' WIB')
                ->assertSeeIn('@event-detail-list', $limited->end_at->locale('id')->translatedFormat('l, d F Y, H:i').' WIB')
                ->assertSeeIn('@event-detail-list', 'Google Meet')
                ->assertSeeIn('@event-meeting-url', 'https://meet.google.com/kuota-dua')
                ->assertSeeIn('@event-capacity', '20 peserta')
                ->assertSeeIn('@event-active-registrations', '3 peserta')
                ->assertSeeIn('@event-remaining-seats', '17 kursi')
                ->assertSeeIn('@event-registration-closes', $limited->registration_closes_at->locale('id')->translatedFormat('l, d F Y, H:i').' WIB')
                ->shot('Fulca/sprint_2/TC.EventView.003-step1');

            $browser->visit('/admin/events/'.$unlimited->id)
                ->assertSee('Webinar Tanpa Batas')
                ->assertSeeIn('@event-capacity', 'Tanpa batas')
                ->assertSeeIn('@event-remaining-seats', 'Tanpa batas')
                ->assertSeeIn('@event-active-registrations', '0 peserta')
                ->assertSeeIn('@event-registration-closes', 'Sampai kegiatan dimulai')
                ->assertDontSee('Server Error')
                ->shot('Fulca/sprint_2/TC.EventView.003-step2');
        });
    }

    /**
     * Case ID  : TC.EventView.004
     * Test Case: Daftar peserta, pencarian nama, dan filter status pendaftaran.
     * Expected : Tabel menampilkan nama, waktu daftar, status pendaftaran, dan kelima badge kehadiran, serta ringkasan aktif &
     *            sisa kursi; pencarian & filter (registered lalu cancelled) akurat, paginasi 10 dengan query string terjaga.
     */
    public function test_tc_event_view_004_peserta_cari_filter_status(): void
    {
        $admin = $this->makeAdmin();
        $event = $this->event(['title' => 'Webinar Peserta Lengkap', 'capacity' => 30], 2 * 1440, 120, $admin);
        $rows = [
            'Belum berlangsung' => $this->registerUser($this->makeUser(['name' => 'Budi Terdaftar']), $event),
            'Hadir penuh' => $this->registerUser($this->makeUser(['name' => 'Citra Hadir']), $event, RegistrationStatus::Attended),
            'Tidak lengkap' => $this->registerUser($this->makeUser(['name' => 'Dodi Sebagian']), $event, RegistrationStatus::Registered, ['checked_in_at' => now()]),
            'Tidak hadir' => $this->registerUser($this->makeUser(['name' => 'Eka Absen']), $event, RegistrationStatus::Absent),
            'Dibatalkan' => $this->registerUser($this->makeUser(['name' => 'Fajar Batal']), $event, RegistrationStatus::Cancelled),
        ];
        foreach (range(1, 10) as $i) {
            $this->registerUser($this->makeUser(['name' => 'Peserta Massal '.$i]), $event, RegistrationStatus::Registered, ['registered_at' => now()->subDays(2)]);
        }
        // Aktif = 14 (bukan cancelled), sisa kursi = 30 - 14 = 16.

        $this->browse(function (Browser $browser) use ($admin, $event, $rows) {
            // Langkah 1: tabel peserta.
            $browser->loginAs($admin)
                ->visit('/admin/events/'.$event->id.'/peserta')
                ->assertSeeIn('@participants-summary', '14 pendaftar aktif')
                ->assertSeeIn('@participants-summary', 'Sisa kursi: 16');
            foreach ($rows as $label => $registration) {
                $browser->assertSeeIn('@participant-row-'.$registration->id, $label)
                    ->assertSeeIn('@participant-row-'.$registration->id, $registration->registered_at->locale('id')->translatedFormat('d M Y, H:i'));
            }
            $browser->assertSeeIn('@participant-row-'.$rows['Belum berlangsung']->id, 'Budi Terdaftar')
                ->assertSeeIn('@participant-row-'.$rows['Belum berlangsung']->id, 'Terdaftar')
                ->assertSeeIn('@participant-row-'.$rows['Dibatalkan']->id, 'Dibatalkan')
                ->assertSeeIn('@participant-row-'.$rows['Tidak hadir']->id, 'Tidak Hadir');
            $this->assertSame(10, $this->countElements($browser, '[dusk^="participant-row-"]'));
            $browser->shot('Fulca/sprint_2/TC.EventView.004-step1');

            // Langkah 2: cari nama, lalu filter status.
            $browser->type('@participants-search-input', 'Budi')
                ->clickAndWaitForReload('@participants-filter-submit')
                ->assertVisible('@participant-row-'.$rows['Belum berlangsung']->id);
            $this->assertSame(1, $this->countElements($browser, '[dusk^="participant-row-"]'));
            $browser->shot('Fulca/sprint_2/TC.EventView.004-step2-cari');

            $browser->clear('@participants-search-input')
                ->select('@participants-status-filter', 'registered')
                ->clickAndWaitForReload('@participants-filter-submit')
                ->assertQueryStringHas('status', 'registered')
                ->assertMissing('@participant-row-'.$rows['Dibatalkan']->id)
                ->assertMissing('@participant-row-'.$rows['Hadir penuh']->id);
            $this->assertSame(10, $this->countElements($browser, '[dusk^="participant-row-"]'));
            $this->assertStringContainsString('status=registered', $this->visibleHref($browser, '.pagination a[href*="page=2"]'));
            $this->clickVisibleAndWaitForReload($browser, '.pagination a[href*="page=2"]');
            $browser->assertQueryStringHas('status', 'registered');
            $this->assertSame(2, $this->countElements($browser, '[dusk^="participant-row-"]'), '12 peserta registered → halaman 2 memuat 2.');
            $browser->shot('Fulca/sprint_2/TC.EventView.004-step2-registered');

            $browser->visit('/admin/events/'.$event->id.'/peserta?status=cancelled')
                ->assertVisible('@participant-row-'.$rows['Dibatalkan']->id);
            $this->assertSame(1, $this->countElements($browser, '[dusk^="participant-row-"]'));
            $browser->shot('Fulca/sprint_2/TC.EventView.004-step2-cancelled');
        });
    }

    /**
     * Case ID  : TC.EventView.005
     * Test Case: RBAC daftar, detail, dan peserta kegiatan antar-Admin serta non-Admin.
     * Expected : Admin B 403 pada detail & peserta kegiatan Admin A; User 403 pada /admin/events; Guest ke /login;
     *            Super Admin berhasil membuka detail & peserta.
     */
    public function test_tc_event_view_005_rbac_detail_peserta(): void
    {
        $adminA = $this->makeAdmin();
        $adminB = $this->makeAdmin();
        $event = $this->event(['title' => 'Webinar Rahasia Admin A'], 2 * 1440, 120, $adminA);
        $this->registerUser($this->makeUser(['name' => 'Peserta Rahasia']), $event);

        $this->browse(function (Browser $browser) use ($adminB, $event) {
            $browser->loginAs($adminB);
            foreach (['' => 'detail', '/peserta' => 'peserta'] as $suffix => $label) {
                $browser->visit('/admin/events/'.$event->id.$suffix)
                    ->assertSee('403')
                    ->assertDontSee('Webinar Rahasia Admin A')
                    ->assertDontSee('Peserta Rahasia')
                    ->shot('Fulca/sprint_2/TC.EventView.005-step1-admin-b-'.$label);
            }

            $browser->loginAs($this->makeLearner())
                ->visit('/admin/events')->assertSee('403')
                ->shot('Fulca/sprint_2/TC.EventView.005-step2-user');

            $browser->logout()
                ->visit('/admin/events')->assertPathIs('/login')
                ->shot('Fulca/sprint_2/TC.EventView.005-step2-guest');

            $browser->loginAs($this->makeSuperAdmin())
                ->visit('/admin/events/'.$event->id)
                ->assertSee('Webinar Rahasia Admin A')
                ->visit('/admin/events/'.$event->id.'/peserta')
                ->assertSee('Peserta Rahasia')
                ->shot('Fulca/sprint_2/TC.EventView.005-step2-superadmin');
        });
    }

    /**
     * Case ID  : TC.EventView.006
     * Test Case: Empty state daftar kegiatan (belum ada data vs filter tak cocok) dan daftar peserta kosong.
     * Expected : 'Belum ada kegiatan' + tombol tambah; 'Kegiatan tidak ditemukan' + tombol reset; 'Belum ada peserta'.
     */
    public function test_tc_event_view_006_empty_state_daftar_dan_peserta(): void
    {
        $newAdmin = $this->makeAdmin();
        $adminA = $this->makeAdmin();
        $empty = $this->event(['title' => 'Webinar Tanpa Peserta'], 2 * 1440, 120, $adminA);

        $this->browse(function (Browser $browser) use ($newAdmin, $adminA, $empty) {
            $browser->loginAs($newAdmin)
                ->visit('/admin/events')
                ->assertSeeIn('@event-empty-state', 'Belum ada kegiatan')
                ->assertSeeIn('@event-empty-state', 'Tambah Kegiatan')
                ->assertMissing('@events-table')
                ->shot('Fulca/sprint_2/TC.EventView.006-step1-belum-ada');

            $browser->loginAs($adminA)
                ->visit('/admin/events')
                ->type('@event-search-input', 'TidakAdaSamaSekali')
                ->clickAndWaitForReload('@event-filter-submit')
                ->assertSeeIn('@event-empty-state', 'Kegiatan tidak ditemukan')
                ->assertVisible('@event-filter-reset')
                ->shot('Fulca/sprint_2/TC.EventView.006-step1-tidak-ditemukan')
                ->clickAndWaitForReload('@event-filter-reset')
                ->assertVisible('@event-row-'.$empty->id);

            $browser->visit('/admin/events/'.$empty->id.'/peserta')
                ->assertSeeIn('@participants-empty-state', 'Belum ada peserta')
                ->assertMissing('@participants-table')
                ->assertDontSee('Server Error')
                ->shot('Fulca/sprint_2/TC.EventView.006-step2');
        });
    }

    /**
     * Case ID  : TC.EventView.007
     * Test Case: Hitungan peserta aktif (abaikan cancelled), badge berakhir tanpa mutasi DB, dan filter tak dikenal.
     * Expected : '?category=ngawur&status=invalid' diabaikan; jumlah peserta aktif 2 (bukan 5); badge berakhir tampil;
     *            status di database tetap 'published'.
     * Catatan  : Teks badge di UI adalah 'Sudah berakhir' (test plan menyebut 'Berakhir').
     */
    public function test_tc_event_view_007_hitungan_aktif_badge_berakhir_filter_ngawur(): void
    {
        $admin = $this->makeAdmin();
        $ended = $this->event(['title' => 'Webinar Sudah Lewat', 'capacity' => null], -240, 120, $admin);
        foreach (range(1, 2) as $i) {
            $this->registerUser($this->makeUser(), $ended);
        }
        foreach (range(1, 3) as $i) {
            $this->registerUser($this->makeUser(), $ended, RegistrationStatus::Cancelled);
        }

        $this->browse(function (Browser $browser) use ($admin, $ended) {
            $browser->loginAs($admin)
                ->visit('/admin/events?category=ngawur&status=invalid')
                ->assertVisible('@event-row-'.$ended->id)
                ->assertMissing('@event-filter-reset')
                ->assertSeeIn('@event-participants-count-'.$ended->id, '2 / tanpa batas')
                ->assertDontSeeIn('@event-participants-count-'.$ended->id, '5')
                ->assertSeeIn('@event-ended-badge-'.$ended->id, 'Sudah berakhir')
                ->assertSeeIn('@event-row-'.$ended->id, 'Dipublikasikan')
                ->shot('Fulca/sprint_2/TC.EventView.007-step1');
        });

        $this->assertDatabaseHas('career_events', ['id' => $ended->id, 'status' => EventStatus::Published->value]);
    }
}
