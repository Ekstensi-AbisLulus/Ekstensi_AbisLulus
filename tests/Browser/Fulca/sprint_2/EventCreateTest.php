<?php

namespace Tests\Browser\Fulca\sprint_2;

use App\Enums\EventStatus;
use App\Models\CareerEvent;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Storage;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Concerns\BuildsSprint2Data;
use Tests\Browser\Concerns\CreatesTestUsers;
use Tests\Browser\Concerns\MakesUploadFiles;
use Tests\Browser\Concerns\SendsRawRequests;
use Tests\DuskTestCase;

/**
 * PBI-18 — Membuat kegiatan karir webinar (TC.EventCreate.001–007).
 */
#[Group('fulca')]
#[Group('sprint2')]
class EventCreateTest extends DuskTestCase
{
    use BuildsSprint2Data, CreatesTestUsers, DatabaseMigrations, FulcaSprint2Helpers, MakesUploadFiles, SendsRawRequests;

    /**
     * Case ID  : TC.EventCreate.001
     * Test Case: Buat webinar baru dengan unggah sampul lokal PNG 500 KB, tanpa batas kuota (WIB).
     * Expected : career_events tersimpan dengan admin_id = Admin login, capacity NULL, sampul di storage public/events,
     *            jam tepat 09:00–11:00 WIB besok; redirect /admin/events dengan flash 'Kegiatan berhasil ditambahkan.'
     */
    public function test_tc_event_create_001_buat_webinar_sampul_lokal_tanpa_kuota(): void
    {
        $admin = $this->makeAdmin();
        $start = now()->addDay()->setTime(9, 0);

        $this->browse(function (Browser $browser) use ($admin, $start) {
            // Langkah 1: buka form tambah.
            $browser->loginAs($admin)->visit('/admin/events');
            $this->clickCentered($browser, '@event-create-button');
            $browser->waitForLocation('/admin/events/create');
            foreach (['title-input', 'description-input', 'category-select', 'thumbnail-input', 'thumbnail-url-input', 'start-input',
                'end-input', 'registration-closes-input', 'platform-select', 'meeting-url-input', 'capacity-input', 'status-select'] as $field) {
                $browser->assertPresent('@event-'.$field);
            }
            $this->assertSame(['draft', 'published'], $browser->script(
                "return Array.from(document.querySelectorAll('[dusk=\"event-status-select\"] option')).map(o => o.value);"
            )[0]);
            $browser->shot('Fulca/sprint_2/TC.EventCreate.001-step1');

            // Langkah 2: isi data valid & simpan.
            $browser->attach('@event-thumbnail-input', $this->imageFile('png', 500));
            $this->fillEventForm($browser, [
                'title' => 'Webinar Strategi Lolos ATS',
                'description' => 'Membahas cara menyusun CV yang lolos Applicant Tracking System.',
                'category' => 'hardskill',
                'start_at' => $start,
                'end_at' => $start->copy()->setTime(11, 0),
                'platform' => 'zoom',
                'meeting_url' => 'https://zoom.us/j/123456',
                'capacity' => '',
                'status' => 'published',
            ]);
            $browser->shot('Fulca/sprint_2/TC.EventCreate.001-step2-form');
            $this->clickCentered($browser, '@event-submit');
            $browser->waitForLocation('/admin/events')
                ->assertSee('Kegiatan berhasil ditambahkan.')
                ->assertSee('Webinar Strategi Lolos ATS')
                ->shot('Fulca/sprint_2/TC.EventCreate.001-step2');
        });

        $event = CareerEvent::where('title', 'Webinar Strategi Lolos ATS')->firstOrFail();
        $this->assertSame($admin->id, $event->admin_id);
        $this->assertNull($event->capacity);
        $this->assertSame(EventStatus::Published, $event->status);
        $this->assertSame('https://zoom.us/j/123456', $event->meeting_url);
        $this->assertStringStartsWith('events/', (string) $event->thumbnail_url);
        $this->assertTrue(Storage::disk('public')->exists($event->thumbnail_url), 'File sampul ada di storage public/events.');
        $this->assertSame($start->format('Y-m-d').' 09:00', $event->start_at->format('Y-m-d H:i'));
        $this->assertSame($start->format('Y-m-d').' 11:00', $event->end_at->format('Y-m-d H:i'));
        $this->assertSame('Asia/Jakarta', $event->start_at->getTimezone()->getName());
    }

