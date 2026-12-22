<?php

namespace Tests\Browser\Fulca\sprint_2;

use App\Enums\EventStatus;
use App\Enums\RegistrationStatus;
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
 * PBI-20 — Mengubah kegiatan karir webinar (TC.EventUpdate.001–007).
 */
#[Group('fulca')]
#[Group('sprint2')]
class EventUpdateTest extends DuskTestCase
{
    use BuildsSprint2Data, CreatesTestUsers, DatabaseMigrations, FulcaSprint2Helpers, MakesUploadFiles, SendsRawRequests;

    /**
     * Simpan file sampul lokal asli di storage public/events (dihapus otomatis di tearDown).
     */
    private function storeCover(string $prefix, string $ext = 'png'): string
    {
        $path = 'events/'.$prefix.'-'.Str::lower(Str::random(6)).'.'.$ext;
        Storage::disk('public')->put($path, (string) file_get_contents($this->imageFile($ext)));

        return $path;
    }

    /**
     * Case ID  : TC.EventUpdate.001
     * Test Case: Form edit pre-filled, peringatan pendaftar aktif, dan pembaruan valid (kuota = pendaftar aktif).
     * Expected : Form terisi nilai lama; peringatan tidak ada pada event A (0 pendaftar) dan ada pada event B (3 pendaftar);
     *            update tersimpan, redirect ke detail dengan flash 'Kegiatan berhasil diperbarui.', admin_id tetap.
     * Catatan  : Peringatan "Ada 3 pendaftar..." pada event B baru terlihat setelah jadwal/status diubah di form
     *            (disembunyikan saat form baru dibuka); test memeriksa keduanya.
     */
    public function test_tc_event_update_001_prefilled_peringatan_dan_update_valid(): void
    {
        $admin = $this->makeAdmin();
        $eventA = $this->event(['title' => 'Webinar Tanpa Pendaftar', 'capacity' => 50], 2 * 1440, 120, $admin);
        $eventB = $this->event(['title' => 'Webinar Tiga Pendaftar', 'capacity' => 10, 'category' => 'softskill', 'platform' => 'zoom'], 3 * 1440, 120, $admin);
        foreach (range(1, 3) as $i) {
            $this->registerUser($this->makeUser(), $eventB);
        }

        $this->browse(function (Browser $browser) use ($admin, $eventA, $eventB) {
            // Langkah 1: form pre-filled + peringatan.
            $browser->loginAs($admin)
                ->visit('/admin/events/'.$eventA->id.'/edit')
                ->assertInputValue('@event-title-input', 'Webinar Tanpa Pendaftar')
                ->assertInputValue('@event-capacity-input', '50')
                ->assertInputValue('@event-start-input', $this->dt($eventA->start_at))
                ->assertInputValue('@event-end-input', $this->dt($eventA->end_at))
                ->assertMissing('@event-registrant-warning')
                ->shot('Fulca/sprint_2/TC.EventUpdate.001-step1-event-a');

            $browser->visit('/admin/events/'.$eventB->id.'/edit')
                ->assertInputValue('@event-title-input', 'Webinar Tiga Pendaftar')
                ->assertInputValue('@event-capacity-input', '10')
                ->assertSelected('@event-category-select', 'softskill')
                ->assertSelected('@event-platform-select', 'zoom')
                ->assertSelected('@event-status-select', 'published')
                ->assertInputValue('@event-meeting-url-input', $eventB->meeting_url)
                ->assertPresent('@event-registrant-warning');
            $this->setDateTime($browser, 'event-start-input', $eventB->start_at->copy()->addHour());
            $browser->waitFor('@event-registrant-warning')
                ->assertSeeIn('@event-registrant-warning', 'Ada 3 pendaftar. Pastikan mereka mengetahui perubahan ini.')
                ->shot('Fulca/sprint_2/TC.EventUpdate.001-step1-event-b');
            $this->setDateTime($browser, 'event-start-input', $eventB->start_at);

            // Langkah 2: ubah judul, link meeting, kuota = 3.
            $this->fillEventForm($browser, [
                'title' => 'Webinar Tiga Pendaftar (Diperbarui)',
                'meeting_url' => 'https://meet.google.com/new-link',
                'capacity' => '3',
            ]);
            $this->clickCentered($browser, '@event-submit');
            $browser->waitForLocation('/admin/events/'.$eventB->id)
                ->assertSee('Kegiatan berhasil diperbarui.')
                ->assertSee('Webinar Tiga Pendaftar (Diperbarui)')
                ->assertSeeIn('@event-remaining-seats', '0 kursi')
                ->shot('Fulca/sprint_2/TC.EventUpdate.001-step2');
        });

        $this->assertDatabaseHas('career_events', [
            'id' => $eventB->id,
            'title' => 'Webinar Tiga Pendaftar (Diperbarui)',
            'meeting_url' => 'https://meet.google.com/new-link',
            'capacity' => 3,
            'admin_id' => $admin->id,
        ]);
    }

