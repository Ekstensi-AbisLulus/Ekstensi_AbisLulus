<?php

namespace Tests\Browser\Oktavia\sprint_2;

use App\Enums\RegistrationStatus;
use App\Models\CareerEvent;
use App\Models\Course;
use App\Models\EventRegistration;
use App\Models\LearningMaterial;
use App\Models\LearningReview;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Concerns\BuildsSprint2Data;
use Tests\Browser\Concerns\CreatesTestUsers;
use Tests\Browser\Concerns\SendsRawRequests;
use Tests\DuskTestCase;

/**
 * PBI-29 — Super Admin menghapus akun Admin (TC.AdminDelete.001–006).
 */
#[Group('oktavia')]
#[Group('sprint2')]
class AdminAccountDeleteTest extends DuskTestCase
{
    use BuildsSprint2Data, CreatesTestUsers, DatabaseMigrations, OktaviaSprint2Helpers, SendsRawRequests;

    /**
     * Case ID  : TC.AdminDelete.001
     * Test Case: Modal konfirmasi hapus di daftar & detail, lalu tombol Batal.
     * Expected : Modal menyebut nama admin, rincian konten yang akan dipindahkan (termasuk yang terhapus), dan tautan
     *            ke halaman ubah/nonaktifkan akun; Batal menutup modal tanpa menghapus akun maupun memindahkan konten.
     */
    public function test_tc_admin_delete_001_modal_konfirmasi_dan_batal(): void
    {
        $super = $this->makeSuperAdmin();
        $admin = $this->makeAdmin(['name' => 'Admin Berkonten']);
        $material = $this->materialFor($admin);
        $this->materialFor($admin)->delete();
        $course = $this->courseFor($admin);
        $quiz = $this->quizFor($admin, $material);
        $event = $this->eventFor($admin);
        $modal = 'delete-modal-'.$admin->id;

        $this->browse(function (Browser $browser) use ($super, $admin, $modal) {
            // Langkah 1 (daftar)
            $browser->loginAs($super)->visit('/super-admin/admins');
            $this->clickCentered($browser, '@delete-'.$admin->id);
            $this->waitForModalShown($browser, $modal);
            $browser->assertSeeIn('@'.$modal, "Hapus akun 'Admin Berkonten'?")
                ->assertSeeIn('@'.$modal, 'Konten dipindahkan ke akunmu')
                ->assertSeeIn('@'.$modal, 'Kursus: 1')
                ->assertSeeIn('@'.$modal, 'Materi: 2')
                ->assertSeeIn('@'.$modal, 'Kuis: 1')
                ->assertSeeIn('@'.$modal, 'Kegiatan: 1')
                ->assertSeeIn('@delete-deactivate-link-'.$admin->id, 'Ubah Akun Admin');
            $this->assertSame(
                "/super-admin/admins/{$admin->id}/edit",
                parse_url((string) $browser->attribute('@delete-deactivate-link-'.$admin->id, 'href'), PHP_URL_PATH)
            );
            $browser->shot('Oktavia/sprint_2/TC.AdminDelete.001-step1-daftar');

            // Langkah 2 (daftar): Batal.
            $browser->click('@delete-cancel-'.$admin->id);
            $this->waitForModalHidden($browser, $modal);
            $browser->assertPathIs('/super-admin/admins')
                ->assertVisible('@admin-row-'.$admin->id)
                ->assertDontSee('Akun admin berhasil dihapus.')
                ->shot('Oktavia/sprint_2/TC.AdminDelete.001-step2-daftar');

            // Langkah 1 & 2 (detail)
            $browser->visit('/super-admin/admins/'.$admin->id);
            $this->clickCentered($browser, '@delete-button');
            $this->waitForModalShown($browser, $modal);
            $browser->assertSeeIn('@'.$modal, "Hapus akun 'Admin Berkonten'?")
                ->assertSeeIn('@'.$modal, 'Materi: 2')
                ->shot('Oktavia/sprint_2/TC.AdminDelete.001-step1-detail')
                ->click('@delete-cancel-'.$admin->id);
            $this->waitForModalHidden($browser, $modal);
            $browser->assertPathIs('/super-admin/admins/'.$admin->id)
                ->assertSeeIn('@admin-name', 'Admin Berkonten')
                ->shot('Oktavia/sprint_2/TC.AdminDelete.001-step2-detail');
        });

        $this->assertDatabaseHas('users', ['id' => $admin->id]);
        $this->assertSame($admin->id, $course->fresh()->admin_id);
        $this->assertSame($admin->id, $material->fresh()->admin_id);
        $this->assertSame($admin->id, $quiz->fresh()->created_by);
        $this->assertSame($admin->id, $event->fresh()->admin_id);
    }

