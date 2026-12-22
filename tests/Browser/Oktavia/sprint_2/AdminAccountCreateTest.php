<?php

namespace Tests\Browser\Oktavia\sprint_2;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Concerns\BuildsSprint2Data;
use Tests\Browser\Concerns\CreatesTestUsers;
use Tests\Browser\Concerns\SendsRawRequests;
use Tests\DuskTestCase;

/**
 * PBI-26 — Super Admin menambah akun Admin (TC.AdminCreate.001–006).
 */
#[Group('oktavia')]
#[Group('sprint2')]
class AdminAccountCreateTest extends DuskTestCase
{
    use BuildsSprint2Data, CreatesTestUsers, DatabaseMigrations, OktaviaSprint2Helpers, SendsRawRequests;

    /**
     * Case ID  : TC.AdminCreate.001
     * Test Case: Super Admin membuat akun Admin valid; email dinormalisasi dan profil kosong otomatis terbuat.
     * Expected : Form tanpa pilihan role/status; akun tersimpan lowercase, password ter-hash, role admin, status active,
     *            baris user_profiles terbuat, Super Admin tetap login, redirect ke daftar dengan flash sukses.
     * Catatan  : Input email bertipe "email" membuang spasi di awal/akhir sebelum dikirim (sanitasi browser), jadi tipe
     *            input diubah ke "text" lewat script agar spasi benar-benar sampai ke server (prepareForValidation).
     */
    public function test_tc_admin_create_001_buat_admin_valid_normalisasi_email(): void
    {
        $super = $this->makeSuperAdmin(['name' => 'Super Okta']);

        $this->browse(function (Browser $browser) use ($super) {
            // Langkah 1: buka form dari menu Manajemen Akun Admin.
            $browser->loginAs($super)
                ->visit('/super-admin/admins')
                ->clickAndWaitForReload('@create-button')
                ->assertPathIs('/super-admin/admins/create')
                ->assertVisible('@name-input')
                ->assertVisible('@email-input')
                ->assertVisible('@password-input')
                ->assertVisible('@password-confirmation-input')
                ->assertMissing('[name="role"]')
                ->assertMissing('[name="status"]')
                ->shot('Oktavia/sprint_2/TC.AdminCreate.001-step1');

            // Langkah 2: isi data valid (email berspasi & berhuruf besar).
            $this->relaxInput($browser, 'email-input', 'text');
            $this->fillAdminForm($browser, [
                'name' => 'Budi Pengelola',
                'email' => '  Admin.Baru@AbisLulus.Test  ',
                'password' => 'password123',
                'password_confirmation' => 'password123',
            ]);
            $this->submitAdminForm($browser);

            $browser->assertPathIs('/super-admin/admins')
                ->assertSee('Akun admin berhasil dibuat. Sampaikan email dan password ke admin terkait.')
                ->assertSee('Budi Pengelola')
                ->assertSee('admin.baru@abislulus.test')
                ->shot('Oktavia/sprint_2/TC.AdminCreate.001-step2');

            // Super Admin tetap login sebagai dirinya sendiri.
            $browser->visit('/super-admin/dashboard')
                ->assertPathIs('/super-admin/dashboard')
                ->assertSee('Super Okta');
        });

        $admin = User::where('email', 'admin.baru@abislulus.test')->first();
        $this->assertNotNull($admin, 'Email harus tersimpan dalam bentuk lowercase tanpa spasi.');
        $this->assertSame('Budi Pengelola', $admin->name);
        $this->assertSame(UserRole::Admin, $admin->role);
        $this->assertSame(UserStatus::Active, $admin->status);
        $this->assertNotSame('password123', $admin->getRawOriginal('password'));
        $this->assertTrue(Hash::check('password123', $admin->password));
        $this->assertDatabaseHas('user_profiles', ['user_id' => $admin->id]);
        $this->assertDatabaseMissing('users', ['email' => '  Admin.Baru@AbisLulus.Test  ']);
    }

