<?php

namespace Tests\Browser\Fulca\sprint_2;

use App\Enums\EventStatus;
use App\Enums\RegistrationStatus;
use App\Models\EventRegistration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Concerns\BuildsSprint2Data;
use Tests\Browser\Concerns\CreatesTestUsers;
use Tests\Browser\Concerns\MakesUploadFiles;
use Tests\Browser\Concerns\SendsRawRequests;
use Tests\DuskTestCase;

/**
 * PBI-21 — Menghapus kegiatan karir webinar (TC.EventDelete.001–006).
 */
#[Group('fulca')]
#[Group('sprint2')]
class EventDeleteTest extends DuskTestCase
{
    use BuildsSprint2Data, CreatesTestUsers, DatabaseMigrations, FulcaSprint2Helpers, MakesUploadFiles, SendsRawRequests;

    private function storeCover(string $prefix): string
    {
        $path = 'events/'.$prefix.'-'.Str::lower(Str::random(6)).'.png';
        Storage::disk('public')->put($path, (string) file_get_contents($this->imageFile('png')));

        return $path;
    }

    /**
     * Case ID  : TC.EventDelete.001
     * Test Case: Modal konfirmasi hapus dan tombol Batal di daftar & detail kegiatan.
     * Expected : Modal menampilkan nama kegiatan serta tombol 'Batal' & 'Hapus'; Batal menutup modal tanpa DELETE dan
     *            kegiatan tetap aktif (deleted_at NULL).
     */
    public function test_tc_event_delete_001_modal_konfirmasi_batal(): void
    {
        $admin = $this->makeAdmin();
        $event = $this->event(['title' => 'Webinar Boleh Dihapus', 'status' => EventStatus::Draft], 2 * 1440, 120, $admin);
        $modal = 'deleteEventModal-'.$event->id;

        $this->browse(function (Browser $browser) use ($admin, $event, $modal) {
            // Langkah 1: modal di daftar.
            $browser->loginAs($admin)->visit('/admin/events');
            $this->clickCentered($browser, '@event-delete-'.$event->id);
            $this->waitForModalShown($browser, $modal);
            $browser->assertSeeIn('@'.$modal, "Hapus kegiatan 'Webinar Boleh Dihapus'?")
                ->assertSeeIn('@'.$modal.'-cancel', 'Batal')
                ->assertSeeIn('@'.$modal.'-confirm', 'Hapus')
                ->shot('Fulca/sprint_2/TC.EventDelete.001-step1-daftar');

            // Langkah 2: Batal.
            $browser->click('@'.$modal.'-cancel');
            $this->waitForModalHidden($browser, $modal);
            $browser->assertPathIs('/admin/events')
                ->assertVisible('@event-row-'.$event->id)
                ->assertDontSee('Kegiatan berhasil dihapus.')
                ->shot('Fulca/sprint_2/TC.EventDelete.001-step2-daftar');

            // Modal di halaman detail.
            $browser->visit('/admin/events/'.$event->id);
            $this->clickCentered($browser, '@event-delete-button');
            $this->waitForModalShown($browser, 'deleteEventModal');
            $browser->assertSeeIn('@deleteEventModal', "Hapus kegiatan 'Webinar Boleh Dihapus'?")
                ->shot('Fulca/sprint_2/TC.EventDelete.001-step1-detail')
                ->click('@deleteEventModal-cancel');
            $this->waitForModalHidden($browser, 'deleteEventModal');
            $browser->assertPathIs('/admin/events/'.$event->id)
                ->shot('Fulca/sprint_2/TC.EventDelete.001-step2-detail');
        });

        $this->assertNull($event->fresh()->deleted_at);
    }

