<?php

namespace Tests\Browser\Fulca\sprint_2;

use App\Enums\EventStatus;
use App\Enums\RegistrationStatus;
use App\Models\EventRegistration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Concerns\BuildsSprint2Data;
use Tests\Browser\Concerns\CreatesTestUsers;
use Tests\Browser\Concerns\SendsRawRequests;
use Tests\DuskTestCase;

/**
 * SCRUM-45 — Mendaftar, membatalkan, dan bergabung ke sesi kegiatan (TC.EventReg.001–008).
 */
#[Group('fulca')]
#[Group('sprint2')]
class EventRegistrationTest extends DuskTestCase
{
    use BuildsSprint2Data, CreatesTestUsers, DatabaseMigrations, FulcaSprint2Helpers, SendsRawRequests;

    /**
     * Case ID  : TC.EventReg.001
     * Test Case: Pendaftaran valid oleh pengguna dan ketercatatan di Riwayat Kegiatan.
     * Expected : Baris event_registrations berstatus registered & registered_at terisi; flash 'Berhasil mendaftar. Kegiatan
     *            sudah masuk ke riwayatmu.'; kotak aksi menampilkan 'Terdaftar' + 'Batalkan' + 'Gabung Sesi'; riwayat memuat
     *            kegiatan bertautan ke detail tanpa URL meeting mentah.
     */
    public function test_tc_event_reg_001_daftar_valid_dan_riwayat(): void
    {
        $admin = $this->makeAdmin();
        $meeting = 'https://zoom.us/j/11122233344';
        $event = $this->event(['title' => 'Webinar Pendaftaran Valid', 'capacity' => 10, 'meeting_url' => $meeting], 2 * 1440, 120, $admin);
        $user = $this->makeLearner();

        $this->browse(function (Browser $browser) use ($user, $event, $meeting) {
            // Langkah 1: klik Daftar.
            $browser->loginAs($user)->visit('/kegiatan/'.$event->id)
                ->assertSeeIn('@event-quota', 'Terisi 0/10');
            $this->clickCentered($browser, '@event-register-button');
            $browser->waitForText('Berhasil mendaftar. Kegiatan sudah masuk ke riwayatmu.')
                ->assertPathIs('/kegiatan/'.$event->id)
                ->assertSeeIn('@event-registered-badge', 'Terdaftar')
                ->assertSeeIn('@event-unregister-button', 'Batalkan')
                ->assertSeeIn('@event-join-button', 'Gabung Sesi')
                ->assertSeeIn('@event-quota', 'Terisi 1/10')
                ->shot('Fulca/sprint_2/TC.EventReg.001-step1');

            $registration = EventRegistration::where('user_id', $user->id)->where('event_id', $event->id)->firstOrFail();
            $this->assertSame(RegistrationStatus::Registered, $registration->status);
            $this->assertNotNull($registration->registered_at);

            // Langkah 2: riwayat kegiatan.
            $row = '@registration-row-'.$registration->id;
            $browser->visit('/profil/riwayat/kegiatan')
                ->assertSeeIn($row, 'Webinar Pendaftaran Valid')
                ->assertAttributeContains($row.' [dusk="event-title-link"]', 'href', '/kegiatan/'.$event->id)
                ->assertAttributeContains($row.' [dusk="meeting-link"]', 'href', '/kegiatan/'.$event->id.'/gabung');
            $this->assertStringNotContainsString($meeting, $this->pageHtml($browser));
            $browser->shot('Fulca/sprint_2/TC.EventReg.001-step2');
        });
    }

