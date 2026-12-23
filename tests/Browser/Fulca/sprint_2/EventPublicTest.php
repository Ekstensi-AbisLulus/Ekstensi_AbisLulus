<?php

namespace Tests\Browser\Fulca\sprint_2;

use App\Enums\EventStatus;
use App\Enums\OrganizationType;
use App\Models\CareerEvent;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Carbon;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Concerns\BuildsSprint2Data;
use Tests\Browser\Concerns\CreatesTestUsers;
use Tests\Browser\Concerns\SendsRawRequests;
use Tests\DuskTestCase;

/**
 * SCRUM-44 — Melihat kegiatan (Pengguna): daftar /kegiatan, detail, landing, dan keamanan link meeting
 * (TC.EventPublic.001–008).
 */
#[Group('fulca')]
#[Group('sprint2')]
class EventPublicTest extends DuskTestCase
{
    use BuildsSprint2Data, CreatesTestUsers, DatabaseMigrations, FulcaSprint2Helpers, SendsRawRequests;

    /**
     * @return list<string>
     */
    private function cardOrder(Browser $browser, string $scope = ''): array
    {
        $css = json_encode(trim($scope.' [dusk^="event-card-"]'), JSON_THROW_ON_ERROR);

        return $browser->script("return Array.from(document.querySelectorAll({$css})).map(c => c.getAttribute('dusk'));")[0];
    }

    /**
     * Case ID  : TC.EventPublic.001
     * Test Case: /kegiatan hanya menampilkan kegiatan published yang belum berakhir, urut jadwal terdekat, beserta badge.
     * Expected : Draft, cancelled, completed, berakhir, dan terhapus tidak tampil; urutan start_at ASC; badge kuota
     *            (sisa/penuh/tanpa batas), waktu (hari ini/besok/berlangsung), dan 'Terdaftar' hanya pada kegiatan yang didaftar.
     * Catatan  : Status Sebagian — jumlah query (registeredEventIds 1 query) tidak diukur di Dusk (aturan 16);
     *            terverifikasi di Feature EventPublicViewTest.
     */
    public function test_tc_event_public_001_daftar_hanya_published_aktif_urut(): void
    {
        $admin = $this->makeAdmin();
        $user = $this->makeLearner();
        $other = $this->makeLearner();

        $ongoing = $this->event(['title' => 'Webinar Sedang Jalan', 'capacity' => null], -30, 120, $admin);
        $soon = $this->event(['title' => 'Webinar Sebentar Lagi', 'capacity' => 10], 30, 60, $admin);
        $tomorrowStart = now()->addDay()->setTime(10, 0);
        $tomorrow = $this->event(['title' => 'Webinar Besok Pagi', 'capacity' => 1], (int) now()->diffInMinutes($tomorrowStart), 60, $admin);
        $later = $this->event(['title' => 'Webinar Minggu Depan', 'capacity' => 100], 6 * 1440, 120, $admin);
        $this->registerUser($other, $tomorrow);
        $this->registerUser($user, $later);

        $hidden = [
            $this->event(['title' => 'Webinar Sudah Berakhir'], -240, 120, $admin),
            $this->event(['title' => 'Webinar Masih Draf', 'status' => EventStatus::Draft], 2 * 1440, 120, $admin),
            $this->event(['title' => 'Webinar Dibatalkan Panitia', 'status' => EventStatus::Cancelled], 2 * 1440, 120, $admin),
            $this->event(['title' => 'Webinar Status Selesai', 'status' => EventStatus::Completed], 2 * 1440, 120, $admin),
        ];
        $deleted = $this->event(['title' => 'Webinar Sudah Dihapus'], 2 * 1440, 120, $admin);
        $deleted->delete();

        $this->browse(function (Browser $browser) use ($user, $ongoing, $soon, $tomorrow, $later) {
            // Langkah 1: hanya published aktif, urut start_at ASC.
            $browser->loginAs($user)->visit('/kegiatan');
            $this->assertSame(
                ['event-card-'.$ongoing->id, 'event-card-'.$soon->id, 'event-card-'.$tomorrow->id, 'event-card-'.$later->id],
                $this->cardOrder($browser),
            );
            foreach (['Webinar Sudah Berakhir', 'Webinar Masih Draf', 'Webinar Dibatalkan Panitia', 'Webinar Status Selesai', 'Webinar Sudah Dihapus'] as $title) {
                $browser->assertDontSee($title);
            }
            $browser->shot('Fulca/sprint_2/TC.EventPublic.001-step1');

            // Langkah 2: badge kuota, waktu, dan terdaftar.
            $soonLabel = $soon->start_at->isToday() ? 'Hari ini' : 'Besok';
            $browser->assertSeeIn('@event-card-'.$ongoing->id.' [dusk="event-time-badge"]', 'Sedang berlangsung')
                ->assertSeeIn('@event-card-'.$ongoing->id.' [dusk="event-quota-badge"]', 'Tanpa batas kuota')
                ->assertSeeIn('@event-card-'.$soon->id.' [dusk="event-time-badge"]', $soonLabel)
                ->assertSeeIn('@event-card-'.$soon->id.' [dusk="event-quota-badge"]', 'Sisa 10 kursi')
                ->assertSeeIn('@event-card-'.$tomorrow->id.' [dusk="event-time-badge"]', 'Besok')
                ->assertSeeIn('@event-card-'.$tomorrow->id.' [dusk="event-quota-badge"]', 'Penuh')
                ->assertSeeIn('@event-card-'.$later->id.' [dusk="event-quota-badge"]', 'Sisa 99 kursi')
                ->assertMissing('@event-card-'.$later->id.' [dusk="event-time-badge"]')
                ->assertSeeIn('@event-card-'.$later->id.' [dusk="event-registered-badge"]', 'Terdaftar');
            $this->assertSame(1, $this->countElements($browser, '[dusk="event-registered-badge"]'), "Badge 'Terdaftar' hanya pada kegiatan yang didaftar.");
            $browser->shot('Fulca/sprint_2/TC.EventPublic.001-step2');
        });

        $this->assertCount(4, $hidden);
    }