    /**
     * Case ID  : TC.EventUpdate.002
     * Test Case: Pengelolaan file sampul saat update (tanpa ganti, unggah baru, pindah ke URL eksternal).
     * Expected : Tanpa ganti → path lama tetap & file ada; unggah baru → file baru tersimpan, file lama terhapus;
     *            pindah ke URL → thumbnail_url eksternal & file lokal sebelumnya terhapus.
     */
    public function test_tc_event_update_002_kelola_file_sampul(): void
    {
        $admin = $this->makeAdmin();
        $oldPath = $this->storeCover('old-cover');
        $event = $this->event(['title' => 'Webinar Sampul Lokal', 'thumbnail_url' => $oldPath], 2 * 1440, 120, $admin);
        $disk = Storage::disk('public');

        $this->browse(function (Browser $browser) use ($admin, $event, $oldPath, $disk) {
            // Langkah 1: simpan tanpa ganti sampul.
            $browser->loginAs($admin)->visit('/admin/events/'.$event->id.'/edit')
                ->assertInputValue('@event-thumbnail-url-input', '');
            $this->fillEventForm($browser, ['title' => 'Webinar Sampul Lokal v2']);
            $this->clickCentered($browser, '@event-submit');
            $browser->waitForLocation('/admin/events/'.$event->id)
                ->assertSee('Kegiatan berhasil diperbarui.')
                ->shot('Fulca/sprint_2/TC.EventUpdate.002-step1');
            $this->assertSame($oldPath, $event->fresh()->thumbnail_url);
            $this->assertTrue($disk->exists($oldPath), 'Sampul lama tetap ada.');

            // Langkah 2: unggah sampul baru (JPG).
            $browser->visit('/admin/events/'.$event->id.'/edit')
                ->attach('@event-thumbnail-input', $this->imageFile('jpg'));
            $this->clickCentered($browser, '@event-submit');
            $browser->waitForLocation('/admin/events/'.$event->id)
                ->assertSee('Kegiatan berhasil diperbarui.')
                ->shot('Fulca/sprint_2/TC.EventUpdate.002-step2');
            $newPath = (string) $event->fresh()->thumbnail_url;
            $this->assertNotSame($oldPath, $newPath);
            $this->assertStringStartsWith('events/', $newPath);
            $this->assertStringEndsWith('.jpg', $newPath);
            $this->assertTrue($disk->exists($newPath), 'Sampul baru tersimpan.');
            $this->assertFalse($disk->exists($oldPath), 'Sampul lama terhapus.');

            // Langkah 3: pindah ke URL eksternal.
            $browser->visit('/admin/events/'.$event->id.'/edit');
            $this->fillEventForm($browser, ['thumbnail_url' => 'https://example.com/banner.webp']);
            $this->clickCentered($browser, '@event-submit');
            $browser->waitForLocation('/admin/events/'.$event->id)
                ->assertSee('Kegiatan berhasil diperbarui.')
                ->shot('Fulca/sprint_2/TC.EventUpdate.002-step3');
            $this->assertSame('https://example.com/banner.webp', $event->fresh()->thumbnail_url);
            $this->assertFalse($disk->exists($newPath), 'Sampul lokal sebelumnya terhapus.');
        });
    }