    /**
     * Case ID  : TC.EventReg.002
     * Test Case: Pembatalan sebelum kegiatan dimulai melepas kursi; User B mengambil kursi tersebut.
     * Expected : Status cancelled & cancelled_at terisi, flash 'Pendaftaran berhasil dibatalkan.', kuota 0/1; User B melihat
     *            tombol 'Daftar' aktif dan berhasil mendaftar.
     */
    public function test_tc_event_reg_002_batal_lepas_kursi_user_b_daftar(): void
    {
        $admin = $this->makeAdmin();
        $event = $this->event(['title' => 'Webinar Satu Kursi', 'capacity' => 1], 2 * 1440, 120, $admin);
        $userA = $this->makeLearner();
        $userB = $this->makeLearner();
        $registration = $this->registerUser($userA, $event);

        $this->browse(function (Browser $browser) use ($userA, $userB, $event, $registration) {
            // Langkah 1: User A membatalkan lewat modal.
            $browser->loginAs($userA)->visit('/kegiatan/'.$event->id)
                ->assertSeeIn('@event-quota', 'Terisi 1/1');
            $this->clickCentered($browser, '@event-unregister-button');
            $this->waitForModalShown($browser, 'cancel-registration-modal');
            $browser->assertSeeIn('@cancel-registration-modal', "Batalkan pendaftaranmu di kegiatan 'Webinar Satu Kursi'?")
                ->shot('Fulca/sprint_2/TC.EventReg.002-step1-modal')
                ->clickAndWaitForReload('@cancel-registration-confirm')
                ->assertSee('Pendaftaran berhasil dibatalkan.')
                ->assertSeeIn('@event-quota', 'Terisi 0/1')
                ->assertVisible('@event-register-button')
                ->shot('Fulca/sprint_2/TC.EventReg.002-step1');

            $fresh = $registration->fresh();
            $this->assertSame(RegistrationStatus::Cancelled, $fresh->status);
            $this->assertNotNull($fresh->cancelled_at);

            // Langkah 2: User B mengambil kursi.
            $browser->loginAs($userB)->visit('/kegiatan/'.$event->id)
                ->assertButtonEnabled('@event-register-button');
            $this->clickCentered($browser, '@event-register-button');
            $browser->waitForText('Berhasil mendaftar. Kegiatan sudah masuk ke riwayatmu.')
                ->assertSeeIn('@event-quota', 'Terisi 1/1')
                ->shot('Fulca/sprint_2/TC.EventReg.002-step2');
        });

        $this->assertDatabaseHas('event_registrations', ['user_id' => $userB->id, 'event_id' => $event->id, 'status' => RegistrationStatus::Registered->value]);
        $this->assertSame(1, $event->activeRegistrations()->count());
    }

    /**
     * Case ID  : TC.EventReg.003
     * Test Case: Gabung Sesi pada jendela waktu valid (T-15 menit s.d. berlangsung).
     * Expected : Tombol 'Gabung Sesi' aktif mengarah ke /kegiatan/{event}/gabung (bukan URL meeting); saat berlangsung tombol
     *            'Batalkan' hilang; /gabung mengisi joined_at pada akses pertama lalu mengalihkan ke meeting_url.
     * Catatan  : Waktu server tidak bisa dibekukan, jadi "tepat T-15" diuji dengan kegiatan yang mulai 14 menit lagi
     *            (jendela gabung sudah terbuka). meeting_url diarahkan ke halaman lokal (/tentang?sesi=...) agar tujuan
     *            pengalihan bisa diperiksa tanpa membuka Zoom/Meet. Tombol membuka tab baru, sehingga href diperiksa lalu
     *            /gabung dibuka langsung.
     */
    public function test_tc_event_reg_003_gabung_sesi_dalam_jendela(): void
    {
        $admin = $this->makeAdmin();
        $user = $this->makeLearner();
        $soon = $this->event(['title' => 'Webinar T Minus Lima Belas', 'meeting_url' => $this->localMeetingUrl('fulca-soon')], 14, 60, $admin);
        $ongoing = $this->event(['title' => 'Webinar Sedang Berlangsung', 'meeting_url' => $this->localMeetingUrl('fulca-live')], -10, 60, $admin);
        $soonRegistration = $this->registerUser($user, $soon);
        $ongoingRegistration = $this->registerUser($user, $ongoing);

        $this->browse(function (Browser $browser) use ($user, $soon, $ongoing, $soonRegistration, $ongoingRegistration) {
            // Langkah 1a: T-15 menit.
            $browser->loginAs($user)->visit('/kegiatan/'.$soon->id)
                ->assertSeeIn('@event-join-button', 'Gabung Sesi')
                ->assertAttributeContains('@event-join-button', 'href', '/kegiatan/'.$soon->id.'/gabung')
                ->assertAttribute('@event-join-button', 'target', '_blank')
                ->assertVisible('@event-unregister-button');
            $this->assertStringNotContainsString('sesi=fulca-soon', $this->pageHtml($browser));
            $browser->shot('Fulca/sprint_2/TC.EventReg.003-step1-t15');

            // Langkah 2a: /gabung → joined_at terisi & dialihkan ke meeting_url.
            $browser->visit('/kegiatan/'.$soon->id.'/gabung')
                ->assertPathIs('/tentang')
                ->assertQueryStringHas('sesi', 'fulca-soon')
                ->shot('Fulca/sprint_2/TC.EventReg.003-step2-t15');
            $joinedAt = $soonRegistration->fresh()->joined_at;
            $this->assertNotNull($joinedAt);

            $browser->pause(1100)->visit('/kegiatan/'.$soon->id.'/gabung')->assertQueryStringHas('sesi', 'fulca-soon');
            $this->assertTrue($joinedAt->equalTo($soonRegistration->fresh()->joined_at), 'joined_at hanya diisi pada akses pertama.');

            // Langkah 1b & 2b: kegiatan sedang berlangsung.
            $browser->visit('/kegiatan/'.$ongoing->id)
                ->assertAttributeContains('@event-join-button', 'href', '/kegiatan/'.$ongoing->id.'/gabung')
                ->assertMissing('@event-unregister-button')
                ->shot('Fulca/sprint_2/TC.EventReg.003-step1-berlangsung')
                ->visit('/kegiatan/'.$ongoing->id.'/gabung')
                ->assertPathIs('/tentang')
                ->assertQueryStringHas('sesi', 'fulca-live')
                ->shot('Fulca/sprint_2/TC.EventReg.003-step2-berlangsung');
            $this->assertNotNull($ongoingRegistration->fresh()->joined_at);
        });
    }