    /**
     * Case ID  : TC.EventPublic.002
     * Test Case: Pencarian, filter kategori, filter waktu (Minggu ini/Bulan ini), dan paginasi 9 kartu di /kegiatan.
     * Expected : Hasil filter akurat ('week' sampai Minggu 23:59, 'month' sampai akhir bulan); nilai tidak valid diabaikan;
     *            halaman 1 = 9 kartu, halaman 2 = 2 kartu, query filter terjaga pada tautan paginasi.
     * Catatan  : Tanggal kegiatan dibuat 1 jam sebelum/sesudah akhir minggu & akhir bulan saat test berjalan; hasil yang
     *            diharapkan dihitung dengan aturan yang sama sehingga test tidak bergantung pada hari dijalankan.
     */
    public function test_tc_event_public_002_cari_filter_waktu_paginasi_9(): void
    {
        $admin = $this->makeAdmin();
        $endWeek = now()->endOfWeek(Carbon::SUNDAY);
        $endMonth = now()->endOfMonth();
        $minStart = now()->addMinutes(10);
        $starts = [
            now()->addHour(), $endWeek->copy()->subHour(), $endWeek->copy()->addHour(), $endMonth->copy()->subHour(),
            $endMonth->copy()->addHour(), now()->addDays(40), now()->addDays(45), now()->addDays(50), now()->addDays(55),
            now()->addDays(60), now()->addDays(65),
        ];
        $events = collect($starts)->values()->map(function (Carbon $start, int $i) use ($admin, $minStart) {
            $start = $start->copy()->max($minStart)->startOfMinute();

            return $this->event([
                'title' => ($i === 6 ? 'Webinar Negosiasi Gaji' : 'Webinar Seri '.($i + 1)),
                'category' => $i % 2 === 0 ? 'softskill' : 'hardskill',
            ], (int) ceil(now()->diffInMinutes($start, false)), 60, $admin);
        });

        $ids = fn ($collection) => $collection->map(fn (CareerEvent $e) => 'event-card-'.$e->id)->sort()->values()->all();
        $onPage = function (Browser $browser): array {
            $cards = $this->cardOrder($browser);
            sort($cards);

            return $cards;
        };

        $this->browse(function (Browser $browser) use ($events, $endWeek, $endMonth, $ids, $onPage) {
            // Langkah 1: pencarian, kategori, waktu, dan nilai tidak valid.
            $browser->visit('/kegiatan')
                ->type('@event-search-input', 'Negosiasi')
                ->clickAndWaitForReload('@event-filter-submit')
                ->assertQueryStringHas('search', 'Negosiasi');
            $this->assertSame($ids($events->filter(fn ($e) => $e->title === 'Webinar Negosiasi Gaji')), $onPage($browser));
            $browser->shot('Fulca/sprint_2/TC.EventPublic.002-step1-cari');

            $browser->visit('/kegiatan?category=softskill');
            $this->assertSame($ids($events->filter(fn ($e) => $e->category->value === 'softskill')), $onPage($browser));
            $browser->shot('Fulca/sprint_2/TC.EventPublic.002-step1-softskill');

            $browser->visit('/kegiatan?time=week');
            $this->assertSame($ids($events->filter(fn ($e) => $e->start_at->lte($endWeek))), $onPage($browser));
            $browser->assertSelected('@event-time-filter', 'week')->shot('Fulca/sprint_2/TC.EventPublic.002-step1-week');

            $browser->visit('/kegiatan?time=month');
            $this->assertSame($ids($events->filter(fn ($e) => $e->start_at->lte($endMonth))), $onPage($browser));
            $browser->shot('Fulca/sprint_2/TC.EventPublic.002-step1-month');

            $browser->visit('/kegiatan?time=tahun&category=ngawur')
                ->assertMissing('@event-filter-reset');
            $this->assertSame(9, $this->countElements($browser, '[dusk^="event-card-"]'), 'Nilai filter tidak valid diabaikan.');
            $browser->shot('Fulca/sprint_2/TC.EventPublic.002-step1-tidak-valid');

            // Langkah 2: paginasi 9 kartu tanpa filter, lalu dengan query filter terjaga.
            $browser->visit('/kegiatan');
            $this->assertSame(9, $this->countElements($browser, '[dusk^="event-card-"]'));
            $this->clickVisibleAndWaitForReload($browser, '.pagination a[href*="page=2"]');
            $this->assertSame(2, $this->countElements($browser, '[dusk^="event-card-"]'));
            $browser->shot('Fulca/sprint_2/TC.EventPublic.002-step2-halaman2');

            $browser->visit('/kegiatan?search=Webinar');
            $this->assertStringContainsString('search=Webinar', $this->visibleHref($browser, '.pagination a[href*="page=2"]'));
            $this->clickVisibleAndWaitForReload($browser, '.pagination a[href*="page=2"]');
            $browser->assertQueryStringHas('search', 'Webinar')->assertQueryStringHas('page', '2');
            $this->assertSame(2, $this->countElements($browser, '[dusk^="event-card-"]'));
            $browser->shot('Fulca/sprint_2/TC.EventPublic.002-step2-filter-terjaga');
        });
    }

