<?php

namespace Tests\Feature\Admin;

use App\Enums\EventCategory;
use App\Enums\EventStatus;
use App\Enums\RegistrationStatus;
use App\Models\CareerEvent;
use App\Models\EventRegistration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * PBI-19 Lihat Webinar: daftar, detail, dan peserta kegiatan di panel admin.
 */
class EventIndexShowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-12-11 10:00:00', 'Asia/Jakarta'));
    }

    private function register(CareerEvent $event, RegistrationStatus $status, array $userAttributes = []): EventRegistration
    {
        return EventRegistration::create([
            'user_id' => User::factory()->create($userAttributes)->id,
            'event_id' => $event->id,
            'status' => $status,
            'registered_at' => now()->subDay(),
            'cancelled_at' => $status === RegistrationStatus::Cancelled ? now() : null,
        ]);
    }

    public function test_admin_only_sees_own_events_without_creator_column(): void
    {
        $admin = User::factory()->admin()->create();
        $otherAdmin = User::factory()->admin()->create(['name' => 'Admin Lain']);

        CareerEvent::factory()->for($admin, 'admin')->create(['title' => 'Webinar Milikku']);
        CareerEvent::factory()->for($otherAdmin, 'admin')->create(['title' => 'Webinar Orang Lain']);

        $this->actingAs($admin)
            ->get(route('admin.events.index'))
            ->assertOk()
            ->assertSee('Manajemen Kegiatan')
            ->assertSee('Tambah Kegiatan')
            ->assertSee('Webinar Milikku')
            ->assertDontSee('Webinar Orang Lain')
            ->assertDontSee('Pembuat');
    }

    public function test_super_admin_sees_all_events_with_creator(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $adminA = User::factory()->admin()->create(['name' => 'Admin Alfa']);
        $adminB = User::factory()->admin()->create(['name' => 'Admin Beta']);

        CareerEvent::factory()->for($adminA, 'admin')->create(['title' => 'Webinar Alfa']);
        CareerEvent::factory()->for($adminB, 'admin')->create(['title' => 'Webinar Beta']);

        $this->actingAs($superAdmin)
            ->get(route('admin.events.index'))
            ->assertOk()
            ->assertSee('Pembuat')
            ->assertSee('Webinar Alfa')
            ->assertSee('Admin Alfa')
            ->assertSee('Webinar Beta')
            ->assertSee('Admin Beta');
    }

    public function test_index_is_ordered_by_latest_start_and_shows_indonesian_schedule(): void
    {
        $admin = User::factory()->admin()->create();

        CareerEvent::factory()->for($admin, 'admin')->create([
            'title' => 'Webinar Lebih Awal',
            'start_at' => '2026-12-15 09:00:00',
            'end_at' => '2026-12-15 11:00:00',
        ]);
        CareerEvent::factory()->for($admin, 'admin')->create([
            'title' => 'Webinar Paling Baru',
            'start_at' => '2027-01-05 13:00:00',
            'end_at' => '2027-01-05 15:30:00',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.events.index'))
            ->assertSeeInOrder(['Webinar Paling Baru', 'Webinar Lebih Awal'])
            ->assertSee('05 Jan 2027, 13:00–15:30 WIB')
            ->assertSee('15 Des 2026, 09:00–11:00 WIB');
    }

    public function test_filter_by_category_and_status(): void
    {
        $admin = User::factory()->admin()->create();

        CareerEvent::factory()->for($admin, 'admin')->create(['title' => 'Hard Terbit', 'category' => EventCategory::Hardskill, 'status' => EventStatus::Published]);
        CareerEvent::factory()->for($admin, 'admin')->create(['title' => 'Soft Terbit', 'category' => EventCategory::Softskill, 'status' => EventStatus::Published]);
        CareerEvent::factory()->for($admin, 'admin')->create(['title' => 'Soft Draf', 'category' => EventCategory::Softskill, 'status' => EventStatus::Draft]);

        $this->actingAs($admin)
            ->get(route('admin.events.index', ['category' => 'hardskill']))
            ->assertSee('Hard Terbit')
            ->assertDontSee('Soft Terbit')
            ->assertDontSee('Soft Draf');

        $this->actingAs($admin)
            ->get(route('admin.events.index', ['status' => 'draft']))
            ->assertSee('Soft Draf')
            ->assertDontSee('Hard Terbit')
            ->assertDontSee('Soft Terbit');

        $this->actingAs($admin)
            ->get(route('admin.events.index', ['category' => 'softskill', 'status' => 'published']))
            ->assertSee('Soft Terbit')
            ->assertDontSee('Soft Draf')
            ->assertDontSee('Hard Terbit');

        // Nilai filter tidak dikenal diabaikan.
        $this->actingAs($admin)
            ->get(route('admin.events.index', ['category' => 'ngawur', 'status' => 'ngawur']))
            ->assertOk()
            ->assertSee('Hard Terbit')
            ->assertSee('Soft Draf');
    }

    public function test_search_by_title(): void
    {
        $admin = User::factory()->admin()->create();

        CareerEvent::factory()->for($admin, 'admin')->create(['title' => 'Strategi Wawancara Kerja']);
        CareerEvent::factory()->for($admin, 'admin')->create(['title' => 'Dasar Excel untuk Admin']);

        $this->actingAs($admin)
            ->get(route('admin.events.index', ['search' => 'wawancara']))
            ->assertSee('Strategi Wawancara Kerja')
            ->assertDontSee('Dasar Excel untuk Admin');
    }

    public function test_pagination_keeps_query_string(): void
    {
        $admin = User::factory()->admin()->create();

        CareerEvent::factory()->count(12)->for($admin, 'admin')->create(['category' => EventCategory::Hardskill]);

        $response = $this->actingAs($admin)->get(route('admin.events.index', ['category' => 'hardskill']));

        $this->assertCount(10, $response->viewData('events'));
        $response->assertSee('category=hardskill&amp;page=2', false);
    }

    public function test_participant_count_excludes_cancelled_registrations(): void
    {
        $admin = User::factory()->admin()->create();

        $limited = CareerEvent::factory()->for($admin, 'admin')->create(['capacity' => 10]);
        $this->register($limited, RegistrationStatus::Registered);
        $this->register($limited, RegistrationStatus::Registered);
        $this->register($limited, RegistrationStatus::Attended);
        $this->register($limited, RegistrationStatus::Cancelled);
        $this->register($limited, RegistrationStatus::Cancelled);

        $unlimited = CareerEvent::factory()->for($admin, 'admin')->create(['capacity' => null]);
        $this->register($unlimited, RegistrationStatus::Registered);
        $this->register($unlimited, RegistrationStatus::Cancelled);

        $this->actingAs($admin)
            ->get(route('admin.events.index'))
            ->assertSee('3/10')
            ->assertSee('1 / tanpa batas');
    }

    public function test_published_event_that_has_ended_gets_badge_without_changing_status(): void
    {
        $admin = User::factory()->admin()->create();

        $ended = CareerEvent::factory()->for($admin, 'admin')->create([
            'start_at' => '2026-12-01 09:00:00',
            'end_at' => '2026-12-01 11:00:00',
            'status' => EventStatus::Published,
        ]);
        $endedDraft = CareerEvent::factory()->for($admin, 'admin')->draft()->create([
            'start_at' => '2026-12-02 09:00:00',
            'end_at' => '2026-12-02 11:00:00',
        ]);
        $upcoming = CareerEvent::factory()->for($admin, 'admin')->create(['status' => EventStatus::Published]);

        $response = $this->actingAs($admin)->get(route('admin.events.index'))->assertOk();

        $response->assertSee('dusk="event-ended-badge-'.$ended->id.'"', false)
            ->assertDontSee('dusk="event-ended-badge-'.$endedDraft->id.'"', false)
            ->assertDontSee('dusk="event-ended-badge-'.$upcoming->id.'"', false);

        $this->assertSame(EventStatus::Published, $ended->fresh()->status);
    }

    public function test_empty_states(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('admin.events.index'))
            ->assertSee('Belum ada kegiatan');

        CareerEvent::factory()->for($admin, 'admin')->create(['title' => 'Webinar Ada']);

        $this->actingAs($admin)
            ->get(route('admin.events.index', ['search' => 'tidak-ada-judul-ini']))
            ->assertSee('Kegiatan tidak ditemukan')
            ->assertDontSee('Belum ada kegiatan');
    }

    public function test_show_displays_full_event_details(): void
    {
        $admin = User::factory()->admin()->create();

        $event = CareerEvent::factory()->for($admin, 'admin')->create([
            'title' => 'Webinar Detail',
            'description' => 'Deskripsi lengkap kegiatan.',
            'start_at' => '2026-12-20 09:00:00',
            'end_at' => '2026-12-20 11:00:00',
            'registration_closes_at' => '2026-12-19 21:00:00',
            'meeting_url' => 'https://zoom.us/j/9876543210',
            'capacity' => 5,
        ]);
        $this->register($event, RegistrationStatus::Registered);
        $this->register($event, RegistrationStatus::Cancelled);

        $this->actingAs($admin)
            ->get(route('admin.events.show', $event))
            ->assertOk()
            ->assertSee('Webinar Detail')
            ->assertSee('Deskripsi lengkap kegiatan.')
            ->assertSee('https://zoom.us/j/9876543210')
            ->assertSee('19 Desember 2026, 21:00 WIB')
            ->assertSee('5 peserta')
            ->assertSee('1 peserta')
            ->assertSee('4 kursi')
            ->assertSee('Lihat Peserta')
            ->assertSee(route('admin.events.participants', $event), false)
            ->assertSee(route('admin.events.edit', $event), false);
    }

    public function test_show_without_capacity_and_registration_deadline(): void
    {
        $admin = User::factory()->admin()->create();
        $event = CareerEvent::factory()->for($admin, 'admin')->create(['capacity' => null, 'registration_closes_at' => null]);

        $this->actingAs($admin)
            ->get(route('admin.events.show', $event))
            ->assertOk()
            ->assertSee('Sampai kegiatan dimulai')
            ->assertSee('Tanpa batas');
    }

    public function test_participants_page_lists_registrations_with_statuses(): void
    {
        $admin = User::factory()->admin()->create();
        $event = CareerEvent::factory()->for($admin, 'admin')->create(['capacity' => 10]);

        $this->register($event, RegistrationStatus::Registered, ['name' => 'Budi Santoso', 'email' => 'budi@example.com']);
        $this->register($event, RegistrationStatus::Cancelled, ['name' => 'Citra Lestari', 'email' => 'citra@example.com']);

        $this->actingAs($admin)
            ->get(route('admin.events.participants', $event))
            ->assertOk()
            ->assertSee('Budi Santoso')
            ->assertSee('budi@example.com')
            ->assertSee('Terdaftar')
            ->assertSee('Belum berlangsung')
            ->assertSee('Citra Lestari')
            ->assertSee('Dibatalkan')
            ->assertSee('1 pendaftar aktif')
            ->assertSee('Sisa kursi: 9');
    }

    public function test_participants_search_and_status_filter(): void
    {
        $admin = User::factory()->admin()->create();
        $event = CareerEvent::factory()->for($admin, 'admin')->create();

        $this->register($event, RegistrationStatus::Registered, ['name' => 'Budi Santoso']);
        $this->register($event, RegistrationStatus::Cancelled, ['name' => 'Citra Lestari']);

        $this->actingAs($admin)
            ->get(route('admin.events.participants', [$event, 'search' => 'budi']))
            ->assertSee('Budi Santoso')
            ->assertDontSee('Citra Lestari');

        $this->actingAs($admin)
            ->get(route('admin.events.participants', [$event, 'status' => 'cancelled']))
            ->assertSee('Citra Lestari')
            ->assertDontSee('Budi Santoso');

        $this->actingAs($admin)
            ->get(route('admin.events.participants', [$event, 'search' => 'zzz']))
            ->assertSee('Peserta tidak ditemukan');
    }

    public function test_participants_empty_state(): void
    {
        $admin = User::factory()->admin()->create();
        $event = CareerEvent::factory()->for($admin, 'admin')->create();

        $this->actingAs($admin)
            ->get(route('admin.events.participants', $event))
            ->assertOk()
            ->assertSee('Belum ada peserta');
    }

    public function test_other_admin_is_forbidden_from_detail_and_participants(): void
    {
        $owner = User::factory()->admin()->create();
        $otherAdmin = User::factory()->admin()->create();
        $event = CareerEvent::factory()->for($owner, 'admin')->create();
        $this->register($event, RegistrationStatus::Registered, ['name' => 'Peserta Rahasia']);

        $this->actingAs($otherAdmin)->get(route('admin.events.show', $event))->assertForbidden();
        $this->actingAs($otherAdmin)->get(route('admin.events.participants', $event))->assertForbidden();
    }

    public function test_super_admin_can_view_any_event_detail_and_participants(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $event = CareerEvent::factory()->create();
        $this->register($event, RegistrationStatus::Registered, ['name' => 'Peserta Umum']);

        $this->actingAs($superAdmin)->get(route('admin.events.show', $event))->assertOk();
        $this->actingAs($superAdmin)->get(route('admin.events.participants', $event))->assertOk()->assertSee('Peserta Umum');
    }

    public function test_regular_user_is_forbidden_and_guest_redirected(): void
    {
        $user = User::factory()->create();
        $event = CareerEvent::factory()->create();

        $this->actingAs($user)->get(route('admin.events.index'))->assertForbidden();
        $this->actingAs($user)->get(route('admin.events.show', $event))->assertForbidden();
        $this->actingAs($user)->get(route('admin.events.participants', $event))->assertForbidden();

        auth()->logout();

        $this->get(route('admin.events.index'))->assertRedirect('/login');
        $this->get(route('admin.events.show', $event))->assertRedirect('/login');
        $this->get(route('admin.events.participants', $event))->assertRedirect('/login');
    }
}
