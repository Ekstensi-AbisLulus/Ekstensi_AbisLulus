<?php

namespace Tests\Browser\Oktavia\sprint_2;

use App\Enums\OrganizationType;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Concerns\BuildsSprint2Data;
use Tests\Browser\Concerns\CreatesTestUsers;
use Tests\Browser\Concerns\SendsRawRequests;
use Tests\DuskTestCase;

/**
 * PBI-28 — Super Admin mengubah akun Admin (TC.AdminUpdate.001–008).
 */
#[Group('oktavia')]
#[Group('sprint2')]
class AdminAccountUpdateTest extends DuskTestCase
{
    use BuildsSprint2Data, CreatesTestUsers, DatabaseMigrations, OktaviaSprint2Helpers, SendsRawRequests;

    private function sessionCount(User $user): int
    {
        return DB::table('sessions')->where('user_id', $user->id)->count();
    }

    /**
     * Case ID  : TC.AdminUpdate.001
     * Test Case: Form edit pre-filled; ubah nama (email tetap, lalu email unik baru) tanpa mengisi password.
     * Expected : Form berisi nama, email, status lama tanpa field role/profil; hash password & remember_token tidak
     *            berubah; redirect ke daftar dengan flash 'Akun admin berhasil diperbarui.'
     */
    public function test_tc_admin_update_001_prefilled_dan_update_tanpa_password(): void
    {
        $super = $this->makeSuperAdmin();
        $admin = $this->makeAdmin(['name' => 'Rina Komunitas', 'email' => 'rina@abislulus.test', 'remember_token' => 'tokenlama1234567890']);
        $hashBefore = $admin->getRawOriginal('password');

        $this->browse(function (Browser $browser) use ($super, $admin) {
            // Langkah 1
            $browser->loginAs($super)->visit('/super-admin/admins')
                ->clickAndWaitForReload('@edit-'.$admin->id)
                ->assertPathIs("/super-admin/admins/{$admin->id}/edit")
                ->assertInputValue('@name-input', 'Rina Komunitas')
                ->assertInputValue('@email-input', 'rina@abislulus.test')
                ->assertSelected('@status-select', 'active')
                ->assertInputValue('@password-input', '')
                ->assertMissing('[name="role"]')
                ->assertMissing('[name="phone"]')
                ->assertMissing('[name="organization_name"]')
                ->assertMissing('[name="avatar"]')
                ->shot('Oktavia/sprint_2/TC.AdminUpdate.001-step1');

            // Langkah 2: nama baru, email tetap, password kosong.
            $this->fillAdminForm($browser, ['name' => 'Rina Updated']);
            $this->submitAdminForm($browser);
            $browser->assertPathIs('/super-admin/admins')
                ->assertSee('Akun admin berhasil diperbarui.')
                ->assertSeeIn('@admin-row-'.$admin->id, 'Rina Updated')
                ->shot('Oktavia/sprint_2/TC.AdminUpdate.001-step2-email-tetap');

            // Ganti ke email unik baru.
            $browser->visit("/super-admin/admins/{$admin->id}/edit");
            $this->fillAdminForm($browser, ['email' => 'rina.baru@abislulus.test']);
            $this->submitAdminForm($browser);
            $browser->assertPathIs('/super-admin/admins')
                ->assertSee('Akun admin berhasil diperbarui.')
                ->assertSeeIn('@admin-row-'.$admin->id, 'rina.baru@abislulus.test')
                ->shot('Oktavia/sprint_2/TC.AdminUpdate.001-step2-email-baru');
        });

        $fresh = $admin->fresh();
        $this->assertSame('Rina Updated', $fresh->name);
        $this->assertSame('rina.baru@abislulus.test', $fresh->email);
        $this->assertSame($hashBefore, $fresh->getRawOriginal('password'));
        $this->assertSame('tokenlama1234567890', $fresh->remember_token);
        $this->assertSame(UserStatus::Active, $fresh->status);
    }