    /**
     * Case ID  : TC.EventPublic.003
     * Test Case: Detail kegiatan, tautan penyelenggara komunitas, dan kegiatan lain maksimal 3.
     * Expected : Sampul, kategori, judul, deskripsi, jadwal WIB, platform, batas pendaftaran, kuota + progress bar, penyelenggara
     *            bertautan ke /komunitas/{admin}, dan tepat 3 kegiatan lain (tanpa kegiatan aktif); penyelenggara Organisasi
     *            tampil sebagai teks biasa.
     */
    public function test_tc_event_public_003_detail_penyelenggara_dan_kegiatan_lain_maks_3(): void
    {
        $community = $this->makeOrganizationAdmin([], ['organization_name' => 'Komunitas Karier Fulca']);
        $organization = $this->makeOrganizationAdmin([], ['organization_name' => 'Organisasi Karier Fulca'], OrganizationType::Organization);
        $main = $this->event([
            'title' => 'Webinar Komunitas Utama', 'description' => 'Deskripsi webinar komunitas utama.', 'category' => 'softskill',
            'capacity' => 4, 'platform' => 'google_meet', 'registration_closes_at' => now()->addDay()->setTime(8, 0),
        ], 2 * 1440, 120, $community);
        $this->registerUser($this->makeUser(), $main);
        foreach (range(1, 4) as $i) {
            $this->event(['title' => 'Webinar Komunitas Lain '.$i], (2 + $i) * 1440, 120, $community);
        }
        $orgEvent = $this->event(['title' => 'Webinar Organisasi'], 3 * 1440, 120, $organization);

        $this->browse(function (Browser $browser) use ($community, $main, $orgEvent) {
            $browser->visit('/kegiatan/'.$main->id)
                ->assertPresent('img[alt="Sampul Webinar Komunitas Utama"]')
                ->assertSeeIn('@event-category', 'Soft Skill')
                ->assertSeeIn('@event-title', 'Webinar Komunitas Utama')
                ->assertSeeIn('@event-description', 'Deskripsi webinar komunitas utama.')
                ->assertSeeIn('@event-schedule', $main->start_at->locale('id')->translatedFormat('l, d F Y'))
                ->assertSeeIn('@event-schedule', $main->start_at->format('H:i').'–'.$main->end_at->format('H:i'))
                ->assertSeeIn('@event-info', 'Google Meet')
                ->assertSeeIn('@event-registration-closes', $main->registration_closes_at->locale('id')->translatedFormat('l, d F Y, H:i').' WIB')
                ->assertSeeIn('@event-quota', 'Terisi 1/4')
                ->assertPresent('@event-quota .progress-bar[style*="width: 25%"]')
                ->assertSeeIn('@event-organizer-link', 'Komunitas Karier Fulca')
                ->assertAttributeContains('@event-organizer-link', 'href', '/komunitas/'.$community->id)
                ->assertMissing('@other-events [dusk="event-card-'.$main->id.'"]');
            $this->assertSame(3, $this->countElements($browser, '[dusk="other-events"] [dusk^="event-card-"]'));
            $browser->shot('Fulca/sprint_2/TC.EventPublic.003-step1');

            $browser->visit('/kegiatan/'.$orgEvent->id)
                ->assertSeeIn('@event-organizer', 'Organisasi Karier Fulca')
                ->assertMissing('@event-organizer-link')
                ->assertMissing('@other-events')
                ->shot('Fulca/sprint_2/TC.EventPublic.003-step2');
        });
    }