    /**
     * Case ID  : TC.EventReg.004
     * Test Case: Penolakan pendaftaran pada kondisi tidak valid (draft, duplikat, penuh, tutup, mulai, berakhir, batal).
     * Expected : Draft 404; kondisi lain dialihkan ke detail dengan flash RegistrationState::rejectionMessage() tanpa baris baru.
     */
    public function test_tc_event_reg_004_tolak_daftar_tidak_valid(): void
    {
        $admin = $this->makeAdmin();
        $user = $this->makeLearner();
        $draft = $this->event(['title' => 'Webinar Draf Daftar', 'status' => EventStatus::Draft], 2 * 1440, 120, $admin);
        $duplicate = $this->event(['title' => 'Webinar Duplikat'], 2 * 1440, 120, $admin);
        $this->registerUser($user, $duplicate);
        $full = $this->event(['title' => 'Webinar Penuh Daftar', 'capacity' => 1], 2 * 1440, 120, $admin);
        $this->registerUser($this->makeUser(), $full);
        $cases = [
            'duplikat' => [$duplicate, 'Kamu sudah terdaftar di kegiatan ini.'],
            'penuh' => [$full, 'Kuota kegiatan sudah penuh.'],
            'tutup' => [$this->event(['title' => 'Webinar Tutup Daftar', 'registration_closes_at' => now()->subHour()], 2 * 1440, 120, $admin), 'Pendaftaran kegiatan ini sudah ditutup.'],
            'mulai' => [$this->event(['title' => 'Webinar Mulai Daftar'], -30, 120, $admin), 'Kegiatan sudah dimulai, pendaftaran ditutup.'],
            'berakhir' => [$this->event(['title' => 'Webinar Berakhir Daftar'], -240, 120, $admin), 'Kegiatan sudah berakhir.'],
            'batal' => [$this->event(['title' => 'Webinar Batal Daftar', 'status' => EventStatus::Cancelled], 2 * 1440, 120, $admin), 'Kegiatan ini dibatalkan oleh penyelenggara.'],
        ];
        $before = EventRegistration::count();

        $this->browse(function (Browser $browser) use ($user, $draft, $cases) {
            // Langkah 1: draft → 404.
            $browser->loginAs($user)->visit('/');
            $this->submitHiddenForm($browser, '/kegiatan/'.$draft->id.'/daftar', 'POST');
            $browser->assertSee('404')->shot('Fulca/sprint_2/TC.EventReg.004-step1');

            // Langkah 2: enam kondisi ditolak.
            foreach ($cases as $label => [$event, $message]) {
                $browser->visit('/kegiatan/'.$event->id);
                $this->submitHiddenForm($browser, '/kegiatan/'.$event->id.'/daftar', 'POST');
                $browser->assertPathIs('/kegiatan/'.$event->id)
                    ->assertSeeIn('.alert-danger', $message)
                    ->assertDontSee('Berhasil mendaftar.')
                    ->shot('Fulca/sprint_2/TC.EventReg.004-step2-'.$label);
            }
        });

        $this->assertSame($before, EventRegistration::count(), 'Tidak ada baris registrasi baru.');
    }