    /**
     * Case ID  : TC.AdminUpdate.002
     * Test Case: Reset password opsional saat admin target sedang login di browser lain.
     * Expected : Hash berubah, remember_token dirotasi, baris sesi admin di tabel sessions terhapus, flash sukses;
     *            sesi lama terlempar ke /login; login dengan password lama ditolak, password baru berhasil.
     */
    public function test_tc_admin_update_002_reset_password_rotasi_token_sesi(): void
    {
        $super = $this->makeSuperAdmin();
        $admin = $this->makeAdmin(['name' => 'Admin Reset', 'email' => 'admin.reset@abislulus.test', 'remember_token' => 'tokenlama1234567890']);
        $hashBefore = $admin->getRawOriginal('password');

        $this->browse(function (Browser $superBrowser, Browser $adminBrowser) use ($super, $admin, $hashBefore) {
            // Prasyarat: admin target punya sesi aktif (login lewat form).
            $this->loginViaForm($adminBrowser, 'admin.reset@abislulus.test');
            $adminBrowser->assertPathIs('/admin/dashboard');
            $this->assertGreaterThanOrEqual(1, $this->sessionCount($admin));

            // Langkah 1
            $superBrowser->loginAs($super)->visit("/super-admin/admins/{$admin->id}/edit");
            $this->fillAdminForm($superBrowser, ['password' => 'PasswordBaru99', 'password_confirmation' => 'PasswordBaru99']);
            $this->submitAdminForm($superBrowser);
            $superBrowser->assertPathIs('/super-admin/admins')
                ->assertSee('Akun admin berhasil diperbarui.')
                ->shot('Oktavia/sprint_2/TC.AdminUpdate.002-step1');

            $fresh = $admin->fresh();
            $this->assertNotSame($hashBefore, $fresh->getRawOriginal('password'));
            $this->assertTrue(Hash::check('PasswordBaru99', $fresh->password));
            $this->assertNotSame('tokenlama1234567890', $fresh->remember_token);
            $this->assertSame(60, strlen((string) $fresh->remember_token));
            $this->assertSame(0, $this->sessionCount($admin));

            // Sesi lama admin terlempar pada request berikutnya.
            $adminBrowser->visit('/admin/dashboard')->assertPathIs('/login')
                ->shot('Oktavia/sprint_2/TC.AdminUpdate.002-step1-sesi-lama');

            // Langkah 2: password lama ditolak, password baru berhasil.
            $this->loginViaForm($adminBrowser, 'admin.reset@abislulus.test', 'password');
            $adminBrowser->assertPathIs('/login')
                ->assertSee('Email atau password salah.')
                ->shot('Oktavia/sprint_2/TC.AdminUpdate.002-step2-password-lama');

            $this->loginViaForm($adminBrowser, 'admin.reset@abislulus.test', 'PasswordBaru99');
            $adminBrowser->assertPathIs('/admin/dashboard')
                ->shot('Oktavia/sprint_2/TC.AdminUpdate.002-step2-password-baru');
        });
    }

