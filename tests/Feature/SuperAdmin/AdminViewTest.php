<?php

namespace Tests\Feature\SuperAdmin;

use App\Enums\OrganizationType;
use App\Enums\UserStatus;
use App\Models\CareerEvent;
use App\Models\Course;
use App\Models\LearningMaterial;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminViewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_index_lists_only_admin_role_ordered_latest_with_pagination_and_without_delete_button(): void
    {
        $superAdmin = User::factory()->superAdmin()->create([
            'name' => 'Super Admin Utama',
            'email' => 'superadmin@abislulus.test',
        ]);

        $regularUser = User::factory()->create([
            'name' => 'Pengguna Biasa',
            'email' => 'pengguna@abislulus.test',
        ]);

        $admins = collect();
        foreach (range(1, 11) as $i) {
            $admin = User::factory()->admin()->create([
                'name' => sprintf('Admin Nomor %02d', $i),
                'email' => sprintf('admin%02d@abislulus.test', $i),
                'remember_token' => 'secret-token-'.$i,
                'created_at' => now()->subDays(20 - $i),
            ]);
            $admin->profile()->create([
                'organization_name' => $i === 11 ? 'Komunitas Karier Nusantara' : null,
                'organization_type' => $i === 11 ? OrganizationType::Community : null,
            ]);
            $admins->push($admin);
        }

        $newestAdmin = $admins->last();
        $oldestAdmin = $admins->first();

        $response = $this->actingAs($superAdmin)
            ->get(route('super-admin.admins.index'));

        $response->assertOk()
            ->assertSee('+ Tambah Akun Admin')
            ->assertSee('Admin Nomor 11')
            ->assertSee('Komunitas Karier Nusantara')
            ->assertSee('Admin Nomor 02')
            ->assertDontSee('Admin Nomor 01')
            ->assertDontSee($regularUser->name)
            ->assertDontSee($regularUser->email)
            ->assertDontSee('superadmin@abislulus.test')
            ->assertDontSee($newestAdmin->password)
            ->assertDontSee('secret-token-11')
            ->assertSee('dusk="view-'.$newestAdmin->id.'"', false)
            ->assertSee('dusk="edit-'.$newestAdmin->id.'"', false)
            ->assertDontSee('dusk="delete-'.$newestAdmin->id.'"', false);

        $this->actingAs($superAdmin)
            ->get(route('super-admin.admins.index', ['page' => 2]))
            ->assertOk()
            ->assertSee($oldestAdmin->name)
            ->assertDontSee($newestAdmin->name);
    }

    public function test_search_by_name_or_email_does_not_leak_other_roles(): void
    {
        $superAdmin = User::factory()->superAdmin()->create([
            'name' => 'Pengelola Utama',
            'email' => 'utama@abislulus.test',
        ]);

        User::factory()->superAdmin()->create([
            'name' => 'Siti Super',
            'email' => 'siti.super@abislulus.test',
        ]);

        User::factory()->create([
            'name' => 'Siti Learner',
            'email' => 'siti.learner@abislulus.test',
        ]);

        $matchingByName = User::factory()->admin()->create([
            'name' => 'Siti Pengelola',
            'email' => 'pengelola1@abislulus.test',
        ]);

        $matchingByEmail = User::factory()->admin()->create([
            'name' => 'Budi Santoso',
            'email' => 'siti.tim@abislulus.test',
        ]);

        $otherAdmin = User::factory()->admin()->create([
            'name' => 'Dedi Pratama',
            'email' => 'dedi@abislulus.test',
        ]);

        $response = $this->actingAs($superAdmin)
            ->get(route('super-admin.admins.index', ['search' => 'siti']));

        $response->assertOk()
            ->assertSee($matchingByName->name)
            ->assertSee($matchingByEmail->name)
            ->assertDontSee($otherAdmin->name)
            ->assertDontSee('Siti Learner')
            ->assertDontSee('siti.learner@abislulus.test')
            ->assertDontSee('Siti Super')
            ->assertDontSee('siti.super@abislulus.test');

        $this->assertSame(
            [$matchingByEmail->id, $matchingByName->id],
            $response->viewData('admins')->pluck('id')->all()
        );
    }

    public function test_index_supports_status_filter_and_empty_states(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();

        // Empty state: belum ada akun admin sama sekali.
        $this->actingAs($superAdmin)
            ->get(route('super-admin.admins.index'))
            ->assertOk()
            ->assertSee('Belum ada akun admin')
            ->assertSee('+ Tambah Akun Admin');

        $activeAdmin = User::factory()->admin()->create([
            'name' => 'Admin Aktif Satu',
            'status' => UserStatus::Active,
        ]);

        $inactiveAdmin = User::factory()->admin()->inactive()->create([
            'name' => 'Admin Nonaktif Satu',
        ]);

        $this->actingAs($superAdmin)
            ->get(route('super-admin.admins.index', ['status' => UserStatus::Active->value]))
            ->assertOk()
            ->assertSee($activeAdmin->name)
            ->assertDontSee($inactiveAdmin->name);

        $this->actingAs($superAdmin)
            ->get(route('super-admin.admins.index', ['status' => UserStatus::Inactive->value]))
            ->assertOk()
            ->assertSee($inactiveAdmin->name)
            ->assertDontSee($activeAdmin->name);

        // Empty state: hasil pencarian kosong.
        $this->actingAs($superAdmin)
            ->get(route('super-admin.admins.index', ['search' => 'tidak-ada-nama-ini']))
            ->assertOk()
            ->assertSee('Tidak ada akun admin yang cocok')
            ->assertSee('Reset Pencarian');
    }

    public function test_index_avoids_n_plus_one_queries(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $superAdmin->profile()->create();

        foreach (range(1, 5) as $i) {
            $admin = User::factory()->admin()->create();
            $admin->profile()->create(['organization_name' => 'Org '.$i]);
            Course::factory()->create(['admin_id' => $admin->id]);
        }

        // Warmup sesi auth agar jumlah query antara 5 dan 10 admin sebanding.
        $this->actingAs($superAdmin)
            ->get(route('super-admin.admins.index'))
            ->assertOk();

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->actingAs($superAdmin)
            ->get(route('super-admin.admins.index'))
            ->assertOk();

        $queriesWithFive = count(DB::getQueryLog());

        foreach (range(6, 10) as $i) {
            $admin = User::factory()->admin()->create();
            $admin->profile()->create(['organization_name' => 'Org '.$i]);
            Course::factory()->create(['admin_id' => $admin->id]);
        }

        DB::flushQueryLog();

        $this->actingAs($superAdmin)
            ->get(route('super-admin.admins.index'))
            ->assertOk();

        $queriesWithTen = count(DB::getQueryLog());

        $this->assertSame($queriesWithFive, $queriesWithTen);
    }

    public function test_show_displays_admin_profile_content_counts_and_five_latest_contents(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();

        $admin = User::factory()->admin()->create([
            'name' => 'Nadia Kusuma',
            'email' => 'nadia.admin@abislulus.test',
            'remember_token' => 'rahasia-remember-token',
        ]);

        $admin->profile()->create([
            'phone' => '081234567890',
            'address' => 'Bandung, Jawa Barat',
            'bio' => 'Mentor karier untuk lulusan baru.',
            'organization_type' => OrganizationType::Community,
            'organization_name' => 'Komunitas Muda Berkarya',
            'organization_description' => 'Wadah belajar dan mentoring gratis.',
            'instagram_url' => 'https://instagram.com/mudaberkarya',
        ]);

        // Buat 2 kursus, 2 materi, 1 kuis, 1 kegiatan (total 6 konten -> hanya 5 terbaru yang tampil).
        $oldestCourse = Course::factory()->create([
            'admin_id' => $admin->id,
            'title' => 'Konten Paling Lama Tidak Tampil',
            'created_at' => now()->subDays(10),
        ]);

        $newerCourse = Course::factory()->create([
            'admin_id' => $admin->id,
            'title' => 'Kursus Persiapan Wawancara',
            'created_at' => now()->subDays(5),
        ]);

        $materialOne = LearningMaterial::factory()->create([
            'admin_id' => $admin->id,
            'course_id' => $newerCourse->id,
            'title' => 'Materi Menulis CV ATS',
            'created_at' => now()->subDays(4),
        ]);

        LearningMaterial::factory()->create([
            'admin_id' => $admin->id,
            'course_id' => $newerCourse->id,
            'title' => 'Materi Komunikasi Kerja',
            'created_at' => now()->subDays(3),
        ]);

        Quiz::factory()->create([
            'created_by' => $admin->id,
            'material_id' => $materialOne->id,
            'title' => 'Kuis Evaluasi CV',
            'created_at' => now()->subDays(2),
        ]);

        CareerEvent::factory()->create([
            'admin_id' => $admin->id,
            'title' => 'Webinar Karier Tech 2026',
            'created_at' => now()->subDay(),
        ]);

        $response = $this->actingAs($superAdmin)
            ->get(route('super-admin.admins.show', $admin));

        $response->assertOk()
            ->assertSee('Nadia Kusuma')
            ->assertSee('nadia.admin@abislulus.test')
            ->assertSee('081234567890')
            ->assertSee('Bandung, Jawa Barat')
            ->assertSee('Komunitas Muda Berkarya')
            ->assertSee('Wadah belajar dan mentoring gratis.')
            ->assertSee('https://instagram.com/mudaberkarya')
            ->assertSee('Webinar Karier Tech 2026')
            ->assertSee('Kuis Evaluasi CV')
            ->assertSee('Materi Komunikasi Kerja')
            ->assertSee('Materi Menulis CV ATS')
            ->assertSee('Kursus Persiapan Wawancara')
            ->assertDontSee($oldestCourse->title)
            ->assertDontSee($admin->password)
            ->assertDontSee('rahasia-remember-token');

        $this->assertSame(2, $response->viewData('admin')->courses_count);
        $this->assertSame(2, $response->viewData('admin')->materials_count);
        $this->assertSame(1, $response->viewData('admin')->quizzes_count);
        $this->assertSame(1, $response->viewData('admin')->events_count);
        $this->assertCount(5, $response->viewData('recentContents'));
    }

    public function test_non_admin_user_ids_return_404_on_show_edit_update_and_destroy(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $otherSuperAdmin = User::factory()->superAdmin()->create();
        $regularUser = User::factory()->create();

        foreach ([$regularUser, $otherSuperAdmin, $superAdmin] as $nonAdmin) {
            $this->actingAs($superAdmin)
                ->get(route('super-admin.admins.show', $nonAdmin))
                ->assertNotFound();

            $this->actingAs($superAdmin)
                ->get(route('super-admin.admins.edit', $nonAdmin))
                ->assertNotFound();

            $this->actingAs($superAdmin)
                ->put(route('super-admin.admins.update', $nonAdmin))
                ->assertNotFound();

            $this->actingAs($superAdmin)
                ->delete(route('super-admin.admins.destroy', $nonAdmin))
                ->assertNotFound();
        }
    }

    public function test_admin_and_user_are_forbidden_and_guest_is_redirected_on_index_and_show(): void
    {
        $targetAdmin = User::factory()->admin()->create();

        $this->get(route('super-admin.admins.index'))->assertRedirect('/login');
        $this->get(route('super-admin.admins.show', $targetAdmin))->assertRedirect('/login');

        foreach ([User::factory()->create(), User::factory()->admin()->create()] as $unauthorizedUser) {
            $this->actingAs($unauthorizedUser)
                ->get(route('super-admin.admins.index'))
                ->assertForbidden();

            $this->actingAs($unauthorizedUser)
                ->get(route('super-admin.admins.show', $targetAdmin))
                ->assertForbidden();
        }
    }
}
