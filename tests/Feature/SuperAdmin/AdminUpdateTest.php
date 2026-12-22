<?php

namespace Tests\Feature\SuperAdmin;

use App\Enums\OrganizationType;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminUpdateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validData(User $admin, array $overrides = []): array
    {
        return array_merge([
            'name' => $admin->name,
            'email' => $admin->email,
            'status' => $admin->status->value,
            'password' => '',
            'password_confirmation' => '',
        ], $overrides);
    }

    public function test_super_admin_can_open_edit_admin_form_prefilled_without_profile_or_role_fields(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create([
            'name' => 'Rina Kartika',
            'email' => 'rina@abislulus.test',
            'status' => UserStatus::Active,
        ]);

        $this->actingAs($superAdmin)
            ->get(route('super-admin.admins.edit', $admin))
            ->assertOk()
            ->assertSee('Ubah Akun Admin')
            ->assertSee('value="Rina Kartika"', false)
            ->assertSee('value="rina@abislulus.test"', false)
            ->assertSee('Reset Password')
            ->assertSee('Admin tidak bisa login. Kontennya tetap tampil, tetapi komunitasnya hilang dari halaman Komunitas.')
            ->assertSee('dusk="admin-form"', false)
            ->assertSee('dusk="status-select"', false)
            ->assertSee('dusk="inactive-warning"', false)
            ->assertSee('data-password-toggle="password"', false)
            ->assertSee('data-password-toggle="password_confirmation"', false)
            ->assertDontSee('name="role"', false)
            ->assertDontSee('name="organization_name"', false)
            ->assertDontSee('name="bio"', false)
            ->assertDontSee('name="avatar"', false);
    }

    public function test_super_admin_can_update_admin_name_and_email_and_keep_own_email(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create([
            'name' => 'Admin Lama',
            'email' => 'lama@abislulus.test',
        ]);

        // Ubah nama & email.
        $this->actingAs($superAdmin)
            ->put(route('super-admin.admins.update', $admin), $this->validData($admin, [
                'name' => '  Admin Baru  ',
                'email' => '  BARU@ABISLULUS.TEST  ',
            ]))
            ->assertRedirect(route('super-admin.admins.index'))
            ->assertSessionHas('success', 'Akun admin berhasil diperbarui.');

        $admin->refresh();
        $this->assertSame('Admin Baru', $admin->name);
        $this->assertSame('baru@abislulus.test', $admin->email);

        // Simpan ulang dengan email yang sama milik sendiri harus diterima.
        $this->actingAs($superAdmin)
            ->put(route('super-admin.admins.update', $admin), $this->validData($admin, [
                'name' => 'Admin Baru Lagi',
                'email' => 'baru@abislulus.test',
            ]))
            ->assertRedirect(route('super-admin.admins.index'))
            ->assertSessionHas('success', 'Akun admin berhasil diperbarui.');

        $this->assertSame('Admin Baru Lagi', $admin->fresh()->name);
    }

    public function test_email_owned_by_another_account_is_rejected(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create(['email' => 'admin1@abislulus.test']);
        User::factory()->create(['email' => 'terpakai@abislulus.test']);

        $this->actingAs($superAdmin)
            ->from(route('super-admin.admins.edit', $admin))
            ->put(route('super-admin.admins.update', $admin), $this->validData($admin, [
                'email' => '  TERPAKAI@ABISLULUS.TEST  ',
            ]))
            ->assertRedirect(route('super-admin.admins.edit', $admin))
            ->assertSessionHasErrors(['email' => 'Email sudah terdaftar. Gunakan email lain.']);

        $this->assertSame('admin1@abislulus.test', $admin->fresh()->email);
    }

    public function test_blank_password_does_not_change_existing_hash_or_remember_token(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create([
            'password' => 'password-awal-123',
            'remember_token' => 'token-lama-tetap-sama',
        ]);

        $originalHash = $admin->getRawOriginal('password');

        $this->actingAs($superAdmin)
            ->put(route('super-admin.admins.update', $admin), $this->validData($admin, [
                'name' => 'Nama Diubah Tanpa Reset',
                'password' => '',
                'password_confirmation' => '',
            ]))
            ->assertRedirect(route('super-admin.admins.index'))
            ->assertSessionHas('success', 'Akun admin berhasil diperbarui.');

        $admin->refresh();
        $this->assertSame($originalHash, $admin->getRawOriginal('password'));
        $this->assertSame('token-lama-tetap-sama', $admin->remember_token);
    }

    public function test_reset_password_updates_hash_rotates_remember_token_and_allows_login(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create([
            'email' => 'reset.admin@abislulus.test',
            'password' => 'password-lama',
            'remember_token' => 'token-sebelum-reset',
        ]);

        $oldHash = $admin->getRawOriginal('password');

        $this->actingAs($superAdmin)
            ->put(route('super-admin.admins.update', $admin), $this->validData($admin, [
                'password' => 'password-baru-99',
                'password_confirmation' => 'password-baru-99',
            ]))
            ->assertRedirect(route('super-admin.admins.index'))
            ->assertSessionHas('success', 'Akun admin berhasil diperbarui.');

        $admin->refresh();
        $this->assertNotSame($oldHash, $admin->getRawOriginal('password'));
        $this->assertTrue(Hash::check('password-baru-99', $admin->password));
        $this->assertNotSame('token-sebelum-reset', $admin->remember_token);
        $this->assertNotEmpty($admin->remember_token);

        // Logout super admin lalu pastikan admin bisa login dengan password baru (dan gagal dengan password lama).
        $this->post(route('logout'));

        $this->post('/login', [
            'email' => 'reset.admin@abislulus.test',
            'password' => 'password-lama',
        ])->assertSessionHasErrors('email');

        $this->post('/login', [
            'email' => 'reset.admin@abislulus.test',
            'password' => 'password-baru-99',
        ])->assertRedirect(route('admin.dashboard'));
    }

    public function test_reset_password_deletes_database_sessions_for_target_admin_when_driver_is_database(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create();
        $otherUser = User::factory()->create();

        DB::table('sessions')->insert([
            [
                'id' => 'sess-admin-1',
                'user_id' => $admin->id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'PHPUnit',
                'payload' => 'a:0:{}',
                'last_activity' => time(),
            ],
            [
                'id' => 'sess-other-1',
                'user_id' => $otherUser->id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'PHPUnit',
                'payload' => 'a:0:{}',
                'last_activity' => time(),
            ],
        ]);

        config(['session.driver' => 'database']);

        try {
            $this->actingAs($superAdmin)
                ->put(route('super-admin.admins.update', $admin), $this->validData($admin, [
                    'password' => 'password-baru-db',
                    'password_confirmation' => 'password-baru-db',
                ]))
                ->assertRedirect(route('super-admin.admins.index'));
        } finally {
            config(['session.driver' => 'array']);
        }

        $this->assertDatabaseMissing('sessions', ['id' => 'sess-admin-1']);
        $this->assertDatabaseHas('sessions', ['id' => 'sess-other-1']);
    }

    public function test_deactivated_admin_cannot_login_active_session_is_logged_out_and_community_is_hidden(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create([
            'email' => 'nonaktif.admin@abislulus.test',
            'password' => 'password123',
            'status' => UserStatus::Active,
        ]);
        $admin->profile()->create([
            'organization_type' => OrganizationType::Community,
            'organization_name' => 'Komunitas Uji Nonaktif',
            'join_url' => 'https://chat.whatsapp.com/uji-nonaktif',
        ]);

        $this->get(route('communities.index'))
            ->assertOk()
            ->assertSee('Komunitas Uji Nonaktif');

        $this->actingAs($superAdmin)
            ->put(route('super-admin.admins.update', $admin), $this->validData($admin, [
                'status' => UserStatus::Inactive->value,
            ]))
            ->assertRedirect(route('super-admin.admins.index'))
            ->assertSessionHas('success', 'Akun admin berhasil diperbarui.');

        $admin->refresh();
        $this->assertSame(UserStatus::Inactive, $admin->status);

        // Komunitas hilang dari halaman publik /komunitas.
        $this->get(route('communities.index'))
            ->assertOk()
            ->assertDontSee('Komunitas Uji Nonaktif');

        // Sesi yang masih berjalan atas nama admin nonaktif otomatis dikeluarkan oleh EnsureUserHasRole.
        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => 'Akun dinonaktifkan. Silakan hubungi admin.']);

        $this->assertGuest();

        // Percobaan login baru ditolak.
        $this->post('/login', [
            'email' => 'nonaktif.admin@abislulus.test',
            'password' => 'password123',
        ])->assertSessionHasErrors(['email' => 'Akun dinonaktifkan. Silakan hubungi admin.']);
    }

    public function test_role_cannot_be_changed_through_update_input(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($superAdmin)
            ->put(route('super-admin.admins.update', $admin), $this->validData($admin, [
                'role' => UserRole::SuperAdmin->value,
            ]))
            ->assertRedirect(route('super-admin.admins.index'));

        $this->assertSame(UserRole::Admin, $admin->fresh()->role);
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidData(): array
    {
        return [
            'nama kosong' => [
                ['name' => '   '],
                'name',
                'Nama lengkap wajib diisi.',
            ],
            'nama > 100 karakter' => [
                ['name' => str_repeat('a', 101)],
                'name',
                'Nama lengkap maksimal 100 karakter.',
            ],
            'email kosong' => [
                ['email' => ''],
                'email',
                'Email wajib diisi.',
            ],
            'email tidak valid' => [
                ['email' => 'bukan-email'],
                'email',
                'Format email tidak valid.',
            ],
            'status kosong' => [
                ['status' => ''],
                'status',
                'Status akun wajib dipilih.',
            ],
            'status tidak valid' => [
                ['status' => 'suspended'],
                'status',
                'Status akun tidak valid.',
            ],
            'password < 8 karakter' => [
                ['password' => '1234567', 'password_confirmation' => '1234567'],
                'password',
                'Password minimal 8 karakter.',
            ],
            'konfirmasi password tidak cocok' => [
                ['password' => 'password-baru', 'password_confirmation' => 'tidak-sama'],
                'password',
                'Konfirmasi password tidak cocok.',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidData')]
    public function test_update_validation_errors(array $overrides, string $field, string $message): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($superAdmin)
            ->from(route('super-admin.admins.edit', $admin))
            ->put(route('super-admin.admins.update', $admin), $this->validData($admin, $overrides))
            ->assertRedirect(route('super-admin.admins.edit', $admin))
            ->assertSessionHasErrors([$field => $message]);
    }

    public function test_password_is_not_repopulated_after_validation_failure(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($superAdmin)
            ->followingRedirects()
            ->from(route('super-admin.admins.edit', $admin))
            ->put(route('super-admin.admins.update', $admin), $this->validData($admin, [
                'password' => 'rahasia-gagal-1',
                'password_confirmation' => 'rahasia-gagal-2',
            ]))
            ->assertSee('Konfirmasi password tidak cocok.')
            ->assertDontSee('rahasia-gagal-1')
            ->assertDontSee('rahasia-gagal-2')
            ->assertSee('aria-invalid="true" aria-describedby="password-error"', false);
    }

    public function test_non_admin_user_ids_return_404_on_edit_and_update(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $otherSuperAdmin = User::factory()->superAdmin()->create();
        $regularUser = User::factory()->create();

        foreach ([$regularUser, $otherSuperAdmin, $superAdmin] as $nonAdmin) {
            $this->actingAs($superAdmin)
                ->get(route('super-admin.admins.edit', $nonAdmin))
                ->assertNotFound();

            $this->actingAs($superAdmin)
                ->put(route('super-admin.admins.update', $nonAdmin), [
                    'name' => 'Coba Ubah',
                    'email' => $nonAdmin->email,
                    'status' => UserStatus::Inactive->value,
                ])
                ->assertNotFound();

            $this->assertSame(UserStatus::Active, $nonAdmin->fresh()->status);
        }
    }

    public function test_admin_and_user_are_forbidden_and_guest_is_redirected_on_edit_and_update(): void
    {
        $targetAdmin = User::factory()->admin()->create();
        $payload = $this->validData($targetAdmin, ['name' => 'Ubah Tidak Sah']);

        $this->get(route('super-admin.admins.edit', $targetAdmin))->assertRedirect('/login');
        $this->put(route('super-admin.admins.update', $targetAdmin), $payload)->assertRedirect('/login');

        foreach ([User::factory()->create(), User::factory()->admin()->create()] as $unauthorizedUser) {
            $this->actingAs($unauthorizedUser)
                ->get(route('super-admin.admins.edit', $targetAdmin))
                ->assertForbidden();

            $this->actingAs($unauthorizedUser)
                ->put(route('super-admin.admins.update', $targetAdmin), $payload)
                ->assertForbidden();
        }

        $this->assertNotSame('Ubah Tidak Sah', $targetAdmin->fresh()->name);
    }
}