    /**
     * Case ID  : TC.AdminCreate.002
     * Test Case: Batas valid (nama tepat 100 karakter, password tepat 8 karakter) lalu akun baru login lewat /login.
     * Expected : Akun tersimpan tanpa error; login berhasil dan diarahkan ke /admin/dashboard.
     */
    public function test_tc_admin_create_002_batas_valid_dan_login_admin_baru(): void
    {
        $super = $this->makeSuperAdmin();
        $name = Str::repeat('N', 99).'A';

        $this->browse(function (Browser $browser) use ($super, $name) {
            // Langkah 1
            $browser->loginAs($super)->visit('/super-admin/admins/create');
            $this->fillAdminForm($browser, [
                'name' => $name,
                'email' => 'batas.admin@abislulus.test',
                'password' => 'abcd1234',
                'password_confirmation' => 'abcd1234',
            ]);
            $this->submitAdminForm($browser);
            $browser->assertPathIs('/super-admin/admins')
                ->assertSee('Akun admin berhasil dibuat.')
                ->assertDontSee('maksimal 100 karakter')
                ->shot('Oktavia/sprint_2/TC.AdminCreate.002-step1');

            $this->assertDatabaseHas('users', ['email' => 'batas.admin@abislulus.test', 'name' => $name, 'role' => UserRole::Admin->value]);
            $this->assertSame(100, mb_strlen(User::where('email', 'batas.admin@abislulus.test')->value('name')));

            // Langkah 2: logout Super Admin, login sebagai admin baru lewat form.
            $this->loginViaForm($browser, 'batas.admin@abislulus.test', 'abcd1234');
            $browser->assertPathIs('/admin/dashboard')
                ->assertVisible('@dashboard-welcome')
                ->shot('Oktavia/sprint_2/TC.AdminCreate.002-step2');
        });
    }

    /**
     * Case ID  : TC.AdminCreate.003
     * Test Case: Validasi field wajib (kosong / spasi) dan batas panjang nama, email, password.
     * Expected : Pesan validasi sesuai StoreAdminRequest dan tidak ada akun baru tersimpan.
     * Catatan  : maxlength/minlength input dihapus lewat script agar nilai di luar batas bisa dikirim. Password berisi
     *            spasi saja tidak diuji sebagai "kosong" karena Laravel sengaja tidak memangkas field password
     *            (TrimStrings), sehingga yang diuji untuk password adalah nilai kosong. Pesan password tampil satu per
     *            kali (pesan pertama), jadi "minimal 8" dan "konfirmasi tidak cocok" diuji pada pengiriman terpisah.
     */
    public function test_tc_admin_create_003_validasi_wajib_dan_batas(): void
    {
        $super = $this->makeSuperAdmin();
        $usersBefore = User::count();

        $this->browse(function (Browser $browser) use ($super) {
            // Langkah 1: semua kosong, lalu nama & email hanya spasi.
            $browser->loginAs($super)->visit('/super-admin/admins/create')->disableHtmlValidation();
            $this->submitAdminForm($browser);
            $browser->assertSee('Nama lengkap wajib diisi.')
                ->assertSee('Email wajib diisi.')
                ->assertSee('Password wajib diisi.')
                ->shot('Oktavia/sprint_2/TC.AdminCreate.003-step1-kosong');

            $browser->disableHtmlValidation();
            $this->relaxInput($browser, 'email-input', 'text');
            $this->fillAdminForm($browser, ['name' => '     ', 'email' => '     ', 'password' => '', 'password_confirmation' => '']);
            $this->submitAdminForm($browser);
            $browser->assertSee('Nama lengkap wajib diisi.')
                ->assertSee('Email wajib diisi.')
                ->assertSee('Password wajib diisi.')
                ->shot('Oktavia/sprint_2/TC.AdminCreate.003-step1-spasi');

            // Langkah 2a: nama 101, email format salah, password 7 karakter + konfirmasi beda.
            $browser->disableHtmlValidation();
            $this->relaxInput($browser, 'name-input');
            $this->relaxInput($browser, 'email-input', 'text');
            $this->relaxInput($browser, 'password-input');
            $this->fillAdminForm($browser, [
                'name' => Str::repeat('a', 101),
                'email' => 'bukan-email',
                'password' => '1234567',
                'password_confirmation' => 'beda123',
            ]);
            $this->submitAdminForm($browser);
            $browser->assertSee('Nama lengkap maksimal 100 karakter.')
                ->assertSee('Format email tidak valid.')
                ->assertSee('Password minimal 8 karakter.')
                ->shot('Oktavia/sprint_2/TC.AdminCreate.003-step2-a');

            // Langkah 2b: email valid 151 karakter dan konfirmasi password tidak cocok.
            $email151 = Str::repeat('e', 151 - strlen('@abislulus.test')).'@abislulus.test';
            $this->assertSame(151, strlen($email151));

            $browser->disableHtmlValidation();
            $this->relaxInput($browser, 'email-input', 'text');
            $this->fillAdminForm($browser, [
                'name' => 'Nama Valid',
                'email' => $email151,
                'password' => 'password123',
                'password_confirmation' => 'beda1234',
            ]);
            $this->submitAdminForm($browser);
            $browser->assertSee('Email maksimal 150 karakter.')
                ->assertSee('Konfirmasi password tidak cocok.')
                ->assertPathIs('/super-admin/admins/create')
                ->shot('Oktavia/sprint_2/TC.AdminCreate.003-step2-b');
        });

        $this->assertSame($usersBefore, User::count());
    }