    /**
     * Case ID  : TC.EventDelete.002
     * Test Case: Soft delete kegiatan yang memenuhi syarat (cancelled, draft, completed, published berakhir, published
     *            0 pendaftar) dengan penjagaan registrasi, sampul, dan riwayat peserta.
     * Expected : deleted_at terisi, flash 'Kegiatan berhasil dihapus.', registrasi & file sampul tetap; kegiatan hilang dari
     *            daftar admin & halaman komunitas, /kegiatan/{event} 404, riwayat peserta tetap menampilkan kegiatan dengan
     *            badge 'Konten sudah dihapus' tanpa link meeting.
     */
    public function test_tc_event_delete_002_soft_delete_dan_jejak_riwayat(): void
    {
        $admin = $this->makeOrganizationAdmin([], ['organization_name' => 'Komunitas Webinar Fulca']);
        $participant = $this->makeLearner();
        $meeting = 'https://zoom.us/j/55566677788';

        $cancelled = $this->event(['title' => 'Webinar Dibatalkan Hapus', 'status' => EventStatus::Cancelled, 'thumbnail_url' => $this->storeCover('batal'), 'meeting_url' => $meeting], 2 * 1440, 120, $admin);
        $registration = $this->registerUser($participant, $cancelled);
        $this->registerUser($this->makeUser(), $cancelled);
        $others = [
            'draft' => $this->event(['title' => 'Webinar Draf Hapus', 'status' => EventStatus::Draft, 'thumbnail_url' => $this->storeCover('draf')], 3 * 1440, 120, $admin),
            'completed' => $this->event(['title' => 'Webinar Selesai Hapus', 'status' => EventStatus::Completed, 'thumbnail_url' => $this->storeCover('selesai')], -2 * 1440, 120, $admin),
            'berakhir' => $this->event(['title' => 'Webinar Berakhir Hapus', 'thumbnail_url' => $this->storeCover('berakhir')], -1440, 120, $admin),
            'nol-pendaftar' => $this->event(['title' => 'Webinar Nol Pendaftar Hapus', 'thumbnail_url' => $this->storeCover('nol')], 4 * 1440, 120, $admin),
        ];
        $this->registerUser($this->makeUser(), $others['berakhir'], RegistrationStatus::Attended);
        $all = ['cancelled' => $cancelled] + $others;
        $registrationsBefore = EventRegistration::count();

        $this->browse(function (Browser $browser) use ($admin, $participant, $cancelled, $others, $registration, $meeting) {
            $browser->visit('/komunitas/'.$admin->id)
                ->assertSeeIn('@community-events', 'Webinar Nol Pendaftar Hapus')
                ->shot('Fulca/sprint_2/TC.EventDelete.002-step2-komunitas-sebelum');

            // Langkah 1: hapus kegiatan cancelled lewat modal, lainnya lewat DELETE langsung.
            $modal = 'deleteEventModal-'.$cancelled->id;
            $browser->loginAs($admin)->visit('/admin/events');
            $this->clickCentered($browser, '@event-delete-'.$cancelled->id);
            $this->waitForModalShown($browser, $modal);
            $browser->clickAndWaitForReload('@'.$modal.'-confirm')
                ->assertPathIs('/admin/events')
                ->assertSee('Kegiatan berhasil dihapus.')
                ->assertMissing('@event-row-'.$cancelled->id)
                ->shot('Fulca/sprint_2/TC.EventDelete.002-step1-cancelled');

            foreach ($others as $label => $event) {
                $this->submitHiddenForm($browser, '/admin/events/'.$event->id, 'DELETE');
                $browser->assertPathIs('/admin/events')
                    ->assertSee('Kegiatan berhasil dihapus.')
                    ->assertMissing('@event-row-'.$event->id)
                    ->shot('Fulca/sprint_2/TC.EventDelete.002-step1-'.$label);
            }

            // Langkah 2: jejak setelah dihapus.
            $browser->assertDontSee('Webinar Dibatalkan Hapus')->assertDontSee('Webinar Nol Pendaftar Hapus');
            $browser->visit('/komunitas/'.$admin->id)
                ->assertDontSee('Webinar Nol Pendaftar Hapus')
                ->shot('Fulca/sprint_2/TC.EventDelete.002-step2-komunitas');
            $browser->visit('/kegiatan/'.$cancelled->id)
                ->assertSee('404')
                ->assertDontSee('Webinar Dibatalkan Hapus')
                ->shot('Fulca/sprint_2/TC.EventDelete.002-step2-publik-404');

            $row = '@registration-row-'.$registration->id;
            $browser->loginAs($participant)
                ->visit('/profil/riwayat/kegiatan')
                ->assertSeeIn($row, 'Webinar Dibatalkan Hapus')
                ->assertSeeIn($row.' [dusk="deleted-badge"]', 'Konten sudah dihapus')
                ->assertMissing($row.' [dusk="meeting-link"]')
                ->assertMissing($row.' [dusk="event-title-link"]');
            $this->assertStringNotContainsString($meeting, $this->pageHtml($browser));
            $browser->shot('Fulca/sprint_2/TC.EventDelete.002-step2-riwayat');
        });

        foreach ($all as $event) {
            $this->assertSoftDeleted('career_events', ['id' => $event->id]);
            $this->assertTrue(Storage::disk('public')->exists($event->thumbnail_url), "Sampul {$event->title} tetap ada.");
        }
        $this->assertSame($registrationsBefore, EventRegistration::count(), 'Baris registrasi tetap dipertahankan.');
    }