    /**
     * Case ID  : TC.EventReg.005
     * Test Case: Penolakan pembatalan setelah kegiatan dimulai, tanpa pendaftaran aktif, atau milik pengguna lain.
     * Expected : 'Pendaftaran tidak dapat dibatalkan karena kegiatan sudah dimulai.' (status tetap registered);
     *            'Kamu tidak memiliki pendaftaran aktif di kegiatan ini.' untuk User B dan pembatalan ulang; data User A utuh.
     */
    public function test_tc_event_reg_005_tolak_batal(): void
    {
        $admin = $this->makeAdmin();
        $userA = $this->makeLearner();
        $userB = $this->makeLearner();
        $started = $this->event(['title' => 'Webinar Sudah Dimulai Batal'], -10, 120, $admin);
        $startedRegistration = $this->registerUser($userA, $started);
        $upcoming = $this->event(['title' => 'Webinar Mendatang Batal'], 2 * 1440, 120, $admin);
        $upcomingRegistration = $this->registerUser($userA, $upcoming);
        $alreadyCancelled = $this->event(['title' => 'Webinar Sudah Dibatalkan User'], 2 * 1440, 120, $admin);
        $cancelledRegistration = $this->registerUser($userA, $alreadyCancelled, RegistrationStatus::Cancelled);

        $this->browse(function (Browser $browser) use ($userA, $userB, $started, $upcoming, $alreadyCancelled) {
            // Langkah 1: kegiatan sudah dimulai.
            $browser->loginAs($userA)->visit('/kegiatan/'.$started->id)
                ->assertMissing('@event-unregister-button');
            $this->submitHiddenForm($browser, '/kegiatan/'.$started->id.'/daftar', 'DELETE');
            $browser->assertPathIs('/kegiatan/'.$started->id)
                ->assertSee('Pendaftaran tidak dapat dibatalkan karena kegiatan sudah dimulai.')
                ->shot('Fulca/sprint_2/TC.EventReg.005-step1');

            // Langkah 2: User B tanpa pendaftaran, dan User A membatalkan ulang.
            $browser->loginAs($userB)->visit('/kegiatan/'.$upcoming->id);
            $this->submitHiddenForm($browser, '/kegiatan/'.$upcoming->id.'/daftar', 'DELETE');
            $browser->assertSee('Kamu tidak memiliki pendaftaran aktif di kegiatan ini.')
                ->shot('Fulca/sprint_2/TC.EventReg.005-step2-user-b');

            $browser->loginAs($userA)->visit('/kegiatan/'.$alreadyCancelled->id);
            $this->submitHiddenForm($browser, '/kegiatan/'.$alreadyCancelled->id.'/daftar', 'DELETE');
            $browser->assertSee('Kamu tidak memiliki pendaftaran aktif di kegiatan ini.')
                ->shot('Fulca/sprint_2/TC.EventReg.005-step2-batal-ulang');
        });

        $this->assertSame(RegistrationStatus::Registered, $startedRegistration->fresh()->status);
        $this->assertSame(RegistrationStatus::Registered, $upcomingRegistration->fresh()->status);
        $this->assertNull($upcomingRegistration->fresh()->cancelled_at);
        $this->assertSame(RegistrationStatus::Cancelled, $cancelledRegistration->fresh()->status);
    }