    /**
     * Case ID  : TC.AdminDelete.002
     * Test Case: Hapus admin tanpa konten lalu coba login dengan kredensialnya.
     * Expected : Baris akun terhapus, flash '... 0 konten dipindahkan ke akunmu.'; login lewat /login ditolak.
     */
    public function test_tc_admin_delete_002_hapus_admin_tanpa_konten_tidak_bisa_login(): void
    {
        $super = $this->makeSuperAdmin();
        $admin = $this->makeAdmin(['name' => 'Admin Kosong', 'email' => 'admin.kosong@abislulus.test']);
        $modal = 'delete-modal-'.$admin->id;

        $this->browse(function (Browser $browser) use ($super, $admin, $modal) {
            // Langkah 1
            $browser->loginAs($super)->visit('/super-admin/admins');
            $this->clickCentered($browser, '@delete-'.$admin->id);
            $this->waitForModalShown($browser, $modal);
            $browser->assertSeeIn('@'.$modal, 'Kursus: 0')
                ->clickAndWaitForReload('@delete-confirm-'.$admin->id)
                ->assertPathIs('/super-admin/admins')
                ->assertSee('Akun admin berhasil dihapus. 0 konten dipindahkan ke akunmu.')
                ->assertMissing('@admin-row-'.$admin->id)
                ->shot('Oktavia/sprint_2/TC.AdminDelete.002-step1');
            $this->assertDatabaseMissing('users', ['id' => $admin->id]);

            // Langkah 2
            $this->loginViaForm($browser, 'admin.kosong@abislulus.test');
            $browser->assertPathIs('/login')
                ->assertSee('Email atau password salah.')
                ->shot('Oktavia/sprint_2/TC.AdminDelete.002-step2');
            $browser->visit('/admin/dashboard')->assertPathIs('/login');
        });
    }