    /**
     * Case ID  : TC.EventUpdate.003
     * Test Case: Edit deskripsi event yang sudah dimulai, pembatalan event, status Selesai setelah berakhir, akses Super Admin.
     * Expected : Deskripsi tersimpan tanpa ditolak after:now; status cancelled tersimpan dengan 2 registrasi utuh; status
     *            completed tersimpan untuk event yang sudah berakhir; Super Admin berhasil, admin_id tetap Admin A.
     */
    public function test_tc_event_update_003_edit_event_berjalan_batal_selesai_super_admin(): void
    {
        $admin = $this->makeAdmin();
        $ongoing = $this->event(['title' => 'Webinar Sedang Berjalan'], -60, 120, $admin);
        $withRegistrants = $this->event(['title' => 'Webinar Akan Dibatalkan'], 2 * 1440, 120, $admin);
        $registrations = [$this->registerUser($this->makeUser(), $withRegistrants), $this->registerUser($this->makeUser(), $withRegistrants)];
        $ended = $this->event(['title' => 'Webinar Sudah Selesai'], -240, 120, $admin);
        $forSuper = $this->event(['title' => 'Webinar Untuk Super Admin'], 4 * 1440, 120, $admin);

        $this->browse(function (Browser $browser) use ($admin, $ongoing, $withRegistrants, $ended, $forSuper) {
            // Langkah 1: edit deskripsi event yang sudah dimulai.
            $browser->loginAs($admin)->visit('/admin/events/'.$ongoing->id.'/edit');
            $this->fillEventForm($browser, ['description' => 'Deskripsi diperbarui saat kegiatan berjalan.']);
            $this->clickCentered($browser, '@event-submit');
            $browser->waitForLocation('/admin/events/'.$ongoing->id)
                ->assertSee('Kegiatan berhasil diperbarui.')
                ->assertSee('Deskripsi diperbarui saat kegiatan berjalan.')
                ->shot('Fulca/sprint_2/TC.EventUpdate.003-step1');

            // Langkah 2a: batalkan event yang punya 2 pendaftar.
            $browser->visit('/admin/events/'.$withRegistrants->id.'/edit');
            $this->fillEventForm($browser, ['status' => 'cancelled']);
            $browser->waitFor('@event-registrant-warning')
                ->assertSeeIn('@event-registrant-warning', 'Ada 2 pendaftar.');
            $this->clickCentered($browser, '@event-submit');
            $browser->waitForLocation('/admin/events/'.$withRegistrants->id)
                ->assertSee('Kegiatan berhasil diperbarui.')
                ->assertSeeIn('@event-status-badge', 'Dibatalkan')
                ->shot('Fulca/sprint_2/TC.EventUpdate.003-step2-dibatalkan');

            // Langkah 2b: status Selesai pada event yang sudah berakhir.
            $browser->visit('/admin/events/'.$ended->id.'/edit');
            $this->fillEventForm($browser, ['status' => 'completed']);
            $this->clickCentered($browser, '@event-submit');
            $browser->waitForLocation('/admin/events/'.$ended->id)
                ->assertSee('Kegiatan berhasil diperbarui.')
                ->assertSeeIn('@event-status-badge', 'Selesai')
                ->shot('Fulca/sprint_2/TC.EventUpdate.003-step2-selesai');

            // Langkah 3: Super Admin mengedit kegiatan Admin A.
            $browser->loginAs($this->makeSuperAdmin())->visit('/admin/events/'.$forSuper->id.'/edit');
            $this->fillEventForm($browser, ['title' => 'Webinar Untuk Super Admin (Edit SA)']);
            $this->clickCentered($browser, '@event-submit');
            $browser->waitForLocation('/admin/events/'.$forSuper->id)
                ->assertSee('Kegiatan berhasil diperbarui.')
                ->shot('Fulca/sprint_2/TC.EventUpdate.003-step3');
        });

        $this->assertDatabaseHas('career_events', ['id' => $ongoing->id, 'description' => 'Deskripsi diperbarui saat kegiatan berjalan.']);
        $this->assertSame($ongoing->start_at->format('Y-m-d H:i'), $ongoing->fresh()->start_at->format('Y-m-d H:i'));
        $this->assertSame(EventStatus::Cancelled, $withRegistrants->fresh()->status);
        foreach ($registrations as $registration) {
            $this->assertDatabaseHas('event_registrations', ['id' => $registration->id, 'status' => RegistrationStatus::Registered->value]);
        }
        $this->assertSame(EventStatus::Completed, $ended->fresh()->status);
        $this->assertDatabaseHas('career_events', ['id' => $forSuper->id, 'title' => 'Webinar Untuk Super Admin (Edit SA)', 'admin_id' => $admin->id]);
    }

