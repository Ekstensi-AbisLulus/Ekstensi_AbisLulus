<?php

namespace Tests\Feature;

use App\Enums\EventStatus;
use App\Enums\OrganizationType;
use App\Enums\UserStatus;
use App\Models\Article;
use App\Models\CareerEvent;
use App\Models\Course;
use App\Models\LearningMaterial;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Halaman publik /komunitas dan nama pengunggah yang memakai nama organisasi.
 */
class CommunityPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_only_active_communities_are_listed(): void
    {
        $community = $this->admin('Komunitas Aktif', OrganizationType::Community);
        $this->admin('Organisasi Biasa', OrganizationType::Organization);
        $this->admin('Komunitas Nonaktif', OrganizationType::Community, ['status' => UserStatus::Inactive]);
        $this->admin('Admin Tanpa Jenis', null);
        $user = User::factory()->create(['name' => 'User Biasa']);
        UserProfile::factory()->for($user)->create(['organization_type' => OrganizationType::Community, 'organization_name' => 'Komunitas Palsu User']);

        $this->get(route('communities.index'))
            ->assertOk()
            ->assertSee('Komunitas Aktif')
            ->assertSee(route('communities.show', $community))
            ->assertDontSee('Organisasi Biasa')
            ->assertDontSee('Komunitas Nonaktif')
            ->assertDontSee('Admin Tanpa Jenis')
            ->assertDontSee('Komunitas Palsu User');
    }

    public function test_card_shows_description_socials_counts_and_join_button(): void
    {
        $community = $this->admin('Komunitas Digital Talent', OrganizationType::Community, [], [
            'organization_description' => 'Tempat belajar skill digital untuk lulusan baru.',
            'instagram_url' => 'https://instagram.com/digitaltalent',
            'website_url' => 'https://digitaltalent.id',
            'linkedin_url' => null,
            'join_url' => 'https://chat.whatsapp.com/gabung-dt',
        ]);

        LearningMaterial::factory()->count(2)->create(['admin_id' => $community->id]);
        LearningMaterial::factory()->unpublished()->create(['admin_id' => $community->id]);
        LearningMaterial::factory()->create(['admin_id' => $community->id])->delete();
        CareerEvent::factory()->create(['admin_id' => $community->id]);
        CareerEvent::factory()->draft()->create(['admin_id' => $community->id]);

        $this->get(route('communities.index'))
            ->assertOk()
            ->assertSee('Tempat belajar skill digital untuk lulusan baru.')
            ->assertSee('2 materi')
            ->assertSee('1 kegiatan')
            ->assertSee('href="https://instagram.com/digitaltalent"', false)
            ->assertSee('href="https://digitaltalent.id"', false)
            ->assertDontSee('dusk="social-linkedin"', false)
            ->assertSee('href="https://chat.whatsapp.com/gabung-dt" target="_blank" rel="noopener noreferrer"', false)
            ->assertSee('Gabung Komunitas');
    }

    public function test_communities_can_be_searched_by_name(): void
    {
        $this->admin('Komunitas Desain Bandung', OrganizationType::Community);
        $this->admin('Komunitas Data Jakarta', OrganizationType::Community);

        $this->get(route('communities.index', ['q' => 'desain']))
            ->assertOk()
            ->assertSee('Komunitas Desain Bandung')
            ->assertDontSee('Komunitas Data Jakarta');

        $this->get(route('communities.index', ['q' => 'tidak-ada']))
            ->assertOk()
            ->assertSee('Komunitas tidak ditemukan');
    }

    public function test_empty_state_when_no_community(): void
    {
        $this->get(route('communities.index'))
            ->assertOk()
            ->assertSee('Belum ada komunitas');
    }

    public function test_detail_shows_profile_courses_and_upcoming_events(): void
    {
        $community = $this->admin('Komunitas Karier Muda', OrganizationType::Community, [], [
            'organization_description' => 'Deskripsi lengkap komunitas karier muda.',
            'join_url' => 'https://t.me/kariermuda',
        ]);
        Course::factory()->create(['admin_id' => $community->id, 'title' => 'Kelas CV Publik']);
        Course::factory()->unpublished()->create(['admin_id' => $community->id, 'title' => 'Kelas Draf']);
        CareerEvent::factory()->create(['admin_id' => $community->id, 'title' => 'Webinar Mendatang', 'start_at' => now()->addDays(3), 'end_at' => now()->addDays(3)->addHours(2)]);
        CareerEvent::factory()->create(['admin_id' => $community->id, 'title' => 'Webinar Lampau', 'start_at' => now()->subDays(3), 'end_at' => now()->subDays(3)->addHours(2), 'status' => EventStatus::Completed]);
        CareerEvent::factory()->draft()->create(['admin_id' => $community->id, 'title' => 'Webinar Draf', 'start_at' => now()->addDays(5), 'end_at' => now()->addDays(5)->addHours(2)]);

        $this->get(route('communities.show', $community))
            ->assertOk()
            ->assertSee('Komunitas Karier Muda')
            ->assertSee('Deskripsi lengkap komunitas karier muda.')
            ->assertSee('href="https://t.me/kariermuda" target="_blank" rel="noopener noreferrer"', false)
            ->assertSee('Kelas CV Publik')
            ->assertDontSee('Kelas Draf')
            ->assertSee('Webinar Mendatang')
            ->assertDontSee('Webinar Lampau')
            ->assertDontSee('Webinar Draf');
    }

    public function test_detail_returns_404_for_non_community(): void
    {
        $organization = $this->admin('Organisasi X', OrganizationType::Organization);
        $inactive = $this->admin('Komunitas Off', OrganizationType::Community, ['status' => UserStatus::Inactive]);
        $user = User::factory()->create();

        $this->get(route('communities.show', $organization))->assertNotFound();
        $this->get(route('communities.show', $inactive))->assertNotFound();
        $this->get(route('communities.show', $user))->assertNotFound();
        $this->get('/komunitas/999999')->assertNotFound();
    }

    public function test_navbar_has_community_menu(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('href="'.route('communities.index').'"', false)
            ->assertSee('Komunitas');

        $this->get(route('communities.index'))
            ->assertSee('class="nav-link active"', false);
    }

    public function test_uploader_name_uses_organization_name_on_public_pages(): void
    {
        $withOrg = $this->admin('Komunitas Pengunggah', OrganizationType::Organization);
        $withoutOrg = User::factory()->admin()->create(['name' => 'Admin Tanpa Organisasi']);

        $material = LearningMaterial::factory()->create(['admin_id' => $withOrg->id, 'title' => 'Materi Organisasi']);
        $plain = LearningMaterial::factory()->create(['admin_id' => $withoutOrg->id, 'title' => 'Materi Admin Biasa']);
        $course = Course::factory()->create(['admin_id' => $withOrg->id]);

        $this->get(route('materials.index'))->assertOk()
            ->assertSee('Komunitas Pengunggah')
            ->assertSee('Admin Tanpa Organisasi');
        $this->get(route('materials.show', $material))->assertOk()->assertSee('Komunitas Pengunggah');
        $this->get(route('materials.show', $plain))->assertOk()->assertSee('Admin Tanpa Organisasi');
        $this->get(route('courses.show', $course))->assertOk()->assertSee('Komunitas Pengunggah');

        $author = User::factory()->superAdmin()->create(['name' => 'Penulis Asli']);
        UserProfile::factory()->for($author)->create(['organization_name' => 'Redaksi AbisLulus']);
        $article = Article::factory()->create(['super_admin_id' => $author->id]);

        $this->get(route('articles.show', $article))->assertOk()
            ->assertSee('Redaksi AbisLulus')
            ->assertDontSee('Penulis Asli');
    }

    /**
     * @param  array<string, mixed>  $userAttributes
     * @param  array<string, mixed>  $profile
     */
    private function admin(string $organizationName, ?OrganizationType $type, array $userAttributes = [], array $profile = []): User
    {
        $admin = User::factory()->admin()->create($userAttributes + ['name' => 'Pengelola '.$organizationName]);

        UserProfile::factory()->for($admin)->create(array_merge([
            'organization_type' => $type,
            'organization_name' => $organizationName,
            'join_url' => $type === OrganizationType::Community ? 'https://chat.whatsapp.com/'.Str::slug($organizationName) : null,
        ], $profile));

        return $admin;
    }
}