    /**
     * Case ID  : TC.AdminDelete.003
     * Test Case: Hapus admin dengan 5 konten (termasuk materi soft-deleted) yang pernah diakses pengguna.
     * Expected : Seluruh 5 konten berpindah ke Super Admin, akun terhapus, flash '... 5 konten dipindahkan ke akunmu.';
     *            riwayat belajar, nilai kuis, dan pendaftaran kegiatan pengguna tetap tampil utuh.
     * Catatan  : Atomisitas DB::transaction (rollback saat gagal di tengah) tidak bisa dipicu dari browser; hasil akhir
     *            pemindahan diverifikasi di database.
     */
    public function test_tc_admin_delete_003_pindah_konten_ke_super_admin_dan_riwayat_utuh(): void
    {
        $super = $this->makeSuperAdmin();
        $admin = $this->makeAdmin(['name' => 'Admin Pindah']);

        $course = $this->courseFor($admin, ['title' => 'Kursus Pindahan']);
        $material = $this->materialFor($admin, ['title' => 'Materi Pindahan Aktif', 'course_id' => $course->id, 'sort_order' => 1]);
        $trashed = $this->materialFor($admin, ['title' => 'Materi Pindahan Terhapus']);
        $trashed->delete();
        $quiz = $this->makeQuizWithQuestions(3, 4, ['title' => 'Kuis Pindahan'], $material);
        $event = $this->eventFor($admin, ['title' => 'Webinar Pindahan'], 3 * 1440);

        $learner = $this->makeLearner(['name' => 'Pengguna Riwayat']);
        $this->completeVideo($learner, $material);
        LearningReview::factory()->create(['user_id' => $learner->id, 'material_id' => $material->id, 'rating' => 5]);
        $attempt = $this->makeAttempt($learner, $quiz, 2);
        $registration = $this->registerUser($learner, $event, RegistrationStatus::Registered);
        $modal = 'delete-modal-'.$admin->id;

        $this->browse(function (Browser $browser) use ($super, $admin, $learner, $modal) {
            // Langkah 1
            $browser->loginAs($super)->visit('/super-admin/admins/'.$admin->id);
            $this->clickCentered($browser, '@delete-button');
            $this->waitForModalShown($browser, $modal);
            $browser->assertSeeIn('@'.$modal, 'Kursus: 1')
                ->assertSeeIn('@'.$modal, 'Materi: 2')
                ->assertSeeIn('@'.$modal, 'Kuis: 1')
                ->assertSeeIn('@'.$modal, 'Kegiatan: 1')
                ->clickAndWaitForReload('@delete-confirm-'.$admin->id)
                ->assertPathIs('/super-admin/admins')
                ->assertSee('Akun admin berhasil dihapus. 5 konten dipindahkan ke akunmu.')
                ->shot('Oktavia/sprint_2/TC.AdminDelete.003-step1');

            // Langkah 2: riwayat pengguna.
            $browser->logout()->loginAs($learner)
                ->visit('/profil/riwayat/e-learning')
                ->assertSee('Materi Pindahan Aktif')
                ->assertSee('Kuis Pindahan')
                ->assertSee('66.67')
                ->shot('Oktavia/sprint_2/TC.AdminDelete.003-step2-elearning')
                ->visit('/profil/riwayat/kegiatan')
                ->assertSee('Webinar Pindahan')
                ->shot('Oktavia/sprint_2/TC.AdminDelete.003-step2-kegiatan');
        });

        $this->assertDatabaseMissing('users', ['id' => $admin->id]);
        $this->assertSame($super->id, Course::withTrashed()->find($course->id)->admin_id);
        $this->assertSame($super->id, LearningMaterial::withTrashed()->find($material->id)->admin_id);
        $this->assertSame($super->id, LearningMaterial::withTrashed()->find($trashed->id)->admin_id);
        $this->assertSoftDeleted('learning_materials', ['id' => $trashed->id]);
        $this->assertSame($super->id, Quiz::withTrashed()->find($quiz->id)->created_by);
        $this->assertSame($super->id, CareerEvent::withTrashed()->find($event->id)->admin_id);
        $this->assertSame(0, Course::withTrashed()->where('admin_id', $admin->id)->count()
            + LearningMaterial::withTrashed()->where('admin_id', $admin->id)->count()
            + Quiz::withTrashed()->where('created_by', $admin->id)->count()
            + CareerEvent::withTrashed()->where('admin_id', $admin->id)->count());

        $this->assertDatabaseHas('quiz_attempts', ['id' => $attempt->id, 'user_id' => $learner->id]);
        $this->assertSame(3, DB::table('quiz_answers')->where('attempt_id', $attempt->id)->count());
        $this->assertSame('66.67', number_format((float) QuizAttempt::find($attempt->id)->score, 2, '.', ''));
        $this->assertDatabaseHas('event_registrations', ['id' => $registration->id, 'user_id' => $learner->id]);
        $this->assertSame(RegistrationStatus::Registered, EventRegistration::find($registration->id)->status);
        $this->assertDatabaseHas('material_progress', ['user_id' => $learner->id, 'material_id' => $material->id]);
    }

    /**
     * Case ID  : TC.AdminDelete.004
     * Test Case: DELETE untuk ID User dan ID Super Admin (diri sendiri).
     * Expected : Keduanya HTTP 404; kedua akun tetap ada.
     */
    public function test_tc_admin_delete_004_hapus_non_admin_404(): void
    {
        $super = $this->makeSuperAdmin();
        $user = $this->makeUser();

        $this->browse(function (Browser $browser) use ($super, $user) {
            $browser->loginAs($super);

            foreach (['user' => $user, 'super-admin' => $super] as $label => $target) {
                $browser->visit('/super-admin/admins');
                $this->submitHiddenForm($browser, "/super-admin/admins/{$target->id}", 'DELETE');
                $this->assertNotFoundPage($browser);
                $browser->shot("Oktavia/sprint_2/TC.AdminDelete.004-step1-{$label}");
            }

            // Super Admin masih login (akunnya tidak terhapus).
            $browser->visit('/super-admin/dashboard')->assertPathIs('/super-admin/dashboard');
        });

        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->assertDatabaseHas('users', ['id' => $super->id]);
    }

    /**
     * Case ID  : TC.AdminDelete.005
     * Test Case: DELETE akun admin oleh Admin lain, User, dan Guest.
     * Expected : Admin lain & User 403; Guest diarahkan ke /login; akun target dan kontennya utuh.
     */
    public function test_tc_admin_delete_005_rbac_delete(): void
    {
        $target = $this->makeAdmin(['name' => 'Admin Target']);
        $course = $this->courseFor($target);
        $other = $this->makeAdmin();
        $user = $this->makeUser();

        $this->browse(function (Browser $browser) use ($target, $other, $user) {
            foreach (['admin-lain' => $other, 'user' => $user] as $label => $actor) {
                $browser->loginAs($actor)->visit('/');
                $this->submitHiddenForm($browser, "/super-admin/admins/{$target->id}", 'DELETE');
                $this->assertForbiddenPage($browser);
                $browser->shot("Oktavia/sprint_2/TC.AdminDelete.005-step1-{$label}");
                $browser->logout();
            }

            $browser->visit('/');
            $this->submitHiddenForm($browser, "/super-admin/admins/{$target->id}", 'DELETE');
            $browser->assertPathIs('/login')
                ->shot('Oktavia/sprint_2/TC.AdminDelete.005-step1-guest');
        });

        $this->assertDatabaseHas('users', ['id' => $target->id, 'name' => 'Admin Target']);
        $this->assertSame($target->id, $course->fresh()->admin_id);
    }