    /**
     * Case ID  : TC.EventUpdate.004
     * Test Case: Penolakan kuota di bawah pendaftar aktif dan transisi status terlarang.
     * Expected : 'Kuota minimal 3 karena sudah ada 3 pendaftar.', 'Kegiatan tidak bisa dikembalikan ke Draf karena sudah ada
     *            3 pendaftar.', 'Status Selesai hanya bisa dipilih setelah waktu selesai kegiatan lewat.', 'Status kegiatan tidak valid.'
     * Catatan  : Nilai 'archived' tidak ada di pilihan select sehingga dikirim lewat PUT langsung.
     */
    public function test_tc_event_update_004_kuota_dan_transisi_status_ditolak(): void
    {
        $admin = $this->makeAdmin();
        $event = $this->event(['title' => 'Webinar Tiga Peserta Aktif', 'capacity' => 10], 2 * 1440, 120, $admin);
        foreach (range(1, 3) as $i) {
            $this->registerUser($this->makeUser(), $event);
        }

        $this->browse(function (Browser $browser) use ($admin, $event) {
            $edit = '/admin/events/'.$event->id.'/edit';

            $browser->loginAs($admin)->visit($edit)->disableHtmlValidation();
            $this->fillEventForm($browser, ['capacity' => '2']);
            $this->clickCentered($browser, '@event-submit');
            $browser->waitForText('Kuota minimal 3 karena sudah ada 3 pendaftar.')
                ->shot('Fulca/sprint_2/TC.EventUpdate.004-step1');

            $browser->visit($edit);
            $this->fillEventForm($browser, ['status' => 'draft']);
            $this->clickCentered($browser, '@event-submit');
            $browser->waitForText('Kegiatan tidak bisa dikembalikan ke Draf karena sudah ada 3 pendaftar.')
                ->shot('Fulca/sprint_2/TC.EventUpdate.004-step2-draf');

            $browser->visit($edit);
            $this->fillEventForm($browser, ['status' => 'completed']);
            $this->clickCentered($browser, '@event-submit');
            $browser->waitForText('Status Selesai hanya bisa dipilih setelah waktu selesai kegiatan lewat.')
                ->shot('Fulca/sprint_2/TC.EventUpdate.004-step2-selesai');

            $browser->visit($edit);
            $this->submitHiddenForm($browser, '/admin/events/'.$event->id, 'PUT', $this->eventPayloadFrom($event, ['status' => 'archived']));
            $browser->assertPathIs('/admin/events/'.$event->id.'/edit')
                ->assertSee('Status kegiatan tidak valid.')
                ->shot('Fulca/sprint_2/TC.EventUpdate.004-step2-archived');
        });

        $fresh = $event->fresh();
        $this->assertSame(10, $fresh->capacity);
        $this->assertSame(EventStatus::Published, $fresh->status);
    }

    /**
     * Case ID  : TC.EventUpdate.005
     * Test Case: Penolakan saat waktu mulai atau batas pendaftaran diubah ke waktu lampau.
     * Expected : 'Waktu mulai harus di masa depan.' / 'Batas pendaftaran harus di masa depan.'; data tidak berubah.
     */
    public function test_tc_event_update_005_jadwal_lampau_ditolak(): void
    {
        $admin = $this->makeAdmin();
        $event = $this->event(['title' => 'Webinar Jadwal Tetap', 'registration_closes_at' => now()->addDay()->startOfMinute()], 2 * 1440, 120, $admin);

        $this->browse(function (Browser $browser) use ($admin, $event) {
            $browser->loginAs($admin)->visit('/admin/events/'.$event->id.'/edit');
            $this->submitHiddenForm($browser, '/admin/events/'.$event->id, 'PUT', $this->eventPayloadFrom($event, ['start_at' => now()->subHour()]));
            $browser->assertPathIs('/admin/events/'.$event->id.'/edit')
                ->assertSee('Waktu mulai harus di masa depan.')
                ->shot('Fulca/sprint_2/TC.EventUpdate.005-step1-mulai');

            $this->submitHiddenForm($browser, '/admin/events/'.$event->id, 'PUT', $this->eventPayloadFrom($event, ['registration_closes_at' => now()->subHour()]));
            $browser->assertSee('Batas pendaftaran harus di masa depan.')
                ->shot('Fulca/sprint_2/TC.EventUpdate.005-step1-batas');
        });

        $fresh = $event->fresh();
        $this->assertSame($event->start_at->format('Y-m-d H:i'), $fresh->start_at->format('Y-m-d H:i'));
        $this->assertSame($event->registration_closes_at->format('Y-m-d H:i'), $fresh->registration_closes_at->format('Y-m-d H:i'));
    }