    /**
     * Case ID  : TC.AdminCreate.004
     * Test Case: Email yang sudah terdaftar (persis sama & beda kapitalisasi) ditolak.
     * Expected : 'Email sudah terdaftar. Gunakan email lain.' dan tidak ada akun duplikat.
     */
    public function test_tc_admin_create_004_email_duplikat_beda_kapital(): void
    {
        $super = $this->makeSuperAdmin();
        $this->makeAdmin(['email' => 'pengelola@abislulus.test', 'name' => 'Pengelola Lama']);

        $this->browse(function (Browser $browser) use ($super) {
            $browser->loginAs($super)->visit('/super-admin/admins/create');

            foreach (['PENGELOLA@AbisLulus.Test' => 'kapital', 'pengelola@abislulus.test' => 'sama'] as $email => $label) {
                $this->fillAdminForm($browser, [
                    'name' => 'Pengelola Baru',
                    'email' => $email,
                    'password' => 'password123',
                    'password_confirmation' => 'password123',
                ]);
                $this->submitAdminForm($browser);
                $browser->assertPathIs('/super-admin/admins/create')
                    ->assertSee('Email sudah terdaftar. Gunakan email lain.')
                    ->assertInputValue('@name-input', 'Pengelola Baru')
                    ->shot("Oktavia/sprint_2/TC.AdminCreate.004-step1-{$label}");
            }
        });

        $this->assertSame(1, User::whereRaw('LOWER(email) = ?', ['pengelola@abislulus.test'])->count());
        $this->assertDatabaseMissing('users', ['name' => 'Pengelola Baru']);
    }