    /**
     * Case ID  : TC.EventCreate.002
     * Test Case: Sampul URL eksternal, kuota 1, batas pendaftaran = waktu mulai, status Draf; Super Admin judul 200 karakter.
     * Expected : Kegiatan Admin tersimpan (capacity 1, draft, thumbnail_url eksternal); kegiatan Super Admin tersimpan dengan
     *            admin_id Super Admin dan judul 200 karakter utuh.
     */
    public function test_tc_event_create_002_sampul_url_kuota_1_dan_super_admin(): void
    {
        $admin = $this->makeAdmin();
        $superAdmin = $this->makeSuperAdmin();
        $start = now()->addDays(3)->setTime(13, 0);
        $longTitle = 'W'.str_repeat('a', 199);

        $this->browse(function (Browser $browser) use ($admin, $superAdmin, $start, $longTitle) {
            $browser->loginAs($admin)->visit('/admin/events/create');
            $this->fillEventForm($browser, [
                'title' => 'Webinar Draf Kuota Satu',
                'description' => 'Deskripsi webinar draf.',
                'category' => 'softskill',
                'thumbnail_url' => 'https://example.com/cover.jpg',
                'start_at' => $start,
                'end_at' => $start->copy()->addHours(2),
                'registration_closes_at' => $start,
                'platform' => 'google_meet',
                'meeting_url' => 'https://meet.google.com/abc-defg-hij',
                'capacity' => '1',
                'status' => 'draft',
            ]);
            $this->clickCentered($browser, '@event-submit');
            $browser->waitForLocation('/admin/events')
                ->assertSee('Kegiatan berhasil ditambahkan.')
                ->shot('Fulca/sprint_2/TC.EventCreate.002-step1');

            // Langkah 2: Super Admin, judul tepat 200 karakter.
            $browser->loginAs($superAdmin)->visit('/admin/events/create');
            $this->fillEventForm($browser, [
                'title' => $longTitle,
                'description' => 'Deskripsi webinar Super Admin.',
                'category' => 'hardskill',
                'start_at' => $start->copy()->addDay(),
                'end_at' => $start->copy()->addDay()->addHours(2),
                'platform' => 'other',
                'meeting_url' => 'https://example.com/ruang-webinar',
                'status' => 'published',
            ]);
            $this->assertSame(200, mb_strlen($browser->value('@event-title-input')));
            $this->clickCentered($browser, '@event-submit');
            $browser->waitForLocation('/admin/events')
                ->assertSee('Kegiatan berhasil ditambahkan.')
                ->shot('Fulca/sprint_2/TC.EventCreate.002-step2');
        });

        $draft = CareerEvent::where('title', 'Webinar Draf Kuota Satu')->firstOrFail();
        $this->assertSame(1, $draft->capacity);
        $this->assertSame(EventStatus::Draft, $draft->status);
        $this->assertSame('https://example.com/cover.jpg', $draft->thumbnail_url);
        $this->assertSame($draft->start_at->format('Y-m-d H:i'), $draft->registration_closes_at->format('Y-m-d H:i'));

        $superEvent = CareerEvent::where('title', $longTitle)->firstOrFail();
        $this->assertSame($superAdmin->id, $superEvent->admin_id);
        $this->assertSame(200, mb_strlen($superEvent->title));
    }

    /**
     * Case ID  : TC.EventCreate.003
     * Test Case: Validasi field wajib kosong (termasuk spasi saja) dan judul 201 karakter.
     * Expected : Delapan pesan wajib berbahasa Indonesia; judul 201 karakter ditolak; tidak ada record baru.
     * Catatan  : Select Status tidak punya opsi kosong, sehingga status kosong dikirim lewat POST langsung.
     */
    public function test_tc_event_create_003_validasi_wajib_dan_judul_201(): void
    {
        $admin = $this->makeAdmin();

        $this->browse(function (Browser $browser) use ($admin) {
            // Langkah 1a: kosongkan semua field di browser (judul & deskripsi berisi spasi saja).
            $browser->loginAs($admin)
                ->visit('/admin/events/create')
                ->disableHtmlValidation()
                ->type('@event-title-input', '   ')
                ->type('@event-description-input', '   ');
            $this->clickCentered($browser, '@event-submit');
            $browser->waitForText('Judul kegiatan wajib diisi.')
                ->assertSee('Deskripsi kegiatan wajib diisi.')
                ->assertSee('Kategori wajib dipilih.')
                ->assertSee('Waktu mulai wajib diisi.')
                ->assertSee('Waktu selesai wajib diisi.')
                ->assertSee('Platform wajib dipilih.')
                ->assertSee('Link meeting wajib diisi.')
                ->shot('Fulca/sprint_2/TC.EventCreate.003-step1-browser');

            // Langkah 1b: seluruh field kosong termasuk status.
            $this->submitHiddenForm($browser, '/admin/events', 'POST', [
                'title' => ' ', 'description' => ' ', 'category' => '', 'start_at' => '', 'end_at' => '',
                'platform' => '', 'meeting_url' => ' ', 'status' => '',
            ]);
            $browser->assertPathIs('/admin/events/create')
                ->assertSee('Judul kegiatan wajib diisi.')
                ->assertSee('Status wajib dipilih.')
                ->shot('Fulca/sprint_2/TC.EventCreate.003-step1');

            // Langkah 2: judul 201 karakter.
            $this->submitHiddenForm($browser, '/admin/events', 'POST', $this->eventPayload(['title' => str_repeat('J', 201)]));
            $browser->assertPathIs('/admin/events/create')
                ->assertSee('Judul kegiatan maksimal 200 karakter.')
                ->shot('Fulca/sprint_2/TC.EventCreate.003-step2');
        });

        $this->assertDatabaseCount('career_events', 0);
    }

