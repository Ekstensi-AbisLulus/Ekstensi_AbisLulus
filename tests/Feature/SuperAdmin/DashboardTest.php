<?php

namespace Tests\Feature\SuperAdmin;

use App\Enums\EventStatus;
use App\Enums\UserStatus;
use App\Models\CareerEvent;
use App\Models\Course;
use App\Models\LearningMaterial;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_dashboard_renders_cleanly_with_zero_counts_when_data_is_empty(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();

        $response = $this->actingAs($superAdmin)
            ->get(route('super-admin.dashboard'));

        $response->assertOk()
            ->assertSee('Dashboard Super Admin')
            ->assertSee('Pengguna')
            ->assertSee('Admin')
            ->assertSee('E-Learning')
            ->assertSee('Kegiatan Karir Webinar')
            ->assertSee('0 aktif · 0 nonaktif')
            ->assertSee('0 dipublikasikan · 0 draf · 0 kursus')
            ->assertSee('0 mendatang · 0 selesai')
            ->assertSee('Belum ada pengguna yang terdaftar.')
            ->assertSee('Belum ada kegiatan mendatang yang dijadwalkan.')
            ->assertSee('dusk="stat-admins-link"', false)
            ->assertSee('dusk="stat-elearning-link"', false)
            ->assertSee('dusk="stat-events-link"', false)
            ->assertDontSee('dusk="stat-users-link"', false)
            ->assertDontSee('dusk="pending-testimonials-card"', false);

        $stats = $response->viewData('stats');
        $this->assertSame([
            'users' => ['total' => 0, 'active' => 0, 'inactive' => 0],
            'admins' => ['total' => 0, 'active' => 0, 'inactive' => 0],
            'elearning' => ['total' => 0, 'published' => 0, 'draft' => 0, 'courses' => 0],
            'events' => ['total' => 0, 'upcoming' => 0, 'completed' => 0],
        ], $stats);
    }

    public function test_dashboard_computes_accurate_stats_for_mixed_data_and_excludes_super_admin_and_soft_deleted(): void
    {
        // 2 super admin -> tidak boleh dihitung ke kartu Admin maupun Pengguna.
        $superAdmin = User::factory()->superAdmin()->create();
        User::factory()->superAdmin()->create();

        // Pengguna biasa: 3 aktif, 2 nonaktif (total 5).
        User::factory()->count(3)->create(['status' => UserStatus::Active]);
        User::factory()->count(2)->inactive()->create();

        // Admin: 2 aktif, 1 nonaktif (total 3).
        $admin = User::factory()->admin()->create(['status' => UserStatus::Active]);
        User::factory()->admin()->create(['status' => UserStatus::Active]);
        User::factory()->admin()->inactive()->create();

        // Kursus: 2 aktif + 1 soft-deleted (yang dihitung = 2).
        $course = Course::factory()->create(['admin_id' => $admin->id]);
        Course::factory()->create(['admin_id' => $admin->id]);
        $deletedCourse = Course::factory()->create(['admin_id' => $admin->id]);
        $deletedCourse->delete();

        // Materi: 3 published, 2 draf, + 2 soft-deleted (yang dihitung = 5: 3 published, 2 draf).
        LearningMaterial::factory()->count(3)->create([
            'admin_id' => $admin->id,
            'course_id' => $course->id,
            'is_published' => true,
        ]);
        LearningMaterial::factory()->count(2)->create([
            'admin_id' => $admin->id,
            'course_id' => $course->id,
            'is_published' => false,
        ]);
        $deletedPublished = LearningMaterial::factory()->create([
            'admin_id' => $admin->id,
            'is_published' => true,
        ]);
        $deletedPublished->delete();
        $deletedDraft = LearningMaterial::factory()->create([
            'admin_id' => $admin->id,
            'is_published' => false,
        ]);
        $deletedDraft->delete();

        // Kegiatan:
        // - 2 mendatang (published & start_at > now)
        CareerEvent::factory()->count(2)->create([
            'admin_id' => $admin->id,
            'status' => EventStatus::Published,
            'start_at' => now()->addDays(3),
            'end_at' => now()->addDays(3)->addHours(2),
        ]);
        // - 1 sedang berlangsung (published, start_at < now, end_at > now) -> bukan mendatang & bukan selesai
        CareerEvent::factory()->create([
            'admin_id' => $admin->id,
            'status' => EventStatus::Published,
            'start_at' => now()->subHour(),
            'end_at' => now()->addHour(),
        ]);
        // - 2 selesai (end_at < now, status completed & published)
        CareerEvent::factory()->create([
            'admin_id' => $admin->id,
            'status' => EventStatus::Completed,
            'start_at' => now()->subDays(5),
            'end_at' => now()->subDays(5)->addHours(2),
        ]);
        CareerEvent::factory()->create([
            'admin_id' => $admin->id,
            'status' => EventStatus::Published,
            'start_at' => now()->subDays(2),
            'end_at' => now()->subDays(2)->addHours(2),
        ]);
        // - 1 dibatalkan (end_at < now, cancelled) -> tidak masuk selesai
        CareerEvent::factory()->create([
            'admin_id' => $admin->id,
            'status' => EventStatus::Cancelled,
            'start_at' => now()->subDays(4),
            'end_at' => now()->subDays(4)->addHours(2),
        ]);
        // - 2 draf (1 masa depan, 1 masa lalu) -> tidak masuk mendatang maupun selesai
        CareerEvent::factory()->create([
            'admin_id' => $admin->id,
            'status' => EventStatus::Draft,
            'start_at' => now()->addDays(5),
            'end_at' => now()->addDays(5)->addHours(2),
        ]);
        CareerEvent::factory()->create([
            'admin_id' => $admin->id,
            'status' => EventStatus::Draft,
            'start_at' => now()->subDays(3),
            'end_at' => now()->subDays(3)->addHours(2),
        ]);
        // - 1 soft-deleted (published & masa depan) -> tidak dihitung sama sekali
        $deletedEvent = CareerEvent::factory()->create([
            'admin_id' => $admin->id,
            'status' => EventStatus::Published,
            'start_at' => now()->addDays(2),
            'end_at' => now()->addDays(2)->addHours(2),
        ]);
        $deletedEvent->delete();

        $response = $this->actingAs($superAdmin)
            ->get(route('super-admin.dashboard'));

        $response->assertOk()
            ->assertSee('3 aktif · 2 nonaktif')
            ->assertSee('2 aktif · 1 nonaktif')
            ->assertSee('3 dipublikasikan · 2 draf · 2 kursus')
            ->assertSee('2 mendatang · 2 selesai')
            ->assertSee(route('super-admin.admins.index'), false)
            ->assertSee(route('admin.materials.index'), false)
            ->assertSee(route('admin.events.index'), false);

        $this->assertSame([
            'users' => ['total' => 5, 'active' => 3, 'inactive' => 2],
            'admins' => ['total' => 3, 'active' => 2, 'inactive' => 1],
            'elearning' => ['total' => 5, 'published' => 3, 'draft' => 2, 'courses' => 2],
            'events' => ['total' => 8, 'upcoming' => 2, 'completed' => 2],
        ], $response->viewData('stats'));
    }

    public function test_dashboard_shows_five_latest_users_and_five_nearest_upcoming_events(): void
    {
        $superAdmin = User::factory()->superAdmin()->create(['name' => 'Super Admin Panel']);
        $admin = User::factory()->admin()->create(['name' => 'Admin Tidak Masuk Daftar User']);

        // 6 pengguna biasa -> hanya 5 terbaru yang muncul.
        foreach (range(1, 6) as $i) {
            User::factory()->create([
                'name' => sprintf('Pengguna Baru %02d', $i),
                'created_at' => now()->subDays(10 - $i),
            ]);
        }

        // 6 kegiatan mendatang published -> hanya 5 terdekat yang muncul (urut start_at paling dekat).
        foreach (range(1, 6) as $i) {
            CareerEvent::factory()->create([
                'admin_id' => $admin->id,
                'title' => sprintf('Webinar Mendatang %02d', $i),
                'status' => EventStatus::Published,
                'start_at' => now()->addDays($i),
                'end_at' => now()->addDays($i)->addHours(2),
            ]);
        }

        // Kegiatan draf & lampau tidak boleh muncul di daftar kegiatan mendatang.
        CareerEvent::factory()->create([
            'admin_id' => $admin->id,
            'title' => 'Webinar Draf Tidak Tampil',
            'status' => EventStatus::Draft,
            'start_at' => now()->addHours(2),
            'end_at' => now()->addHours(4),
        ]);
        CareerEvent::factory()->create([
            'admin_id' => $admin->id,
            'title' => 'Webinar Lampau Tidak Tampil',
            'status' => EventStatus::Published,
            'start_at' => now()->subDays(2),
            'end_at' => now()->subDays(2)->addHours(2),
        ]);

        $response = $this->actingAs($superAdmin)
            ->get(route('super-admin.dashboard'));

        $response->assertOk()
            ->assertSee('Pengguna Baru 06')
            ->assertSee('Pengguna Baru 02')
            ->assertDontSee('Pengguna Baru 01')
            ->assertDontSee('Admin Tidak Masuk Daftar User')
            ->assertSee('Webinar Mendatang 01')
            ->assertSee('Webinar Mendatang 05')
            ->assertDontSee('Webinar Mendatang 06')
            ->assertDontSee('Webinar Draf Tidak Tampil')
            ->assertDontSee('Webinar Lampau Tidak Tampil');

        $this->assertSame(
            ['Pengguna Baru 06', 'Pengguna Baru 05', 'Pengguna Baru 04', 'Pengguna Baru 03', 'Pengguna Baru 02'],
            $response->viewData('recentUsers')->pluck('name')->all()
        );
        $this->assertSame(
            ['Webinar Mendatang 01', 'Webinar Mendatang 02', 'Webinar Mendatang 03', 'Webinar Mendatang 04', 'Webinar Mendatang 05'],
            $response->viewData('upcomingEvents')->pluck('title')->all()
        );
    }

    public function test_admin_and_user_are_forbidden_and_guest_is_redirected(): void
    {
        $this->get(route('super-admin.dashboard'))->assertRedirect('/login');

        foreach ([User::factory()->create(), User::factory()->admin()->create()] as $unauthorizedUser) {
            $this->actingAs($unauthorizedUser)
                ->get(route('super-admin.dashboard'))
                ->assertForbidden();
        }
    }
}
