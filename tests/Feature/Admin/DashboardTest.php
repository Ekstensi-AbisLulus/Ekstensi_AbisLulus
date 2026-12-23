<?php

namespace Tests\Feature\Admin;

use App\Enums\EventStatus;
use App\Enums\RegistrationStatus;
use App\Enums\UserStatus;
use App\Models\CareerEvent;
use App\Models\Course;
use App\Models\EventRegistration;
use App\Models\LearningMaterial;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_admin_dashboard_hides_platform_summary_super_admin_links_and_user_list(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create();
        $admin->profile()->create([
            'phone' => '081234567890',
            'organization_name' => 'Komunitas Uji',
        ]);
        User::factory()->admin()->inactive()->create();

        User::factory()->create([
            'name' => 'Pengguna Rahasia Satu',
            'email' => 'rahasia1@abislulus.test',
            'status' => UserStatus::Active,
        ]);
        User::factory()->inactive()->create([
            'name' => 'Pengguna Rahasia Dua',
            'email' => 'rahasia2@abislulus.test',
        ]);

        $course = Course::factory()->create(['admin_id' => $admin->id]);
        LearningMaterial::factory()->count(2)->create([
            'admin_id' => $admin->id,
            'course_id' => $course->id,
            'is_published' => true,
        ]);
        CareerEvent::factory()->create([
            'admin_id' => $admin->id,
            'status' => EventStatus::Published,
            'start_at' => now()->addDays(2),
            'end_at' => now()->addDays(2)->addHours(2),
        ]);

        // Ringkasan Platform tetap ada di dashboard Super Admin.
        $this->actingAs($superAdmin)
            ->get(route('super-admin.dashboard'))
            ->assertOk()
            ->assertSee('Ringkasan Platform');

        $adminResponse = $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewMissing('stats');

        $adminResponse
            ->assertDontSee('Ringkasan Platform')
            ->assertDontSee('dusk="platform-stats"', false)
            ->assertSee('Konten Saya')
            ->assertDontSee(route('super-admin.admins.index'), false)
            ->assertDontSee('Manajemen Akun Admin')
            ->assertDontSee('Pengguna Rahasia Satu')
            ->assertDontSee('rahasia1@abislulus.test')
            ->assertDontSee('Pengguna Rahasia Dua')
            ->assertDontSee('rahasia2@abislulus.test')
            ->assertDontSee('nonaktif')
            ->assertDontSee('dusk="stat-admins-link"', false)
            ->assertDontSee('dusk="stat-users-details"', false);
    }

    public function test_own_content_counts_only_logged_in_admin_content_and_excludes_soft_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $admin->profile()->create([
            'phone' => '081234567890',
            'organization_name' => 'Komunitas A',
        ]);
        $otherAdmin = User::factory()->admin()->create();

        // Konten milik admin login: 2 kursus (+1 trashed), 3 materi (+1 trashed), 1 kuis (+1 trashed), 2 kegiatan (+1 trashed).
        $course = Course::factory()->create(['admin_id' => $admin->id]);
        Course::factory()->create(['admin_id' => $admin->id]);
        Course::factory()->create(['admin_id' => $admin->id])->delete();

        $material = LearningMaterial::factory()->create(['admin_id' => $admin->id, 'course_id' => $course->id]);
        LearningMaterial::factory()->count(2)->create(['admin_id' => $admin->id, 'course_id' => $course->id]);
        LearningMaterial::factory()->create(['admin_id' => $admin->id, 'course_id' => $course->id])->delete();

        Quiz::factory()->create(['created_by' => $admin->id, 'material_id' => $material->id]);
        Quiz::factory()->create(['created_by' => $admin->id, 'material_id' => null])->delete();

        CareerEvent::factory()->count(2)->create(['admin_id' => $admin->id]);
        CareerEvent::factory()->create(['admin_id' => $admin->id])->delete();

        // Konten milik admin lain tidak boleh terhitung di "Konten Saya".
        Course::factory()->count(4)->create(['admin_id' => $otherAdmin->id]);
        LearningMaterial::factory()->count(5)->create(['admin_id' => $otherAdmin->id]);
        Quiz::factory()->count(2)->create(['created_by' => $otherAdmin->id]);
        CareerEvent::factory()->count(3)->create(['admin_id' => $otherAdmin->id]);

        $response = $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee(route('admin.courses.index'), false)
            ->assertSee(route('admin.materials.index'), false)
            ->assertSee(route('admin.quizzes.index'), false)
            ->assertSee(route('admin.events.index'), false)
            ->assertDontSee('dusk="create-first-course-cta"', false);

        $this->assertSame([
            'courses' => 2,
            'materials' => 3,
            'quizzes' => 1,
            'events' => 2,
        ], $response->viewData('ownStats'));
    }

    public function test_upcoming_own_events_shows_max_five_nearest_with_non_cancelled_registrations_only(): void
    {
        $admin = User::factory()->admin()->create();
        $otherAdmin = User::factory()->admin()->create();
        $learners = User::factory()->count(3)->create();

        $ownEvents = [];
        foreach (range(1, 6) as $i) {
            $ownEvents[$i] = CareerEvent::factory()->create([
                'admin_id' => $admin->id,
                'title' => sprintf('Kegiatan Saya %02d', $i),
                'status' => EventStatus::Published,
                'start_at' => now()->addDays($i),
                'end_at' => now()->addDays($i)->addHours(2),
            ]);
        }

        // Pada kegiatan terdekat: 1 registered + 1 attended + 1 cancelled => harus tampil "2 pendaftar".
        EventRegistration::create([
            'user_id' => $learners[0]->id,
            'event_id' => $ownEvents[1]->id,
            'status' => RegistrationStatus::Registered,
            'registered_at' => now(),
        ]);
        EventRegistration::create([
            'user_id' => $learners[1]->id,
            'event_id' => $ownEvents[1]->id,
            'status' => RegistrationStatus::Attended,
            'registered_at' => now(),
        ]);
        EventRegistration::create([
            'user_id' => $learners[2]->id,
            'event_id' => $ownEvents[1]->id,
            'status' => RegistrationStatus::Cancelled,
            'registered_at' => now(),
        ]);

        // Kegiatan draf, lampau, dan milik admin lain tidak boleh muncul.
        CareerEvent::factory()->create([
            'admin_id' => $admin->id,
            'title' => 'Kegiatan Draf Saya',
            'status' => EventStatus::Draft,
            'start_at' => now()->addHours(2),
            'end_at' => now()->addHours(4),
        ]);
        CareerEvent::factory()->create([
            'admin_id' => $admin->id,
            'title' => 'Kegiatan Lampau Saya',
            'status' => EventStatus::Published,
            'start_at' => now()->subDays(2),
            'end_at' => now()->subDays(2)->addHours(2),
        ]);
        CareerEvent::factory()->create([
            'admin_id' => $otherAdmin->id,
            'title' => 'Kegiatan Admin Lain Tidak Tampil',
            'status' => EventStatus::Published,
            'start_at' => now()->addHours(3),
            'end_at' => now()->addHours(5),
        ]);

        $response = $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Kegiatan Saya 01')
            ->assertSee('2 pendaftar')
            ->assertSee(route('admin.events.show', $ownEvents[1]), false)
            ->assertSee('Kegiatan Saya 05')
            ->assertDontSee('Kegiatan Saya 06')
            ->assertDontSee('Kegiatan Draf Saya')
            ->assertDontSee('Kegiatan Lampau Saya')
            ->assertDontSee('Kegiatan Admin Lain Tidak Tampil');

        $this->assertSame(
            ['Kegiatan Saya 01', 'Kegiatan Saya 02', 'Kegiatan Saya 03', 'Kegiatan Saya 04', 'Kegiatan Saya 05'],
            $response->viewData('upcomingOwnEvents')->pluck('title')->all()
        );
        $this->assertSame(2, $response->viewData('upcomingOwnEvents')->first()->active_registrations_count);
    }

    public function test_incomplete_profile_alert_visibility(): void
    {
        $admin = User::factory()->admin()->create();
        $profile = $admin->profile()->create([
            'phone' => null,
            'organization_name' => null,
        ]);

        // Keduanya kosong -> tampil ajakan + link /admin/profil.
        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('dusk="incomplete-profile-alert"', false)
            ->assertSee(route('admin.profile.edit'), false);

        // Hanya No. HP terisi (nama organisasi masih kosong) -> tetap tampil.
        $profile->update(['phone' => '081234567890', 'organization_name' => null]);

        $this->actingAs($admin->fresh())
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('dusk="incomplete-profile-alert"', false);

        // Keduanya terisi -> ajakan hilang.
        $profile->update(['organization_name' => 'Komunitas Lengkap']);

        $this->actingAs($admin->fresh())
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee('dusk="incomplete-profile-alert"', false);
    }

    public function test_new_admin_without_content_sees_zero_counts_and_create_first_course_cta(): void
    {
        $newAdmin = User::factory()->admin()->create();
        $newAdmin->profile()->create();

        $response = $this->actingAs($newAdmin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Buat kursus pertama')
            ->assertSee(route('admin.courses.create'), false)
            ->assertSee('Belum ada kegiatan mendatang yang kamu jadwalkan.');

        $this->assertSame([
            'courses' => 0,
            'materials' => 0,
            'quizzes' => 0,
            'events' => 0,
        ], $response->viewData('ownStats'));
    }

    public function test_super_admin_opening_admin_dashboard_gets_200_and_sees_only_own_content(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $superAdmin->profile()->create([
            'phone' => '081200000001',
            'institution' => 'Tim AbisLulus',
        ]);
        $otherAdmin = User::factory()->admin()->create();

        Course::factory()->create(['admin_id' => $superAdmin->id]);
        Course::factory()->count(3)->create(['admin_id' => $otherAdmin->id]);

        $response = $this->actingAs($superAdmin)
            ->get(route('admin.dashboard'))
            ->assertOk();

        $this->assertSame([
            'courses' => 1,
            'materials' => 0,
            'quizzes' => 0,
            'events' => 0,
        ], $response->viewData('ownStats'));
    }

    public function test_admin_dashboard_avoids_n_plus_one_queries(): void
    {
        $admin = User::factory()->admin()->create();
        $admin->profile()->create([
            'phone' => '081234567890',
            'organization_name' => 'Komunitas Perf',
        ]);
        $learners = User::factory()->count(2)->create();

        foreach (range(1, 2) as $i) {
            $event = CareerEvent::factory()->create([
                'admin_id' => $admin->id,
                'status' => EventStatus::Published,
                'start_at' => now()->addDays($i),
                'end_at' => now()->addDays($i)->addHours(2),
            ]);
            EventRegistration::create([
                'user_id' => $learners[0]->id,
                'event_id' => $event->id,
                'status' => RegistrationStatus::Registered,
                'registered_at' => now(),
            ]);
        }

        // Warmup sesi auth.
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();
        $queriesWithTwo = count(DB::getQueryLog());

        foreach (range(3, 5) as $i) {
            $event = CareerEvent::factory()->create([
                'admin_id' => $admin->id,
                'status' => EventStatus::Published,
                'start_at' => now()->addDays($i),
                'end_at' => now()->addDays($i)->addHours(2),
            ]);
            EventRegistration::create([
                'user_id' => $learners[1]->id,
                'event_id' => $event->id,
                'status' => RegistrationStatus::Registered,
                'registered_at' => now(),
            ]);
        }

        DB::flushQueryLog();
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();
        $queriesWithFive = count(DB::getQueryLog());

        $this->assertSame($queriesWithTwo, $queriesWithFive);
    }

    public function test_regular_user_is_forbidden_and_guest_is_redirected(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect('/login');

        $this->actingAs(User::factory()->create())
            ->get(route('admin.dashboard'))
            ->assertForbidden();
    }
}