    /**
     * Case ID  : TC.AdminUpdate.003
     * Test Case: Menonaktifkan admin komunitas yang sedang login di sesi lain.
     * Expected : Status inactive + flash sukses; (a) sesi lama ter-logout otomatis, (b) login ulang ditolak dengan
     *            pesan akun dinonaktifkan, (c) komunitasnya hilang dari /komunitas, (d) kursus/materinya tetap utuh.
     */
    public function test_tc_admin_update_003_nonaktifkan_admin(): void
    {
        $super = $this->makeSuperAdmin();
        $admin = $this->makeOrganizationAdmin(
            ['name' => 'Admin Komunitas Aktif', 'email' => 'komunitas.aktif@abislulus.test'],
            ['organization_name' => 'Komunitas Data Bandung', 'phone' => '081234567890'],
            OrganizationType::Community,
        );
        $course = $this->courseFor($admin, ['title' => 'Kursus Analisis Data Dasar']);
        $material = $this->materialFor($admin, ['title' => 'Materi Excel Pemula', 'course_id' => $course->id, 'sort_order' => 1]);

        $this->browse(function (Browser $superBrowser, Browser $adminBrowser) use ($super, $admin, $course) {
            $this->loginViaForm($adminBrowser, 'komunitas.aktif@abislulus.test');
            $adminBrowser->assertPathIs('/admin/dashboard');

            $superBrowser->loginAs($super)->visit('/komunitas')->assertSee('Komunitas Data Bandung');

            // Langkah 1
            $superBrowser->visit("/super-admin/admins/{$admin->id}/edit")
                ->assertMissing('@inactive-warning')
                ->select('@status-select', 'inactive')
                ->waitFor('@inactive-warning')
                ->assertVisible('@inactive-warning');
            $this->submitAdminForm($superBrowser);
            $superBrowser->assertPathIs('/super-admin/admins')
                ->assertSee('Akun admin berhasil diperbarui.')
                ->assertSeeIn('@admin-row-'.$admin->id, 'Nonaktif')
                ->shot('Oktavia/sprint_2/TC.AdminUpdate.003-step1');
            $this->assertSame(UserStatus::Inactive, $admin->fresh()->status);

            // Langkah 2a: sesi lama.
            $adminBrowser->visit('/admin/dashboard')
                ->assertPathIs('/login')
                ->assertSee('Akun dinonaktifkan. Silakan hubungi admin.')
                ->shot('Oktavia/sprint_2/TC.AdminUpdate.003-step2-a');
            $adminBrowser->visit('/admin/courses')->assertPathIs('/login');

            // Langkah 2b: login ulang.
            $this->loginViaForm($adminBrowser, 'komunitas.aktif@abislulus.test');
            $adminBrowser->assertPathIs('/login')
                ->assertSee('Akun dinonaktifkan. Silakan hubungi admin.')
                ->shot('Oktavia/sprint_2/TC.AdminUpdate.003-step2-b');

            // Langkah 2c: hilang dari /komunitas.
            $superBrowser->visit('/komunitas')
                ->assertDontSee('Komunitas Data Bandung')
                ->shot('Oktavia/sprint_2/TC.AdminUpdate.003-step2-c');

            // Langkah 2d: konten tetap utuh di publik.
            $superBrowser->visit('/e-learning')
                ->assertSee('Kursus Analisis Data Dasar')
                ->visit('/e-learning/kursus/'.$course->slug)
                ->assertSee('Materi Excel Pemula')
                ->shot('Oktavia/sprint_2/TC.AdminUpdate.003-step2-d');
        });

        $this->assertDatabaseHas('courses', ['id' => $course->id, 'admin_id' => $admin->id, 'deleted_at' => null]);
        $this->assertDatabaseHas('learning_materials', ['id' => $material->id, 'admin_id' => $admin->id, 'deleted_at' => null]);
    }

    /**
     * Case ID  : TC.AdminUpdate.004
     * Test Case: Validasi batas update (nama, email duplikat/invalid/151, status tidak valid, password).
     * Expected : Pesan sesuai UpdateAdminRequest dan data admin tidak berubah.
     * Catatan  : Dikirim lewat submitHiddenForm() dari halaman edit (status 'suspended' tidak ada di pilihan form),
     *            sehingga redirect kembali ke form edit beserta pesan error.
     */
    public function test_tc_admin_update_004_validasi_batas_update(): void
    {
        $super = $this->makeSuperAdmin();
        $admin = $this->makeAdmin(['name' => 'Admin A', 'email' => 'admin.a@abislulus.test']);
        $this->makeUser(['email' => 'lain@abislulus.test']);
        $hashBefore = $admin->getRawOriginal('password');
        $url = "/super-admin/admins/{$admin->id}";

        $this->browse(function (Browser $browser) use ($super, $admin, $url) {
            $browser->loginAs($super)->visit("{$url}/edit");

            $this->submitHiddenForm($browser, $url, 'PUT', $this->adminUpdatePayload($admin, [
                'name' => Str::repeat('a', 101),
                'email' => 'lain@abislulus.test',
                'status' => 'suspended',
                'password' => '1234567',
                'password_confirmation' => 'beda',
            ]));
            $browser->assertPathIs("{$url}/edit")
                ->assertSee('Nama lengkap maksimal 100 karakter.')
                ->assertSee('Email sudah terdaftar. Gunakan email lain.')
                ->assertSee('Status akun tidak valid.')
                ->assertSee('Password minimal 8 karakter.')
                ->shot('Oktavia/sprint_2/TC.AdminUpdate.004-step1-a');

            $this->submitHiddenForm($browser, $url, 'PUT', $this->adminUpdatePayload($admin, [
                'name' => '',
                'email' => 'bukan-email',
                'password' => 'password123',
                'password_confirmation' => 'beda1234',
            ]));
            $browser->assertSee('Nama lengkap wajib diisi.')
                ->assertSee('Format email tidak valid.')
                ->assertSee('Konfirmasi password tidak cocok.')
                ->shot('Oktavia/sprint_2/TC.AdminUpdate.004-step1-b');

            $email151 = Str::repeat('e', 151 - strlen('@abislulus.test')).'@abislulus.test';
            $this->submitHiddenForm($browser, $url, 'PUT', $this->adminUpdatePayload($admin, ['email' => $email151, 'status' => '']));
            $browser->assertSee('Email maksimal 150 karakter.')
                ->assertSee('Status akun wajib dipilih.')
                ->shot('Oktavia/sprint_2/TC.AdminUpdate.004-step1-c');
        });

        $fresh = $admin->fresh();
        $this->assertSame('Admin A', $fresh->name);
        $this->assertSame('admin.a@abislulus.test', $fresh->email);
        $this->assertSame(UserStatus::Active, $fresh->status);
        $this->assertSame($hashBefore, $fresh->getRawOriginal('password'));
    }