    /**
     * Case ID  : TC.EventReg.006
     * Test Case: Penolakan Gabung Sesi di luar jendela waktu, event batal/berakhir, non-peserta, dan RBAC.
     * Expected : Peserta ditolak dengan pesan jadwal buka / 'Kegiatan ini dibatalkan oleh penyelenggara.' / 'Kegiatan sudah
     *            berakhir.' (joined_at tetap NULL); non-peserta & peserta cancelled 'Kamu belum terdaftar di kegiatan ini.';
     *            Guest ke /login; Admin & Super Admin 403 pada POST/DELETE /daftar dan GET /gabung.
     * Catatan  : "T-16 menit" diuji dengan kegiatan yang mulai 17 menit lagi (memberi ruang durasi test).
     */
    public function test_tc_event_reg_006_tolak_gabung_dan_rbac(): void
    {
        $admin = $this->makeAdmin();
        $participant = $this->makeLearner();
        $notYet = $this->event(['title' => 'Webinar Belum Dibuka', 'meeting_url' => $this->localMeetingUrl('fulca-belum')], 17, 60, $admin);
        $cancelled = $this->event(['title' => 'Webinar Batal Gabung', 'status' => EventStatus::Cancelled, 'meeting_url' => $this->localMeetingUrl('fulca-batal')], 10, 60, $admin);
        $ended = $this->event(['title' => 'Webinar Berakhir Gabung', 'meeting_url' => $this->localMeetingUrl('fulca-akhir')], -120, 60, $admin);
        $open = $this->event(['title' => 'Webinar Terbuka Gabung', 'meeting_url' => $this->localMeetingUrl('fulca-buka')], -5, 60, $admin);
        $registrations = [
            $this->registerUser($participant, $notYet),
            $this->registerUser($participant, $cancelled),
            $this->registerUser($participant, $ended),
        ];
        $cancelledParticipant = $this->makeLearner();
        $this->registerUser($cancelledParticipant, $open, RegistrationStatus::Cancelled);

        $this->browse(function (Browser $browser) use ($participant, $notYet, $cancelled, $ended, $open, $cancelledParticipant) {
            // Langkah 1: peserta di luar jendela, event batal, event berakhir.
            $browser->loginAs($participant);
            $rejections = [
                'belum-dibuka' => [$notYet, 'Link dapat dibuka 15 menit sebelum kegiatan dimulai'],
                'batal' => [$cancelled, 'Kegiatan ini dibatalkan oleh penyelenggara.'],
                'berakhir' => [$ended, 'Kegiatan sudah berakhir.'],
            ];
            foreach ($rejections as $label => [$event, $message]) {
                $browser->visit('/kegiatan/'.$event->id.'/gabung')
                    ->assertPathIs('/kegiatan/'.$event->id)
                    ->assertSeeIn('.alert-danger', $message)
                    ->shot('Fulca/sprint_2/TC.EventReg.006-step1-'.$label);
            }

            // Langkah 2: non-peserta & peserta cancelled.
            foreach (['non-peserta' => $this->makeLearner(), 'peserta-batal' => $cancelledParticipant] as $label => $account) {
                $browser->loginAs($account)
                    ->visit('/kegiatan/'.$open->id.'/gabung')
                    ->assertPathIs('/kegiatan/'.$open->id)
                    ->assertSee('Kamu belum terdaftar di kegiatan ini.')
                    ->shot('Fulca/sprint_2/TC.EventReg.006-step2-'.$label);
            }

            // Langkah 3: Guest, Admin, Super Admin.
            $browser->logout()->visit('/kegiatan/'.$open->id);
            foreach (['POST' => '/daftar', 'DELETE' => '/daftar'] as $method => $suffix) {
                $browser->visit('/kegiatan/'.$open->id);
                $this->submitHiddenForm($browser, '/kegiatan/'.$open->id.$suffix, $method);
                $browser->assertPathIs('/login');
            }
            $browser->visit('/kegiatan/'.$open->id.'/gabung')->assertPathIs('/login')
                ->shot('Fulca/sprint_2/TC.EventReg.006-step3-guest');

            foreach (['admin' => $this->makeAdmin(), 'superadmin' => $this->makeSuperAdmin()] as $label => $account) {
                $browser->loginAs($account);
                foreach (['POST' => '/daftar', 'DELETE' => '/daftar'] as $method => $suffix) {
                    $browser->visit('/kegiatan/'.$open->id);
                    $this->submitHiddenForm($browser, '/kegiatan/'.$open->id.$suffix, $method);
                    $browser->assertSee('403');
                }
                $browser->visit('/kegiatan/'.$open->id.'/gabung')
                    ->assertSee('403')
                    ->assertDontSee('fulca-buka')
                    ->shot('Fulca/sprint_2/TC.EventReg.006-step3-'.$label);
            }
        });

        foreach ($registrations as $registration) {
            $this->assertNull($registration->fresh()->joined_at, 'joined_at tetap NULL.');
        }
        $this->assertSame(0, $open->activeRegistrations()->count(), 'Admin/Super Admin tidak terdaftar.');
    }