    /**
     * Case ID  : TC.EventCreate.004
     * Test Case: Validasi batas jadwal (start_at, end_at, registration_closes_at) berbasis WIB.
     * Expected : 'Waktu mulai harus di masa depan.', 'Waktu selesai harus setelah waktu mulai.',
     *            'Batas pendaftaran tidak boleh melewati waktu mulai.' / 'Batas pendaftaran harus di masa depan.'
     */
    public function test_tc_event_create_004_validasi_jadwal_wib(): void
    {
        $admin = $this->makeAdmin();
        $base = [
            'title' => 'Webinar Jadwal', 'description' => 'Uji jadwal.', 'category' => 'hardskill',
            'platform' => 'zoom', 'meeting_url' => 'https://zoom.us/j/123456', 'status' => 'published',
        ];

        $this->browse(function (Browser $browser) use ($admin, $base) {
            // Langkah 1: mulai 10 menit yang lalu (WIB).
            $past = now()->subMinutes(10);
            $browser->loginAs($admin)->visit('/admin/events/create')->disableHtmlValidation();
            $this->fillEventForm($browser, $base + ['start_at' => $past, 'end_at' => $past->copy()->addHours(2)]);
            $this->clickCentered($browser, '@event-submit');
            $browser->waitForText('Waktu mulai harus di masa depan.')
                ->shot('Fulca/sprint_2/TC.EventCreate.004-step1');

            // Langkah 2: selesai sama dengan mulai.
            $start = now()->addDays(2)->setTime(10, 0);
            $browser->disableHtmlValidation();
            $this->fillEventForm($browser, $base + ['start_at' => $start, 'end_at' => $start, 'registration_closes_at' => null]);
            $this->clickCentered($browser, '@event-submit');
            $browser->waitForText('Waktu selesai harus setelah waktu mulai.')
                ->shot('Fulca/sprint_2/TC.EventCreate.004-step2');

            // Langkah 3a: batas pendaftaran 1 menit setelah mulai.
            $browser->disableHtmlValidation();
            $this->fillEventForm($browser, $base + ['start_at' => $start, 'end_at' => $start->copy()->addHours(2), 'registration_closes_at' => $start->copy()->addMinute()]);
            $this->clickCentered($browser, '@event-submit');
            $browser->waitForText('Batas pendaftaran tidak boleh melewati waktu mulai.')
                ->shot('Fulca/sprint_2/TC.EventCreate.004-step3-lewat-mulai');

            // Langkah 3b: batas pendaftaran di masa lampau.
            $browser->disableHtmlValidation();
            $this->fillEventForm($browser, $base + ['start_at' => $start, 'end_at' => $start->copy()->addHours(2), 'registration_closes_at' => now()->subHour()]);
            $this->clickCentered($browser, '@event-submit');
            $browser->waitForText('Batas pendaftaran harus di masa depan.')
                ->shot('Fulca/sprint_2/TC.EventCreate.004-step3-lampau');
        });

        $this->assertDatabaseCount('career_events', 0);
    }

