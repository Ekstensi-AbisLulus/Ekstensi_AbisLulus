<?php

namespace Tests\Feature\SuperAdmin;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminCreateTest extends TestCase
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
    private function validData(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Rina Kartika',
            'email' => 'rina.admin@abislulus.test',
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ], $overrides);
    }

    public function test_super_admin_can_open_create_admin_form(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();

        $this->actingAs($superAdmin)
            ->get(route('super-admin.admins.create'))
            ->assertOk()
            ->assertSee('Tambah Akun Admin')
            ->assertSee('Buat Akun Admin Baru')
            ->assertSee('dusk="admin-form"', false)
            ->assertSee('name="name"', false)
            ->assertSee('name="email"', false)
            ->assertSee('name="password"', false)
            ->assertSee('name="password_confirmation"', false)
            ->assertSee('data-password-toggle="password"', false)
            ->assertSee('data-password-toggle="password_confirmation"', false)
            ->assertDontSee('name="role"', false)
            ->assertDontSee('name="status"', false);
    }

    public function test_super_admin_can_create_admin_with_profile_hashed_password_and_stays_logged_in(): void
    {
        Mail::fake();
        Notification::fake();

        $superAdmin = User::factory()->superAdmin()->create();

        $response = $this->actingAs($superAdmin)
            ->post(route('super-admin.admins.store'), $this->validData([
                'name' => '  Rina Kartika  ',
                'email' => '  Rina.Admin@AbisLulus.TEST  ',
                'password' => 'RahasiaAdmin99!',
                'password_confirmation' => 'RahasiaAdmin99!',
            ]));

        $expectedFlash = 'Akun admin berhasil dibuat. Sampaikan email dan password ke admin terkait.';

        $response->assertRedirect(route('super-admin.admins.index'))
            ->assertSessionHas('success', $expectedFlash);

        $this->assertStringNotContainsString('RahasiaAdmin99!', (string) session('success'));
        $this->assertAuthenticatedAs($superAdmin);

        $admin = User::where('email', 'rina.admin@abislulus.test')->firstOrFail();

        $this->assertSame('Rina Kartika', $admin->name);
        $this->assertSame(UserRole::Admin, $admin->role);
        $this->assertSame(UserStatus::Active, $admin->status);
        $this->assertNotSame('RahasiaAdmin99!', $admin->getRawOriginal('password'));
        $this->assertTrue(Hash::check('RahasiaAdmin99!', $admin->password));
        $this->assertDatabaseHas('user_profiles', ['user_id' => $admin->id]);

        Mail::assertNothingSent();
        Notification::assertNothingSent();
    }

    public function test_newly_created_admin_can_login_and_is_redirected_to_admin_dashboard(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();

        $this->actingAs($superAdmin)
            ->post(route('super-admin.admins.store'), $this->validData([
                'email' => 'admin.baru@abislulus.test',
                'password' => 'password123',
                'password_confirmation' => 'password123',
            ]))
            ->assertRedirect(route('super-admin.admins.index'));

        $this->post(route('logout'));
        $this->assertGuest();

        $this->post('/login', [
            'email' => 'admin.baru@abislulus.test',
            'password' => 'password123',
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs(User::where('email', 'admin.baru@abislulus.test')->firstOrFail());
    }

    public function test_role_and_status_sent_in_request_are_ignored(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();

        $this->actingAs($superAdmin)
            ->post(route('super-admin.admins.store'), $this->validData([
                'email' => 'percobaan.role@abislulus.test',
                'role' => UserRole::SuperAdmin->value,
                'status' => UserStatus::Inactive->value,
            ]))
            ->assertRedirect(route('super-admin.admins.index'));

        $admin = User::where('email', 'percobaan.role@abislulus.test')->firstOrFail();
        $this->assertSame(UserRole::Admin, $admin->role);
        $this->assertSame(UserStatus::Active, $admin->status);
    }

    public function test_duplicate_email_is_rejected_including_case_difference(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        User::factory()->admin()->create(['email' => 'duplikat@abislulus.test']);

        $this->actingAs($superAdmin)
            ->from(route('super-admin.admins.create'))
            ->post(route('super-admin.admins.store'), $this->validData([
                'email' => '  DUPLIKAT@ABISLULUS.TEST  ',
            ]))
            ->assertRedirect(route('super-admin.admins.create'))
            ->assertSessionHasErrors(['email' => 'Email sudah terdaftar. Gunakan email lain.']);

        $this->assertSame(2, User::count());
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
                ['email' => 'bukan-format-email'],
                'email',
                'Format email tidak valid.',
            ],
            'email > 150 karakter' => [
                ['email' => str_repeat('a', 140).'@example.com'],
                'email',
                'Email maksimal 150 karakter.',
            ],
            'password kosong' => [
                ['password' => '', 'password_confirmation' => ''],
                'password',
                'Password wajib diisi.',
            ],
            'password < 8 karakter' => [
                ['password' => '1234567', 'password_confirmation' => '1234567'],
                'password',
                'Password minimal 8 karakter.',
            ],
            'konfirmasi password tidak cocok' => [
                ['password' => 'rahasia123', 'password_confirmation' => 'berbeda123'],
                'password',
                'Konfirmasi password tidak cocok.',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidData')]
    public function test_admin_creation_validation(array $overrides, string $field, string $message): void
    {
        $superAdmin = User::factory()->superAdmin()->create();

        $this->actingAs($superAdmin)
            ->from(route('super-admin.admins.create'))
            ->post(route('super-admin.admins.store'), $this->validData($overrides))
            ->assertRedirect(route('super-admin.admins.create'))
            ->assertSessionHasErrors([$field => $message]);

        $this->assertSame(1, User::count());
    }

    public function test_password_is_never_repopulated_after_validation_failure_and_errors_are_accessible(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();

        $this->actingAs($superAdmin)
            ->followingRedirects()
            ->from(route('super-admin.admins.create'))
            ->post(route('super-admin.admins.store'), $this->validData([
                'name' => 'Admin Uji',
                'email' => 'admin.uji@abislulus.test',
                'password' => 'rahasia123',
                'password_confirmation' => 'tidak-cocok',
            ]))
            ->assertSee('Konfirmasi password tidak cocok.')
            ->assertSee('value="Admin Uji"', false)
            ->assertSee('value="admin.uji@abislulus.test"', false)
            ->assertDontSee('rahasia123')
            ->assertDontSee('tidak-cocok')
            ->assertSee('aria-invalid="true" aria-describedby="password-error"', false)
            ->assertSee('id="password-error"', false);
    }

    public function test_admin_and_user_are_forbidden_and_guest_is_redirected(): void
    {
        $this->get(route('super-admin.admins.create'))->assertRedirect('/login');
        $this->post(route('super-admin.admins.store'), $this->validData())->assertRedirect('/login');

        foreach ([User::factory()->create(), User::factory()->admin()->create()] as $unauthorizedUser) {
            $this->actingAs($unauthorizedUser)
                ->get(route('super-admin.admins.create'))
                ->assertForbidden();

            $this->actingAs($unauthorizedUser)
                ->post(route('super-admin.admins.store'), $this->validData())
                ->assertForbidden();
        }

        $this->assertSame(2, User::count());
    }
}