    /**
     * Case ID  : TC.EventPublic.004
     * Test Case: Sembilan kondisi kotak aksi pendaftaran (RegistrationState).
     * Expected : Guest 'Masuk untuk mendaftar'; Admin/Super Admin 'Pendaftaran hanya untuk pengguna'; User 'Daftar'; User
     *            terdaftar badge 'Terdaftar' + 'Batalkan' + 'Gabung Sesi'; tombol nonaktif 'Kuota Penuh', 'Pendaftaran Ditutup',
     *            'Kegiatan Sudah Dimulai', 'Kegiatan Telah Berakhir', 'Kegiatan Dibatalkan'.
     */
    public function test_tc_event_public_004_sembilan_kondisi_kotak_aksi(): void
    {
        $admin = $this->makeAdmin();
        $user = $this->makeLearner();
        $registered = $this->makeLearner();
        $open = $this->event(['title' => 'Webinar Masih Buka', 'capacity' => 10], 2 * 1440, 120, $admin);
        $this->registerUser($registered, $open);
        $full = $this->event(['title' => 'Webinar Penuh', 'capacity' => 1], 2 * 1440, 120, $admin);
        $this->registerUser($this->makeUser(), $full);
        $blocked = [
            'Kuota Penuh' => $full,
            'Pendaftaran Ditutup' => $this->event(['title' => 'Webinar Ditutup', 'registration_closes_at' => now()->subHour()], 2 * 1440, 120, $admin),
            'Kegiatan Sudah Dimulai' => $this->event(['title' => 'Webinar Sudah Mulai'], -30, 120, $admin),
            'Kegiatan Telah Berakhir' => $this->event(['title' => 'Webinar Telah Berakhir'], -240, 120, $admin),
            'Kegiatan Dibatalkan' => $this->event(['title' => 'Webinar Batal', 'status' => EventStatus::Cancelled], 2 * 1440, 120, $admin),
        ];

        $this->browse(function (Browser $browser) use ($admin, $user, $registered, $open, $blocked) {
            // Langkah 1: (a) Guest, (b) Admin/Super Admin, (c) User belum daftar, (d) User terdaftar.
            $browser->visit('/kegiatan/'.$open->id)
                ->assertSeeIn('@event-login-button', 'Masuk untuk mendaftar')
                ->assertMissing('@event-register-button')
                ->shot('Fulca/sprint_2/TC.EventPublic.004-step1-guest');

            foreach (['admin' => $admin, 'superadmin' => $this->makeSuperAdmin()] as $label => $account) {
                $browser->loginAs($account)->visit('/kegiatan/'.$open->id)
                    ->assertSeeIn('@event-not-allowed', 'Pendaftaran hanya untuk pengguna')
                    ->assertMissing('@event-register-button')
                    ->shot('Fulca/sprint_2/TC.EventPublic.004-step1-'.$label);
            }

            $browser->loginAs($user)->visit('/kegiatan/'.$open->id)
                ->assertSeeIn('@event-register-button', 'Daftar')
                ->assertButtonEnabled('@event-register-button')
                ->shot('Fulca/sprint_2/TC.EventPublic.004-step1-user');

            $browser->loginAs($registered)->visit('/kegiatan/'.$open->id)
                ->assertSeeIn('@event-registered-badge', 'Terdaftar')
                ->assertSeeIn('@event-unregister-button', 'Batalkan')
                ->assertSeeIn('@event-join-button', 'Gabung Sesi')
                ->assertMissing('@event-register-button')
                ->shot('Fulca/sprint_2/TC.EventPublic.004-step1-terdaftar');

            // Langkah 2: lima kondisi terblokir untuk User belum daftar.
            $browser->loginAs($user);
            foreach ($blocked as $label => $event) {
                $browser->visit('/kegiatan/'.$event->id)
                    ->assertSeeIn('@event-blocked-button', $label)
                    ->assertButtonDisabled('@event-blocked-button')
                    ->assertMissing('@event-register-button')
                    ->shot('Fulca/sprint_2/TC.EventPublic.004-step2-'.str_replace(' ', '-', strtolower($label)));
            }
        });
    }