    /**
     * Case ID  : TC.EventUpdate.006
     * Test Case: RBAC update kegiatan oleh Admin lain, User, dan Guest.
     * Expected : Admin B & User 403 pada GET edit dan PUT; Guest dialihkan ke /login; data kegiatan Admin A tidak berubah.
     */
    public function test_tc_event_update_006_rbac_update(): void
    {
        $adminA = $this->makeAdmin();
        $event = $this->event(['title' => 'Webinar Milik Admin A'], 2 * 1440, 120, $adminA);
        $payload = $this->eventPayloadFrom($event, ['title' => 'Judul Diretas']);

        $this->browse(function (Browser $browser) use ($event, $payload) {
            foreach (['admin-b' => $this->makeAdmin(), 'user' => $this->makeLearner()] as $label => $account) {
                $browser->loginAs($account)
                    ->visit('/admin/events/'.$event->id.'/edit')
                    ->assertSee('403')
                    ->shot('Fulca/sprint_2/TC.EventUpdate.006-step1-'.$label.'-get')
                    ->visit('/');
                $this->submitHiddenForm($browser, '/admin/events/'.$event->id, 'PUT', $payload);
                $browser->assertSee('403')->shot('Fulca/sprint_2/TC.EventUpdate.006-step1-'.$label.'-put');
            }

            $browser->logout()
                ->visit('/admin/events/'.$event->id.'/edit')
                ->assertPathIs('/login')
                ->visit('/');
            $this->submitHiddenForm($browser, '/admin/events/'.$event->id, 'PUT', $payload);
            $browser->assertPathIs('/login')->shot('Fulca/sprint_2/TC.EventUpdate.006-step2-guest');
        });

        $this->assertDatabaseHas('career_events', ['id' => $event->id, 'title' => 'Webinar Milik Admin A', 'admin_id' => $adminA->id]);
    }

    /**
     * Case ID  : TC.EventUpdate.007
     * Test Case: Sampul baru tidak menjadi file yatim saat update gagal; sampul lama tetap utuh.
     * Expected : Update dengan file baru + kuota di bawah pendaftar aktif ditolak; tidak ada file baru di storage/public/events;
     *            sampul lama tetap terpasang dan filenya ada.
     * Catatan  : Status Sebagian — jalur rollback di dalam DB::transaction (blok catch menghapus file baru) hanya terpicu bila
     *            pendaftar bertambah di antara validasi dan commit; kondisi balapan ini tidak bisa dibuat dari browser.
     *            Di Dusk penolakan terjadi di FormRequest sebelum file disimpan. Jalur file-buangan diuji di Feature
     *            EventUpdateTest::test_failed_update_keeps_old_thumbnail_and_discards_new_upload.
     */
    public function test_tc_event_update_007_rollback_sampul_saat_gagal(): void
    {
        $admin = $this->makeAdmin();
        $oldPath = $this->storeCover('lama', 'jpg');
        $event = $this->event(['title' => 'Webinar Sampul Lama', 'thumbnail_url' => $oldPath, 'capacity' => 10], 2 * 1440, 120, $admin);
        foreach (range(1, 2) as $i) {
            $this->registerUser($this->makeUser(), $event);
        }
        $filesBefore = Storage::disk('public')->files('events');

        $this->browse(function (Browser $browser) use ($admin, $event) {
            $browser->loginAs($admin)
                ->visit('/admin/events/'.$event->id.'/edit')
                ->disableHtmlValidation()
                ->attach('@event-thumbnail-input', $this->imageFile('png'));
            $this->fillEventForm($browser, ['capacity' => '1']);
            $this->clickCentered($browser, '@event-submit');
            $browser->waitForText('Kuota minimal 2 karena sudah ada 2 pendaftar.')
                ->shot('Fulca/sprint_2/TC.EventUpdate.007-step1');
        });

        $this->assertSame($filesBefore, Storage::disk('public')->files('events'), 'Tidak ada file sampul baru yang tertinggal.');
        $this->assertSame($oldPath, $event->fresh()->thumbnail_url);
        $this->assertTrue(Storage::disk('public')->exists($oldPath), 'Sampul lama tetap utuh.');
        $this->assertSame(10, $event->fresh()->capacity);
    }
}