    /**
     * Case ID  : TC.AdminCreate.005
     * Test Case: Admin, User, dan Guest membuka form / mengirim POST pembuatan akun admin.
     * Expected : Admin & User 403; Guest diarahkan ke /login; tidak ada akun baru.
     */
    public function test_tc_admin_create_005_rbac_admin_user_guest(): void
    {
        $admin = $this->makeAdmin();
        $user = $this->makeUser();
        $payload = ['name' => 'Penyusup', 'email' => 'penyusup@abislulus.test', 'password' => 'password123', 'password_confirmation' => 'password123'];

        $this->browse(function (Browser $browser) use ($admin, $user, $payload) {
            // Langkah 1: Admin & User.
            foreach (['admin' => $admin, 'user' => $user] as $label => $actor) {
                $browser->loginAs($actor)->visit('/super-admin/admins/create');
                $this->assertForbiddenPage($browser);
                $browser->shot("Oktavia/sprint_2/TC.AdminCreate.005-step1-{$label}-get");

                $browser->visit('/');
                $this->submitHiddenForm($browser, '/super-admin/admins', 'POST', $payload);
                $this->assertForbiddenPage($browser);
                $browser->shot("Oktavia/sprint_2/TC.AdminCreate.005-step1-{$label}-post");
                $browser->logout();
            }

            // Langkah 2: Guest.
            $browser->visit('/super-admin/admins/create')
                ->assertPathIs('/login')
                ->shot('Oktavia/sprint_2/TC.AdminCreate.005-step2-get');

            $browser->visit('/');
            $this->submitHiddenForm($browser, '/super-admin/admins', 'POST', $payload);
            $browser->assertPathIs('/login')
                ->shot('Oktavia/sprint_2/TC.AdminCreate.005-step2-post');
        });

        $this->assertDatabaseMissing('users', ['email' => 'penyusup@abislulus.test']);
    }

    /**
     * Case ID  : TC.AdminCreate.006
     * Test Case: Parameter palsu role/status diabaikan; password tidak ditulis ulang ke HTML saat validasi gagal.
     * Expected : Akun tetap role admin & status active; nama/email mempertahankan old input, 'Rahasia123!' tidak ada di
     *            value input password/konfirmasi maupun HTML halaman, dan field error ber-aria-invalid.
     */
    public function test_tc_admin_create_006_anti_privilege_escalation_dan_password_tidak_kembali(): void
    {
        $super = $this->makeSuperAdmin();

        $this->browse(function (Browser $browser) use ($super) {
            // Langkah 1: POST dengan role & status palsu.
            $browser->loginAs($super)->visit('/super-admin/admins/create');
            $this->submitHiddenForm($browser, '/super-admin/admins', 'POST', [
                'name' => 'Admin Palsu',
                'email' => 'admin.palsu@abislulus.test',
                'password' => 'password123',
                'password_confirmation' => 'password123',
                'role' => 'super_admin',
                'status' => 'inactive',
            ]);
            $browser->assertPathIs('/super-admin/admins')
                ->assertSee('Akun admin berhasil dibuat.')
                ->shot('Oktavia/sprint_2/TC.AdminCreate.006-step1');

            // Langkah 2: password terisi, email tidak valid.
            $browser->visit('/super-admin/admins/create')->disableHtmlValidation();
            $this->relaxInput($browser, 'email-input', 'text');
            $this->fillAdminForm($browser, [
                'name' => 'Calon Admin',
                'email' => 'email-salah',
                'password' => 'Rahasia123!',
                'password_confirmation' => 'Rahasia123!',
            ]);
            $this->submitAdminForm($browser);

            $browser->assertPathIs('/super-admin/admins/create')
                ->assertSee('Format email tidak valid.')
                ->assertInputValue('@name-input', 'Calon Admin')
                ->assertInputValue('@email-input', 'email-salah')
                ->assertInputValue('@password-input', '')
                ->assertInputValue('@password-confirmation-input', '')
                ->assertAttribute('@email-input', 'aria-invalid', 'true')
                ->shot('Oktavia/sprint_2/TC.AdminCreate.006-step2');

            $this->assertStringNotContainsString('Rahasia123!', $this->pageHtml($browser));
        });

        $this->assertDatabaseHas('users', [
            'email' => 'admin.palsu@abislulus.test',
            'role' => UserRole::Admin->value,
            'status' => UserStatus::Active->value,
        ]);
        $this->assertDatabaseMissing('users', ['name' => 'Calon Admin']);
    }
}