    /**
     * Case ID  : TC.EventPublic.005
     * Test Case: Section 'Kegiatan Mendatang' di landing page untuk kegiatan dalam 14 hari.
     * Expected : Maksimal 3 kegiatan terdekat dengan start_at <= 14 hari (H+20 tidak masuk); section hilang bila kosong.
     */
    public function test_tc_event_public_005_kegiatan_mendatang_landing(): void
    {
        $admin = $this->makeAdmin();
        $within = collect([1, 2, 3, 5])->map(fn (int $day) => $this->event(['title' => 'Webinar Landing H+'.$day], $day * 1440, 120, $admin));
        $far = $this->event(['title' => 'Webinar Landing H+20'], 20 * 1440, 120, $admin);

        $this->browse(function (Browser $browser) use ($within, $far) {
            $browser->visit('/')
                ->assertSeeIn('@upcoming-events', 'Kegiatan Mendatang');
            $this->assertSame(
                $within->take(3)->map(fn (CareerEvent $e) => 'event-card-'.$e->id)->all(),
                $this->cardOrder($browser, '[dusk="upcoming-events"]'),
            );
            $browser->assertDontSeeIn('@upcoming-events', 'Webinar Landing H+5')
                ->assertDontSeeIn('@upcoming-events', 'Webinar Landing H+20')
                ->shot('Fulca/sprint_2/TC.EventPublic.005-step1');

            CareerEvent::query()->whereIn('id', $within->pluck('id')->push($far->id))->delete();
            $browser->refresh()
                ->assertMissing('@upcoming-events')
                ->assertDontSee('Kegiatan Mendatang')
                ->shot('Fulca/sprint_2/TC.EventPublic.005-step1-kosong');
        });
    }

    /**
     * Case ID  : TC.EventPublic.006
     * Test Case: Akses publik kegiatan Draf atau sudah dihapus.
     * Expected : HTTP 404 untuk Guest maupun User.
     */
    public function test_tc_event_public_006_draf_dan_terhapus_404(): void
    {
        $admin = $this->makeAdmin();
        $draft = $this->event(['title' => 'Webinar Draf Rahasia', 'status' => EventStatus::Draft], 2 * 1440, 120, $admin);
        $deleted = $this->event(['title' => 'Webinar Terhapus Rahasia'], 2 * 1440, 120, $admin);
        $deleted->delete();

        $this->browse(function (Browser $browser) use ($draft, $deleted) {
            foreach (['guest' => null, 'user' => $this->makeLearner()] as $label => $account) {
                if ($account) {
                    $browser->loginAs($account);
                }
                foreach (['draf' => $draft, 'terhapus' => $deleted] as $kind => $event) {
                    $browser->visit('/kegiatan/'.$event->id)
                        ->assertSee('404')
                        ->assertDontSee($event->title)
                        ->shot('Fulca/sprint_2/TC.EventPublic.006-step1-'.$label.'-'.$kind);
                }
            }
        });
    }