    /**
     * Case ID  : TC.EventDelete.003
     * Test Case: Penolakan hapus kegiatan published mendatang yang masih punya 2 pendaftar aktif.
     * Expected : Flash error 'Kegiatan masih memiliki 2 pendaftar. Ubah statusnya menjadi Dibatalkan terlebih dahulu.' dan
     *            deleted_at tetap NULL.
     * Catatan  : Modal tidak menampilkan tombol konfirmasi untuk kegiatan ini, sehingga DELETE dikirim langsung.
     */
    public function test_tc_event_delete_003_tolak_hapus_event_aktif_berpendaftar(): void
    {
        $admin = $this->makeAdmin();
        $event = $this->event(['title' => 'Webinar Aktif Berpendaftar'], 2 * 1440, 120, $admin);
        $this->registerUser($this->makeUser(), $event);
        $this->registerUser($this->makeUser(), $event);
        $modal = 'deleteEventModal-'.$event->id;

        $this->browse(function (Browser $browser) use ($admin, $event, $modal) {
            $browser->loginAs($admin)->visit('/admin/events');
            $this->clickCentered($browser, '@event-delete-'.$event->id);
            $this->waitForModalShown($browser, $modal);
            $browser->assertSeeIn('@'.$modal.'-blocked', 'Kegiatan masih memiliki 2 pendaftar.')
                ->assertMissing('@'.$modal.'-confirm')
                ->shot('Fulca/sprint_2/TC.EventDelete.003-step1-modal')
                ->click('@'.$modal.'-cancel');
            $this->waitForModalHidden($browser, $modal);

            $this->submitHiddenForm($browser, '/admin/events/'.$event->id, 'DELETE');
            $browser->assertPathIs('/admin/events')
                ->assertSee('Kegiatan masih memiliki 2 pendaftar. Ubah statusnya menjadi Dibatalkan terlebih dahulu.')
                ->assertVisible('@event-row-'.$event->id)
                ->shot('Fulca/sprint_2/TC.EventDelete.003-step1');
        });

        $this->assertNull($event->fresh()->deleted_at);
    }