    /**
     * Case ID  : TC.AdminUpdate.005
     * Test Case: GET edit / PUT update untuk ID User dan ID Super Admin sendiri.
     * Expected : Semua HTTP 404 dan data akun target tidak berubah.
     */
    public function test_tc_admin_update_005_edit_non_admin_404(): void
    {
        $super = $this->makeSuperAdmin(['name' => 'Super Asli', 'email' => 'super.asli@abislulus.test']);
        $user = $this->makeUser(['name' => 'User Asli', 'email' => 'user.asli@abislulus.test']);

        $this->browse(function (Browser $browser) use ($super, $user) {
            $browser->loginAs($super);

            foreach (['user' => $user, 'super-admin' => $super] as $label => $target) {
                $browser->visit("/super-admin/admins/{$target->id}/edit");
                $this->assertNotFoundPage($browser);
                $browser->assertMissing('@status-select')
                    ->shot("Oktavia/sprint_2/TC.AdminUpdate.005-step1-{$label}-get");

                $browser->visit('/super-admin/admins');
                $this->submitHiddenForm($browser, "/super-admin/admins/{$target->id}", 'PUT', [
                    'name' => 'Diubah Paksa',
                    'email' => "paksa.{$label}@abislulus.test",
                    'status' => 'inactive',
                    'password' => '',
                    'password_confirmation' => '',
                ]);
                $this->assertNotFoundPage($browser);
                $browser->shot("Oktavia/sprint_2/TC.AdminUpdate.005-step1-{$label}-put");
            }
        });

        $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => 'User Asli', 'email' => 'user.asli@abislulus.test', 'role' => UserRole::User->value, 'status' => UserStatus::Active->value]);
        $this->assertDatabaseHas('users', ['id' => $super->id, 'name' => 'Super Asli', 'email' => 'super.asli@abislulus.test', 'role' => UserRole::SuperAdmin->value, 'status' => UserStatus::Active->value]);
    }

    /**
     * Case ID  : TC.AdminUpdate.006
     * Test Case: Admin, User, Guest mengakses edit & update akun admin.
     * Expected : Admin & User 403; Guest diarahkan ke /login; data admin target tidak berubah.
     */
    public function test_tc_admin_update_006_rbac_update(): void
    {
        $target = $this->makeAdmin(['name' => 'Admin Target', 'email' => 'target@abislulus.test']);
        $admin = $this->makeAdmin();
        $user = $this->makeUser();
        $payload = ['name' => 'Diretas', 'email' => 'diretas@abislulus.test', 'status' => 'inactive', 'password' => '', 'password_confirmation' => ''];

        $this->browse(function (Browser $browser) use ($target, $admin, $user, $payload) {
            foreach (['admin' => $admin, 'user' => $user] as $label => $actor) {
                $browser->loginAs($actor)->visit("/super-admin/admins/{$target->id}/edit");
                $this->assertForbiddenPage($browser);
                $browser->shot("Oktavia/sprint_2/TC.AdminUpdate.006-step1-{$label}-get");

                $browser->visit('/');
                $this->submitHiddenForm($browser, "/super-admin/admins/{$target->id}", 'PUT', $payload);
                $this->assertForbiddenPage($browser);
                $browser->shot("Oktavia/sprint_2/TC.AdminUpdate.006-step1-{$label}-put");
                $browser->logout();
            }

            $browser->visit("/super-admin/admins/{$target->id}/edit")->assertPathIs('/login')
                ->shot('Oktavia/sprint_2/TC.AdminUpdate.006-step1-guest-get');
            $browser->visit('/');
            $this->submitHiddenForm($browser, "/super-admin/admins/{$target->id}", 'PUT', $payload);
            $browser->assertPathIs('/login')
                ->shot('Oktavia/sprint_2/TC.AdminUpdate.006-step1-guest-put');
        });

        $this->assertDatabaseHas('users', ['id' => $target->id, 'name' => 'Admin Target', 'email' => 'target@abislulus.test', 'status' => UserStatus::Active->value]);
    }

    /**
     * Case ID  : TC.AdminUpdate.007
     * Test Case: PUT valid disisipi role='super_admin' / role='user'.
     * Expected : Parameter role diabaikan; role tetap 'admin' (perubahan field sah tetap tersimpan).
     */
    public function test_tc_admin_update_007_anti_ubah_role(): void
    {
        $super = $this->makeSuperAdmin();
        $admin = $this->makeAdmin(['name' => 'Admin Role', 'email' => 'admin.role@abislulus.test']);

        $this->browse(function (Browser $browser) use ($super, $admin) {
            $browser->loginAs($super)->visit("/super-admin/admins/{$admin->id}/edit");

            foreach (['super_admin' => 'Admin Role Satu', 'user' => 'Admin Role Dua'] as $role => $name) {
                $this->submitHiddenForm($browser, "/super-admin/admins/{$admin->id}", 'PUT', $this->adminUpdatePayload($admin, [
                    'name' => $name,
                    'role' => $role,
                ]));
                $browser->assertPathIs('/super-admin/admins')
                    ->assertSee('Akun admin berhasil diperbarui.')
                    ->shot("Oktavia/sprint_2/TC.AdminUpdate.007-step1-{$role}");

                $this->assertDatabaseHas('users', ['id' => $admin->id, 'name' => $name, 'role' => UserRole::Admin->value]);
            }
        });
    }

    /**
     * Case ID  : TC.AdminUpdate.008
     * Test Case: Password baru diisi tetapi email duplikat; HTML form edit diperiksa setelah redirect.
     * Expected : 'RahasiaBaru99!' tidak tampil di value input password/konfirmasi maupun HTML; password tidak berubah.
     */
    public function test_tc_admin_update_008_password_tidak_kembali_setelah_gagal(): void
    {
        $super = $this->makeSuperAdmin();
        $admin = $this->makeAdmin(['name' => 'Admin Aman', 'email' => 'admin.aman@abislulus.test']);
        $this->makeAdmin(['email' => 'lain@abislulus.test']);
        $hashBefore = $admin->getRawOriginal('password');

        $this->browse(function (Browser $browser) use ($super, $admin) {
            $browser->loginAs($super)->visit("/super-admin/admins/{$admin->id}/edit");
            $this->fillAdminForm($browser, [
                'email' => 'lain@abislulus.test',
                'password' => 'RahasiaBaru99!',
                'password_confirmation' => 'RahasiaBaru99!',
            ]);
            $this->submitAdminForm($browser);

            $browser->assertPathIs("/super-admin/admins/{$admin->id}/edit")
                ->assertSee('Email sudah terdaftar. Gunakan email lain.')
                ->assertInputValue('@email-input', 'lain@abislulus.test')
                ->assertInputValue('@password-input', '')
                ->assertInputValue('@password-confirmation-input', '')
                ->shot('Oktavia/sprint_2/TC.AdminUpdate.008-step1');

            $this->assertStringNotContainsString('RahasiaBaru99!', $this->pageHtml($browser));
        });

        $this->assertSame($hashBefore, $admin->fresh()->getRawOriginal('password'));
        $this->assertSame('admin.aman@abislulus.test', $admin->fresh()->email);
    }
}