    /**
     * Case ID  : TC.EventReg.007
     * Test Case: Dua pengguna merebut 1 kursi terakhir.
     * Expected : Tepat 1 pengguna terdaftar (aktif = 1); pengguna kedua ditolak 'Kuota kegiatan sudah penuh.'.
     * Catatan  : Status Sebagian — dua browser dijalankan berurutan (keduanya membuka halaman saat kursi masih kosong, lalu
     *            mengirim bergantian). Request yang benar-benar bersamaan (lockForUpdate) tidak bisa diuji Dusk; terverifikasi
     *            di Feature EventRegistrationTest::test_capacity_cannot_be_exceeded_when_two_users_take_last_seat.
     */
    public function test_tc_event_reg_007_rebut_kursi_terakhir(): void
    {
        $admin = $this->makeAdmin();
        $event = $this->event(['title' => 'Webinar Kursi Terakhir', 'capacity' => 1], 2 * 1440, 120, $admin);
        $userA = $this->makeLearner();
        $userB = $this->makeLearner();

        $this->browse(function (Browser $a, Browser $b) use ($event, $userA, $userB) {
            $a->loginAs($userA)->visit('/kegiatan/'.$event->id)->assertButtonEnabled('@event-register-button');
            $b->loginAs($userB)->visit('/kegiatan/'.$event->id)->assertButtonEnabled('@event-register-button');

            $this->clickCentered($a, '@event-register-button');
            $a->waitForText('Berhasil mendaftar. Kegiatan sudah masuk ke riwayatmu.')
                ->shot('Fulca/sprint_2/TC.EventReg.007-step1-user-a');

            $this->clickCentered($b, '@event-register-button');
            $b->waitForText('Kuota kegiatan sudah penuh.')
                ->assertSeeIn('@event-blocked-button', 'Kuota Penuh')
                ->shot('Fulca/sprint_2/TC.EventReg.007-step1-user-b');
        });

        $this->assertSame(1, $event->activeRegistrations()->count());
        $this->assertDatabaseHas('event_registrations', ['user_id' => $userA->id, 'event_id' => $event->id, 'status' => 'registered']);
        $this->assertDatabaseMissing('event_registrations', ['user_id' => $userB->id, 'event_id' => $event->id]);
    }

    /**
     * Case ID  : TC.EventReg.008
     * Test Case: Pendaftaran ulang setelah pernah membatalkan (reuse baris UNIQUE user_id + event_id).
     * Expected : Baris lama diperbarui (status registered, cancelled_at NULL, registered_at diperbarui) dan jumlah baris tetap 1.
     */
    public function test_tc_event_reg_008_daftar_ulang_reuse_baris(): void
    {
        $admin = $this->makeAdmin();
        $event = $this->event(['title' => 'Webinar Daftar Ulang', 'capacity' => 5], 2 * 1440, 120, $admin);
        $user = $this->makeLearner();
        $old = $this->registerUser($user, $event, RegistrationStatus::Cancelled, [
            'registered_at' => now()->subDays(3),
            'cancelled_at' => now()->subDays(2),
        ]);

        $this->browse(function (Browser $browser) use ($user, $event) {
            $browser->loginAs($user)->visit('/kegiatan/'.$event->id);
            $this->clickCentered($browser, '@event-register-button');
            $browser->waitForText('Berhasil mendaftar. Kegiatan sudah masuk ke riwayatmu.')
                ->assertSeeIn('@event-registered-badge', 'Terdaftar')
                ->shot('Fulca/sprint_2/TC.EventReg.008-step1');
        });

        $rows = EventRegistration::where('user_id', $user->id)->where('event_id', $event->id)->get();
        $this->assertCount(1, $rows);
        $fresh = $rows->first();
        $this->assertSame($old->id, $fresh->id, 'Baris lama dipakai ulang.');
        $this->assertSame(RegistrationStatus::Registered, $fresh->status);
        $this->assertNull($fresh->cancelled_at);
        $this->assertTrue($fresh->registered_at->gt($old->registered_at), 'registered_at diperbarui.');
    }
}
