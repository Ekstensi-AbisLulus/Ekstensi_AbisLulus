<?php

namespace Tests\Feature\Admin;

use App\Enums\OrganizationType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Card "Organisasi / Komunitas" di /admin/profil (khusus role admin).
 */
class OrganizationProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('public');
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Rina Pratiwi',
            'phone' => '081234567890',
            'organization_type' => 'komunitas',
            'organization_name' => 'Komunitas Digital Talent',
            'organization_description' => 'Belajar skill digital bersama.',
            'instagram_url' => 'https://instagram.com/digitaltalent',
            'linkedin_url' => 'https://www.linkedin.com/company/digitaltalent',
            'website_url' => 'https://digitaltalent.id',
            'join_url' => 'https://chat.whatsapp.com/abc123',
        ], $overrides);
    }

    public function test_admin_sees_organization_card_with_radio_and_fields(): void
    {
        $admin = User::factory()->admin()->withProfile()->create();

        $this->actingAs($admin)->get('/admin/profil')
            ->assertOk()
            ->assertSee('Organisasi / Komunitas')
            ->assertSee('name="organization_type"', false)
            ->assertSee('value="organisasi"', false)
            ->assertSee('value="komunitas"', false)
            ->assertSee('name="organization_name"', false)
            ->assertSee('name="instagram_url"', false)
            ->assertSee('name="linkedin_url"', false)
            ->assertSee('name="website_url"', false)
            ->assertSee('name="join_url"', false)
            ->assertDontSee('name="institution"', false);
    }

    public function test_admin_can_save_community_profile(): void
    {
        $admin = User::factory()->admin()->withProfile()->create();

        $this->actingAs($admin)->from('/admin/profil')
            ->put('/admin/profil', $this->payload())
            ->assertRedirect('/admin/profil')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Profil berhasil disimpan');

        $profile = $admin->profile()->first();
        $this->assertSame(OrganizationType::Community, $profile->organization_type);
        $this->assertSame('Komunitas Digital Talent', $profile->organization_name);
        $this->assertSame('Belajar skill digital bersama.', $profile->organization_description);
        $this->assertSame('https://instagram.com/digitaltalent', $profile->instagram_url);
        $this->assertSame('https://www.linkedin.com/company/digitaltalent', $profile->linkedin_url);
        $this->assertSame('https://digitaltalent.id', $profile->website_url);
        $this->assertSame('https://chat.whatsapp.com/abc123', $profile->join_url);

        $this->get('/admin/profil')
            ->assertSee('value="komunitas" dusk="organization-type-komunitas"', false)
            ->assertSee('value="Komunitas Digital Talent"', false);
    }

    public function test_organization_can_be_saved_without_join_url_and_optional_fields(): void
    {
        $admin = User::factory()->admin()->withProfile(['instagram_url' => 'https://instagram.com/lama'])->create();

        $this->actingAs($admin)
            ->put('/admin/profil', $this->payload([
                'organization_type' => 'organisasi',
                'organization_description' => '',
                'instagram_url' => '',
                'linkedin_url' => '',
                'website_url' => '',
                'join_url' => '',
            ]))
            ->assertSessionHasNoErrors();

        $profile = $admin->profile()->first();
        $this->assertSame(OrganizationType::Organization, $profile->organization_type);
        $this->assertNull($profile->join_url);
        $this->assertNull($profile->instagram_url, 'URL yang dikosongkan ikut terhapus');
    }

    public function test_join_url_is_required_for_community(): void
    {
        $admin = User::factory()->admin()->withProfile()->create();

        $this->actingAs($admin)->from('/admin/profil')
            ->followingRedirects()
            ->put('/admin/profil', $this->payload(['join_url' => '']))
            ->assertSee('Link gabung wajib diisi untuk komunitas.')
            ->assertSee('is-invalid', false);

        $this->assertNull($admin->profile()->first()->organization_type);
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidData(): array
    {
        return [
            'jenis kosong' => [['organization_type' => ''], 'organization_type', 'Jenis wajib dipilih (Organisasi atau Komunitas).'],
            'jenis di luar pilihan' => [['organization_type' => 'perusahaan'], 'organization_type', 'Jenis harus Organisasi atau Komunitas.'],
            'nama kosong' => [['organization_name' => ''], 'organization_name', 'Nama organisasi/komunitas wajib diisi.'],
            'nama > 150' => [['organization_name' => str_repeat('a', 151)], 'organization_name', 'Nama organisasi/komunitas maksimal 150 karakter.'],
            'deskripsi > 1000' => [['organization_description' => str_repeat('a', 1001)], 'organization_description', 'Deskripsi maksimal 1000 karakter.'],
            'instagram bukan URL' => [['instagram_url' => 'instagram.com/abc'], 'instagram_url', 'Link Instagram harus berupa URL yang valid (diawali http:// atau https://).'],
            'linkedin bukan URL' => [['linkedin_url' => 'bukan url'], 'linkedin_url', 'Link LinkedIn harus berupa URL yang valid (diawali http:// atau https://).'],
            'website skema berbahaya' => [['website_url' => 'javascript:alert(1)'], 'website_url', 'Link website harus berupa URL yang valid (diawali http:// atau https://).'],
            'link gabung bukan URL' => [['join_url' => 'grup wa'], 'join_url', 'Link gabung harus berupa URL yang valid (diawali http:// atau https://).'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidData')]
    public function test_organization_validation(array $overrides, string $field, string $message): void
    {
        $admin = User::factory()->admin()->withProfile()->create();

        $this->actingAs($admin)
            ->put('/admin/profil', $this->payload($overrides))
            ->assertSessionHasErrors([$field => $message]);
    }

    public function test_organization_name_falls_back_to_old_institution(): void
    {
        $admin = User::factory()->admin()->withProfile(['institution' => 'Komunitas Lama', 'organization_name' => null])->create();

        $this->actingAs($admin)->get('/admin/profil')
            ->assertOk()
            ->assertSee('id="organization_name" name="organization_name"', false)
            ->assertSee('value="Komunitas Lama"', false);
    }

    public function test_super_admin_does_not_see_card_and_saves_without_organization(): void
    {
        $superAdmin = User::factory()->superAdmin()->withProfile()->create();

        $this->actingAs($superAdmin)->get('/admin/profil')
            ->assertOk()
            ->assertDontSee('dusk="organization-card"', false)
            ->assertSee('name="institution"', false);

        $this->actingAs($superAdmin)
            ->put('/admin/profil', [
                'name' => 'Super Admin',
                'phone' => '081234567890',
                'institution' => 'Tim AbisLulus',
            ])
            ->assertSessionHasNoErrors();

        $profile = $superAdmin->profile()->first();
        $this->assertSame('Tim AbisLulus', $profile->institution);
        $this->assertNull($profile->organization_type);
    }
}