    /**
     * Case ID  : TC.EventCreate.005
     * Test Case: Validasi kuota (0, -1, 'abc'), status cancelled/completed, URL ftp, dan file sampul PDF / > 2 MB.
     * Expected : Pesan kuota, status, URL, dan file sesuai StoreEventRequest; tidak ada record baru.
     * Catatan  : Nilai yang dicegah elemen form (kuota 'abc', status di luar opsi) dikirim lewat POST langsung.
     *            Gambar besar memakai 3 MB (> 2048 KB) karena helper membuat ukuran dalam MB bulat.
     */
    public function test_tc_event_create_005_validasi_kuota_enum_url_file(): void
    {
        $admin = $this->makeAdmin();

        $this->browse(function (Browser $browser) use ($admin) {
            $browser->loginAs($admin)->visit('/admin/events/create');

            // Langkah 1: kuota, status, dan URL meeting.
            $this->submitHiddenForm($browser, '/admin/events', 'POST', $this->eventPayload([
                'capacity' => '0', 'status' => 'cancelled', 'meeting_url' => 'ftp://zoom.us/123',
            ]));
            $browser->assertSee('Kuota minimal 1. Kosongkan bila tanpa batas.')
                ->assertSee('Status kegiatan baru hanya boleh Draf atau Dipublikasikan.')
                ->assertSee('Link meeting harus berupa URL yang valid (http/https).')
                ->shot('Fulca/sprint_2/TC.EventCreate.005-step1-nol-cancelled-ftp');

            $this->submitHiddenForm($browser, '/admin/events', 'POST', $this->eventPayload(['capacity' => '-1', 'status' => 'completed']));
            $browser->assertSee('Kuota minimal 1. Kosongkan bila tanpa batas.')
                ->assertSee('Status kegiatan baru hanya boleh Draf atau Dipublikasikan.')
                ->shot('Fulca/sprint_2/TC.EventCreate.005-step1-minus-completed');

            $this->submitHiddenForm($browser, '/admin/events', 'POST', $this->eventPayload(['capacity' => 'abc']));
            $browser->assertSee('Kuota harus berupa bilangan bulat.')
                ->shot('Fulca/sprint_2/TC.EventCreate.005-step1-abc');

            // Langkah 2: file sampul PDF dan gambar > 2 MB lewat browser.
            $valid = [
                'title' => 'Webinar File Sampul', 'description' => 'Uji file.', 'category' => 'hardskill',
                'start_at' => now()->addDays(2)->setTime(9, 0), 'end_at' => now()->addDays(2)->setTime(11, 0),
                'platform' => 'zoom', 'meeting_url' => 'https://zoom.us/j/123456', 'status' => 'published',
            ];
            $browser->visit('/admin/events/create')->disableHtmlValidation()
                ->attach('@event-thumbnail-input', $this->nonImageFile('pdf'));
            $this->fillEventForm($browser, $valid);
            $this->clickCentered($browser, '@event-submit');
            $browser->waitForText('File sampul harus berupa gambar.')
                ->shot('Fulca/sprint_2/TC.EventCreate.005-step2-pdf');

            $browser->disableHtmlValidation()->attach('@event-thumbnail-input', $this->largeImageFile(3));
            $this->fillEventForm($browser, $valid);
            $this->clickCentered($browser, '@event-submit');
            $browser->waitForText('Ukuran gambar sampul maksimal 2 MB.')
                ->shot('Fulca/sprint_2/TC.EventCreate.005-step2-besar');
        });

        $this->assertDatabaseCount('career_events', 0);
    }

    /**
     * Case ID  : TC.EventCreate.006
     * Test Case: RBAC pembuatan kegiatan untuk User dan Guest.
     * Expected : User 403 pada GET create & POST store; Guest dialihkan ke /login; tidak ada kegiatan tersimpan.
     */
    public function test_tc_event_create_006_rbac_user_guest(): void
    {
        $user = $this->makeLearner();

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)
                ->visit('/admin/events/create')
                ->assertSee('403')
                ->shot('Fulca/sprint_2/TC.EventCreate.006-step1-user-get')
                ->visit('/');
            $this->submitHiddenForm($browser, '/admin/events', 'POST', $this->eventPayload());
            $browser->assertSee('403')->shot('Fulca/sprint_2/TC.EventCreate.006-step1-user-post');

            $browser->logout()
                ->visit('/admin/events/create')
                ->assertPathIs('/login')
                ->shot('Fulca/sprint_2/TC.EventCreate.006-step2-guest-get')
                ->visit('/');
            $this->submitHiddenForm($browser, '/admin/events', 'POST', $this->eventPayload());
            $browser->assertPathIs('/login')->shot('Fulca/sprint_2/TC.EventCreate.006-step2-guest-post');
        });

        $this->assertDatabaseCount('career_events', 0);
    }

    /**
     * Case ID  : TC.EventCreate.007
     * Test Case: Anti-spoofing admin_id saat membuat kegiatan.
     * Expected : Parameter admin_id = Admin B diabaikan; kegiatan tersimpan dengan admin_id = Admin A.
     */
    public function test_tc_event_create_007_anti_spoofing_admin_id(): void
    {
        $adminA = $this->makeAdmin();
        $adminB = $this->makeAdmin();

        $this->browse(function (Browser $browser) use ($adminA, $adminB) {
            $browser->loginAs($adminA)->visit('/admin/events/create');
            $this->submitHiddenForm($browser, '/admin/events', 'POST', $this->eventPayload([
                'title' => 'Webinar Anti Spoofing',
                'admin_id' => (string) $adminB->id,
            ]));
            $browser->assertPathIs('/admin/events')
                ->assertSee('Kegiatan berhasil ditambahkan.')
                ->assertSee('Webinar Anti Spoofing')
                ->shot('Fulca/sprint_2/TC.EventCreate.007-step1');
        });

        $this->assertDatabaseHas('career_events', ['title' => 'Webinar Anti Spoofing', 'admin_id' => $adminA->id]);
        $this->assertDatabaseMissing('career_events', ['admin_id' => $adminB->id]);
    }
}