    /**
     * Case ID  : TC.EventDelete.004
     * Test Case: RBAC hapus kegiatan draf Admin A oleh Admin B, User, Guest, dan Super Admin.
     * Expected : Admin B & User 403 dan kegiatan tetap aktif; Guest ke /login; Super Admin berhasil soft delete dengan flash.
     */
    public function test_tc_event_delete_004_rbac_delete_dan_super_admin(): void
    {
        $adminA = $this->makeAdmin();
        $event = $this->event(['title' => 'Webinar Draf Admin A', 'status' => EventStatus::Draft], 2 * 1440, 120, $adminA);

        $this->browse(function (Browser $browser) use ($event) {
            foreach (['admin-b' => $this->makeAdmin(), 'user' => $this->makeLearner()] as $label => $account) {
                $browser->loginAs($account)->visit('/');
                $this->submitHiddenForm($browser, '/admin/events/'.$event->id, 'DELETE');
                $browser->assertSee('403')->shot('Fulca/sprint_2/TC.EventDelete.004-step1-'.$label);
                $this->assertNull($event->fresh()->deleted_at);
            }

            $browser->logout()->visit('/');
            $this->submitHiddenForm($browser, '/admin/events/'.$event->id, 'DELETE');
            $browser->assertPathIs('/login')->shot('Fulca/sprint_2/TC.EventDelete.004-step1-guest');
            $this->assertNull($event->fresh()->deleted_at);

            $browser->loginAs($this->makeSuperAdmin())->visit('/admin/events');
            $this->submitHiddenForm($browser, '/admin/events/'.$event->id, 'DELETE');
            $browser->assertPathIs('/admin/events')
                ->assertSee('Kegiatan berhasil dihapus.')
                ->shot('Fulca/sprint_2/TC.EventDelete.004-step2-superadmin');
        });

        $this->assertSoftDeleted('career_events', ['id' => $event->id]);
    }

    /**
     * Case ID  : TC.EventDelete.005
     * Test Case: Penghapusan ulang kegiatan yang sudah di-soft-delete.
     * Expected : HTTP 404 lewat route model binding, bukan error 500.
     */
    public function test_tc_event_delete_005_hapus_ulang_404(): void
    {
        $admin = $this->makeAdmin();
        $event = $this->event(['title' => 'Webinar Sudah Terhapus', 'status' => EventStatus::Draft], 2 * 1440, 120, $admin);
        $event->delete();

        $this->browse(function (Browser $browser) use ($admin, $event) {
            $browser->loginAs($admin)->visit('/admin/events');
            $this->submitHiddenForm($browser, '/admin/events/'.$event->id, 'DELETE');
            $browser->assertSee('404')
                ->assertDontSee('Server Error')
                ->shot('Fulca/sprint_2/TC.EventDelete.005-step1');
        });

        $this->assertSoftDeleted('career_events', ['id' => $event->id]);
    }

    /**
     * Case ID  : TC.EventDelete.006
     * Test Case: Hapus kegiatan published mendatang yang seluruh (3) pendaftarnya sudah membatalkan.
     * Expected : activeRegistrations = 0 sehingga kegiatan berhasil di-soft-delete dan 3 baris cancelled tetap ada.
     */
    public function test_tc_event_delete_006_hapus_setelah_semua_batal(): void
    {
        $admin = $this->makeAdmin();
        $event = $this->event(['title' => 'Webinar Semua Batal'], 2 * 1440, 120, $admin);
        foreach (range(1, 3) as $i) {
            $this->registerUser($this->makeUser(), $event, RegistrationStatus::Cancelled);
        }
        $modal = 'deleteEventModal-'.$event->id;

        $this->browse(function (Browser $browser) use ($admin, $event, $modal) {
            $browser->loginAs($admin)->visit('/admin/events')
                ->assertSeeIn('@event-participants-count-'.$event->id, '0/100');
            $this->clickCentered($browser, '@event-delete-'.$event->id);
            $this->waitForModalShown($browser, $modal);
            $browser->assertMissing('@'.$modal.'-blocked')
                ->clickAndWaitForReload('@'.$modal.'-confirm')
                ->assertSee('Kegiatan berhasil dihapus.')
                ->assertMissing('@event-row-'.$event->id)
                ->shot('Fulca/sprint_2/TC.EventDelete.006-step1');
        });

        $this->assertSoftDeleted('career_events', ['id' => $event->id]);
        $this->assertSame(3, EventRegistration::where('event_id', $event->id)->where('status', RegistrationStatus::Cancelled)->count());
    }
}