    /**
     * Case ID  : TC.EventPublic.007
     * Test Case: Empty state /kegiatan (belum ada kegiatan vs filter tidak cocok).
     * Expected : 'Belum ada kegiatan mendatang' tanpa tombol reset; 'Kegiatan tidak ditemukan' dengan tombol reset.
     */
    public function test_tc_event_public_007_empty_state(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->visit('/kegiatan')
                ->assertSeeIn('@event-empty-state', 'Belum ada kegiatan mendatang')
                ->assertMissing('@event-filter-reset')
                ->shot('Fulca/sprint_2/TC.EventPublic.007-step1-kosong');

            $this->event(['title' => 'Webinar Ada Satu'], 2 * 1440, 120, $this->makeAdmin());
            $browser->visit('/kegiatan?search=KataTidakAda')
                ->assertSeeIn('@event-empty-state', 'Kegiatan tidak ditemukan')
                ->assertVisible('@event-filter-reset')
                ->assertDontSee('Server Error')
                ->shot('Fulca/sprint_2/TC.EventPublic.007-step1-filter');
        });
    }

    /**
     * Case ID  : TC.EventPublic.008
     * Test Case: Penyembunyian link meeting, anti-XSS deskripsi, dan detail kegiatan batal/berakhir.
     * Expected : 'https://zoom.us/j/rahasia999' tidak ada di HTML (Guest & User terdaftar) maupun toArray(); '<script>' tampil
     *            sebagai teks; detail cancelled/ended tetap terbuka dengan pemberitahuan masing-masing.
     */
    public function test_tc_event_public_008_link_meeting_tersembunyi_xss_dan_notice(): void
    {
        $admin = $this->makeAdmin();
        $secret = 'https://zoom.us/j/rahasia999';
        $event = $this->event(['title' => 'Webinar Rahasia Meeting', 'meeting_url' => $secret, 'description' => '<script>alert(1)</script>'], 2 * 1440, 120, $admin);
        $user = $this->makeLearner();
        $this->registerUser($user, $event);
        $cancelled = $this->event(['title' => 'Webinar Batal Info', 'status' => EventStatus::Cancelled], 2 * 1440, 120, $admin);
        $ended = $this->event(['title' => 'Webinar Berakhir Info'], -240, 120, $admin);

        $this->assertArrayNotHasKey('meeting_url', $event->fresh()->toArray(), 'meeting_url disembunyikan oleh $hidden.');

        $this->browse(function (Browser $browser) use ($user, $event, $secret, $cancelled, $ended) {
            // Langkah 1: Guest lalu User terdaftar.
            foreach (['guest' => null, 'user' => $user] as $label => $account) {
                if ($account) {
                    $browser->loginAs($account);
                }
                $browser->visit('/kegiatan');
                $this->assertStringNotContainsString($secret, $this->pageHtml($browser));
                $browser->visit('/kegiatan/'.$event->id)
                    ->assertSeeIn('@event-description', '<script>alert(1)</script>');
                $html = $this->pageHtml($browser);
                $this->assertStringNotContainsString($secret, $html);
                $this->assertStringNotContainsString('<script>alert(1)</script>', $html, 'Deskripsi di-escape.');
                $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
                $browser->shot('Fulca/sprint_2/TC.EventPublic.008-step1-'.$label);
            }
            // Peserta terdaftar: tombol Gabung Sesi belum aktif (> 15 menit sebelum mulai) dan tidak memuat link meeting.
            $browser->assertButtonDisabled('@event-join-button')
                ->assertSeeIn('@event-join-reason', '15 menit sebelum kegiatan dimulai');

            // Langkah 2: detail kegiatan batal & berakhir.
            $browser->visit('/kegiatan/'.$cancelled->id)
                ->assertSeeIn('@event-status-notice', 'Kegiatan ini dibatalkan oleh penyelenggara.')
                ->assertSeeIn('@event-title', 'Webinar Batal Info')
                ->shot('Fulca/sprint_2/TC.EventPublic.008-step2-batal');
            $browser->visit('/kegiatan/'.$ended->id)
                ->assertSeeIn('@event-status-notice', 'Kegiatan ini sudah berakhir.')
                ->assertSeeIn('@event-title', 'Webinar Berakhir Info')
                ->shot('Fulca/sprint_2/TC.EventPublic.008-step2-berakhir');
        });
    }
}