    /**
     * Case ID  : TC.AdminDelete.006
     * Test Case: Hapus admin yang punya avatar lokal, sesi aktif, dan token reset password.
     * Expected : File avatar terhapus dari disk public, baris sessions & password_reset_tokens admin ikut terhapus,
     *            sesi admin di browser lain terlempar; avatar berupa URL eksternal diabaikan dengan aman.
     * Catatan  : Nama file avatar dibuat unik (bukan 'avatars/admin1.jpg' seperti di test plan) agar test tidak
     *            menghapus file asli di storage lokal yang kebetulan bernama sama.
     */
    public function test_tc_admin_delete_006_bersihkan_avatar_sesi_token(): void
    {
        $super = $this->makeSuperAdmin();
        $avatar = 'avatars/dusk-okta-'.Str::lower(Str::random(8)).'.jpg';
        Storage::disk('public')->put($avatar, 'avatar-uji');

        $admin = $this->makeAdmin(['name' => 'Admin Beravatar', 'email' => 'admin.avatar@abislulus.test'], ['avatar_path' => $avatar]);
        DB::table('password_reset_tokens')->insert([
            'email' => 'admin.avatar@abislulus.test',
            'token' => Hash::make('token-reset-uji'),
            'created_at' => now(),
        ]);
        $external = $this->makeAdmin(['name' => 'Admin Avatar Eksternal'], ['avatar_path' => 'https://example.com/avatar.jpg']);
        $modal = 'delete-modal-'.$admin->id;

        $this->browse(function (Browser $superBrowser, Browser $adminBrowser) use ($super, $admin, $avatar, $external, $modal) {
            // Prasyarat: admin target sedang login (baris sessions terbentuk).
            $this->loginViaForm($adminBrowser, 'admin.avatar@abislulus.test');
            $adminBrowser->assertPathIs('/admin/dashboard');
            $this->assertGreaterThanOrEqual(1, DB::table('sessions')->where('user_id', $admin->id)->count());
            $this->assertTrue(Storage::disk('public')->exists($avatar));
            $this->assertSame(1, DB::table('password_reset_tokens')->where('email', 'admin.avatar@abislulus.test')->count());

            // Langkah 1
            $superBrowser->loginAs($super)->visit('/super-admin/admins/'.$admin->id);
            $this->clickCentered($superBrowser, '@delete-button');
            $this->waitForModalShown($superBrowser, $modal);
            $superBrowser->clickAndWaitForReload('@delete-confirm-'.$admin->id)
                ->assertSee('Akun admin berhasil dihapus. 0 konten dipindahkan ke akunmu.')
                ->shot('Oktavia/sprint_2/TC.AdminDelete.006-step1');

            $this->assertFalse(Storage::disk('public')->exists($avatar), 'File avatar lokal harus terhapus.');
            $this->assertSame(0, DB::table('sessions')->where('user_id', $admin->id)->count());
            $this->assertSame(0, DB::table('password_reset_tokens')->where('email', 'admin.avatar@abislulus.test')->count());

            $adminBrowser->visit('/admin/dashboard')->assertPathIs('/login')
                ->shot('Oktavia/sprint_2/TC.AdminDelete.006-step1-sesi-admin');

            // Avatar URL eksternal: dihapus tanpa error.
            $superBrowser->visit('/');
            $this->submitHiddenForm($superBrowser, "/super-admin/admins/{$external->id}", 'DELETE');
            $superBrowser->assertPathIs('/super-admin/admins')
                ->assertSee('Akun admin berhasil dihapus.')
                ->shot('Oktavia/sprint_2/TC.AdminDelete.006-step1-avatar-eksternal');
        });

        $this->assertDatabaseMissing('users', ['id' => $admin->id]);
        $this->assertDatabaseMissing('users', ['id' => $external->id]);
    }
}
