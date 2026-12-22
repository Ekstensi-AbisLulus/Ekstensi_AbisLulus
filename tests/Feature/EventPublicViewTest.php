<?php

namespace Tests\Feature;

use App\Enums\EventCategory;
use App\Enums\EventStatus;
use App\Enums\OrganizationType;
use App\Enums\RegistrationState;
use App\Enums\RegistrationStatus;
use App\Models\CareerEvent;
use App\Models\EventRegistration;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Kegiatan karir webinar sisi pengguna: /kegiatan, /kegiatan/{event}, dan landing.
 */
class EventPublicViewTest extends TestCase
{
    use RefreshDatabase;

    private const MEETING_URL = 'https://zoom.us/j/rahasia-98765';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        // Rabu, 16 Des 2026 10:00 WIB. Akhir minggu: Minggu 20 Des; akhir bulan: 31 Des.
        $this->travelTo(Carbon::parse('2026-12-16 10:00:00', 'Asia/Jakarta'));
    }

    private function event(array $attributes = []): CareerEvent
    {
        return CareerEvent::factory()->create(array_merge([
            'start_at' => '2026-12-22 09:00:00',
            'end_at' => '2026-12-22 11:00:00',
            'registration_closes_at' => null,
            'status' => EventStatus::Published,
            'meeting_url' => self::MEETING_URL,
            'capacity' => 10,
        ], $attributes));
    }

    private function register(CareerEvent $event, ?User $user = null, RegistrationStatus $status = RegistrationStatus::Registered): EventRegistration
    {
        return EventRegistration::create([
            'user_id' => ($user ?? User::factory()->create())->id,
            'event_id' => $event->id,
            'status' => $status,
            'registered_at' => now()->subDay(),
            'cancelled_at' => $status === RegistrationStatus::Cancelled ? now() : null,
        ]);
    }

    private function assertNoMeetingUrl(TestResponse $response): void
    {
        $response->assertDontSee(self::MEETING_URL, false);
        $response->assertDontSee('zoom.us/j/rahasia', false);
    }

    // ---------------------------------------------------------------- daftar

    public function test_index_lists_only_published_events_that_have_not_ended_in_start_order(): void
    {
        $this->event(['title' => 'Webinar Kedua', 'start_at' => '2026-12-22 09:00:00', 'end_at' => '2026-12-22 11:00:00']);
        $this->event(['title' => 'Webinar Pertama', 'start_at' => '2026-12-17 13:00:00', 'end_at' => '2026-12-17 15:00:00']);
        $this->event(['title' => 'Webinar Berlangsung', 'start_at' => '2026-12-16 09:00:00', 'end_at' => '2026-12-16 12:00:00']);
        $this->event(['title' => 'Webinar Draf', 'status' => EventStatus::Draft]);
        $this->event(['title' => 'Webinar Batal', 'status' => EventStatus::Cancelled]);
        $this->event(['title' => 'Webinar Selesai Status', 'status' => EventStatus::Completed]);
        $this->event(['title' => 'Webinar Lewat', 'start_at' => '2026-12-10 09:00:00', 'end_at' => '2026-12-10 11:00:00']);
        $this->event(['title' => 'Webinar Terhapus'])->delete();

        $response = $this->get(route('events.index'))->assertOk();

        $response->assertSeeInOrder(['Webinar Berlangsung', 'Webinar Pertama', 'Webinar Kedua'])
            ->assertDontSee('Webinar Draf')
            ->assertDontSee('Webinar Batal')
            ->assertDontSee('Webinar Selesai Status')
            ->assertDontSee('Webinar Lewat')
            ->assertDontSee('Webinar Terhapus');
        $this->assertNoMeetingUrl($response);
    }

    public function test_index_search_category_and_time_filters(): void
    {
        $this->event(['title' => 'Wawancara Kerja', 'category' => EventCategory::Softskill, 'start_at' => '2026-12-18 09:00:00', 'end_at' => '2026-12-18 11:00:00']);
        $this->event(['title' => 'Dasar SQL', 'category' => EventCategory::Hardskill, 'start_at' => '2026-12-29 09:00:00', 'end_at' => '2026-12-29 11:00:00']);
        $this->event(['title' => 'Excel Lanjutan', 'category' => EventCategory::Hardskill, 'start_at' => '2027-01-12 09:00:00', 'end_at' => '2027-01-12 11:00:00']);

        $this->get(route('events.index', ['search' => 'sql']))
            ->assertSee('Dasar SQL')->assertDontSee('Wawancara Kerja')->assertDontSee('Excel Lanjutan');

        $this->get(route('events.index', ['category' => 'hardskill']))
            ->assertSee('Dasar SQL')->assertSee('Excel Lanjutan')->assertDontSee('Wawancara Kerja');

        $this->get(route('events.index', ['time' => 'week']))
            ->assertSee('Wawancara Kerja')->assertDontSee('Dasar SQL')->assertDontSee('Excel Lanjutan');

        $this->get(route('events.index', ['time' => 'month']))
            ->assertSee('Wawancara Kerja')->assertSee('Dasar SQL')->assertDontSee('Excel Lanjutan');

        $this->get(route('events.index', ['time' => 'ngawur', 'category' => 'ngawur']))
            ->assertSee('Wawancara Kerja')->assertSee('Dasar SQL')->assertSee('Excel Lanjutan');
    }

    public function test_index_paginates_nine_and_keeps_query_string(): void
    {
        foreach (range(1, 11) as $i) {
            $this->event(['category' => EventCategory::Hardskill, 'start_at' => now()->addDays($i + 1), 'end_at' => now()->addDays($i + 1)->addHours(2)]);
        }

        $response = $this->get(route('events.index', ['category' => 'hardskill']))->assertOk();

        $this->assertCount(9, $response->viewData('events'));
        $response->assertSee('category=hardskill&amp;page=2', false);
    }

    public function test_quota_and_time_badges(): void
    {
        $remaining = $this->event(['title' => 'Sisa Kursi', 'capacity' => 5]);
        $this->register($remaining);
        $this->register($remaining);
        $this->register($remaining, null, RegistrationStatus::Cancelled);

        $full = $this->event(['title' => 'Kursi Penuh', 'capacity' => 1]);
        $this->register($full);

        $this->event(['title' => 'Tanpa Batas', 'capacity' => null]);
        $this->event(['title' => 'Mulai Hari Ini', 'start_at' => '2026-12-16 19:00:00', 'end_at' => '2026-12-16 21:00:00']);
        $this->event(['title' => 'Mulai Besok', 'start_at' => '2026-12-17 09:00:00', 'end_at' => '2026-12-17 11:00:00']);
        $this->event(['title' => 'Lagi Jalan', 'start_at' => '2026-12-16 09:00:00', 'end_at' => '2026-12-16 12:00:00']);

        $this->get(route('events.index'))
            ->assertSee('Sisa 3 kursi')
            ->assertSee('Penuh')
            ->assertSee('Tanpa batas kuota')
            ->assertSee('Hari ini')
            ->assertSee('Besok')
            ->assertSee('Sedang berlangsung');
    }

    public function test_registered_badge_only_on_users_own_registrations_using_single_query(): void
    {
        $user = User::factory()->create();
        $mine = $this->event(['title' => 'Kegiatanku']);
        $cancelledMine = $this->event(['title' => 'Pernah Batal']);
        $other = $this->event(['title' => 'Kegiatan Orang']);
        $this->register($mine, $user);
        $this->register($cancelledMine, $user, RegistrationStatus::Cancelled);
        $this->register($other);

        $response = $this->actingAs($user)->get(route('events.index'))->assertOk();
        $response->assertSee('dusk="event-registered-badge"', false);
        $this->assertSame(1, substr_count($response->getContent(), 'dusk="event-registered-badge"'));
        $this->assertStringContainsString('Terdaftar', $this->cardHtml($response->getContent(), $mine->id));
        $this->assertStringNotContainsString('Terdaftar', $this->cardHtml($response->getContent(), $cancelledMine->id));

        // Jumlah query tidak bertambah walau kartu & pendaftaran bertambah (tanpa N+1).
        $countQueries = function () use ($user): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($user)->get(route('events.index'))->assertOk();

            return count(DB::getQueryLog());
        };

        $before = $countQueries();
        foreach (range(1, 4) as $i) {
            $this->register($this->event(), $user);
        }
        $this->assertSame($before, $countQueries());
    }

    public function test_index_empty_states(): void
    {
        $this->get(route('events.index'))
            ->assertOk()
            ->assertSee('Belum ada kegiatan mendatang');

        $this->event(['title' => 'Ada Satu']);

        $this->get(route('events.index', ['search' => 'tidak-ada']))
            ->assertSee('Kegiatan tidak ditemukan')
            ->assertDontSee('Belum ada kegiatan mendatang');
    }

    // ---------------------------------------------------------------- detail

    public function test_show_draft_and_deleted_return_404(): void
    {
        $draft = $this->event(['status' => EventStatus::Draft]);
        $deleted = $this->event();
        $deleted->delete();

        $this->get(route('events.show', $draft))->assertNotFound();
        $this->get(route('events.show', $deleted->id))->assertNotFound();
    }

    public function test_show_cancelled_and_ended_events_still_open_with_notice(): void
    {
        $cancelled = $this->event(['status' => EventStatus::Cancelled]);
        $ended = $this->event(['start_at' => '2026-12-10 09:00:00', 'end_at' => '2026-12-10 11:00:00']);
        $completed = $this->event(['status' => EventStatus::Completed]);

        $this->get(route('events.show', $cancelled))->assertOk()
            ->assertSee('Kegiatan ini dibatalkan oleh penyelenggara.')
            ->assertSee('Kegiatan Dibatalkan');
        $this->get(route('events.show', $ended))->assertOk()
            ->assertSee('Kegiatan ini sudah berakhir.')
            ->assertSee('Kegiatan Telah Berakhir');
        $this->get(route('events.show', $completed))->assertOk()
            ->assertSee('Kegiatan ini sudah berakhir.');
    }

    public function test_show_displays_details_with_escaped_description_and_quota(): void
    {
        $event = $this->event([
            'title' => 'Webinar Detail',
            'description' => "Baris pertama\nBaris <b>kedua</b>",
            'registration_closes_at' => '2026-12-21 21:00:00',
            'capacity' => 4,
        ]);
        $this->register($event);
        $unlimited = $this->event(['capacity' => null]);

        $response = $this->get(route('events.show', $event))->assertOk()
            ->assertSee('Webinar Detail')
            ->assertSee('Baris pertama<br />', false)
            ->assertSee('Baris &lt;b&gt;kedua&lt;/b&gt;', false)
            ->assertDontSee('<b>kedua</b>', false)
            ->assertSee('Senin, 21 Desember 2026, 21:00 WIB')
            ->assertSee('Selasa, 22 Desember 2026')
            ->assertSee('09:00–11:00 WIB')
            ->assertSee('Zoom')
            ->assertSee('Terisi 1/4')
            ->assertSee('progress-bar', false);
        $this->assertNoMeetingUrl($response);

        $this->get(route('events.show', $unlimited))->assertSee('Kuota tidak terbatas');
    }

    public function test_show_organizer_links_to_community_only_for_community_admin(): void
    {
        $community = User::factory()->admin()->create();
        UserProfile::factory()->for($community)->create([
            'organization_type' => OrganizationType::Community,
            'organization_name' => 'Komunitas Karier',
        ]);
        $plainAdmin = User::factory()->admin()->create(['name' => 'Admin Biasa']);

        $byCommunity = $this->event(['admin_id' => $community->id]);
        $byAdmin = $this->event(['admin_id' => $plainAdmin->id]);

        $this->get(route('events.show', $byCommunity))
            ->assertSee('Komunitas Karier')
            ->assertSee(route('communities.show', $community), false);

        $this->get(route('events.show', $byAdmin))
            ->assertSee('Admin Biasa')
            ->assertDontSee('dusk="event-organizer-link"', false);
    }

    public function test_show_other_events_from_same_organizer_max_three(): void
    {
        $admin = User::factory()->admin()->create();
        $current = $this->event(['admin_id' => $admin->id, 'title' => 'Kegiatan Utama']);
        foreach (range(1, 4) as $i) {
            $this->event(['admin_id' => $admin->id, 'title' => "Lain {$i}", 'start_at' => now()->addDays($i), 'end_at' => now()->addDays($i)->addHour()]);
        }
        $this->event(['admin_id' => $admin->id, 'title' => 'Lain Draf', 'status' => EventStatus::Draft]);
        $this->event(['title' => 'Penyelenggara Lain']);

        $response = $this->get(route('events.show', $current))->assertOk();

        $others = $response->viewData('otherEvents');
        $this->assertCount(3, $others);
        $this->assertSame(['Lain 1', 'Lain 2', 'Lain 3'], $others->pluck('title')->all());
        $response->assertSee('Kegiatan lain dari penyelenggara ini')
            ->assertDontSee('Lain Draf')
            ->assertDontSee('Penyelenggara Lain');
    }

    public function test_action_box_for_guest_admin_and_user(): void
    {
        $event = $this->event();

        $this->get(route('events.show', $event))
            ->assertSee('Masuk untuk mendaftar')
            ->assertSee(route('login'), false)
            ->assertDontSee('dusk="event-register-button"', false);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('events.show', $event))
            ->assertSee('Pendaftaran hanya untuk pengguna')
            ->assertDontSee('dusk="event-register-button"', false);

        $this->actingAs(User::factory()->create())
            ->get(route('events.show', $event))
            ->assertSee('dusk="event-register-button"', false)
            ->assertSee(route('events.register', $event), false);
    }

    public function test_action_box_for_registered_user_shows_badge_and_cancel_on_the_right(): void
    {
        $user = User::factory()->create();
        $event = $this->event();
        $this->register($event, $user);

        $response = $this->actingAs($user)->get(route('events.show', $event))->assertOk();

        $response->assertSeeInOrder(['dusk="event-registered-badge"', 'dusk="event-unregister-button"'], false)
            ->assertSee('Batalkan')
            ->assertSee('btn btn-danger', false)
            ->assertDontSee('dusk="event-register-button"', false);
        $this->assertNoMeetingUrl($response);
    }

    public function test_action_box_when_full_or_closed(): void
    {
        $user = User::factory()->create();

        $full = $this->event(['capacity' => 2]);
        $this->register($full);
        $this->register($full);
        $this->register($full, null, RegistrationStatus::Cancelled);

        $this->actingAs($user)->get(route('events.show', $full))
            ->assertSee('Kuota Penuh')
            ->assertSee('Slot akan terbuka bila ada peserta yang membatalkan.')
            ->assertSee('disabled', false)
            ->assertDontSee('dusk="event-register-button"', false);

        $closed = $this->event(['registration_closes_at' => '2026-12-16 08:00:00']);
        $this->actingAs($user)->get(route('events.show', $closed))
            ->assertSee('Pendaftaran Ditutup')
            ->assertDontSee('dusk="event-register-button"', false);

        $started = $this->event(['start_at' => '2026-12-16 09:00:00', 'end_at' => '2026-12-16 12:00:00']);
        $this->actingAs($user)->get(route('events.show', $started))
            ->assertSee('Kegiatan Sudah Dimulai')
            ->assertSee('Kegiatan ini sedang berlangsung.');
    }

    public function test_registration_state_rules(): void
    {
        $user = User::factory()->create();
        $admin = User::factory()->admin()->create();
        $event = $this->event(['capacity' => 1]);

        $this->assertSame(RegistrationState::Guest, $event->registrationState(null));
        $this->assertSame(RegistrationState::NotAllowed, $event->registrationState($admin));
        $this->assertSame(RegistrationState::CanRegister, $event->registrationState($user));

        $this->register($event, $user);
        $this->assertSame(RegistrationState::Registered, $event->fresh()->registrationState($user));
        $this->assertSame(RegistrationState::Full, $event->fresh()->registrationState(User::factory()->create()));

        $cancelled = $this->event(['status' => EventStatus::Cancelled]);
        $this->assertSame(RegistrationState::Cancelled, $cancelled->registrationState(null));
    }

    public function test_meeting_url_is_hidden_from_serialization(): void
    {
        $event = $this->event();

        $this->assertArrayNotHasKey('meeting_url', $event->toArray());
        $this->assertStringNotContainsString('rahasia', $event->toJson());
        $this->assertSame(self::MEETING_URL, $event->meeting_url);
    }

    public function test_navbar_events_menu_active_on_detail(): void
    {
        $event = $this->event();

        $html = $this->get(route('events.show', $event))->assertOk()->getContent();

        $this->assertMatchesRegularExpression(
            '#<a class="nav-link active"\s+href="'.preg_quote(route('events.index'), '#').'"\s+aria-current="page"#',
            $html
        );
    }

    // ---------------------------------------------------------------- landing

    public function test_landing_shows_max_three_events_starting_within_fourteen_days(): void
    {
        $this->event(['title' => 'Dekat Satu', 'start_at' => '2026-12-17 09:00:00', 'end_at' => '2026-12-17 11:00:00']);
        $this->event(['title' => 'Dekat Dua', 'start_at' => '2026-12-18 09:00:00', 'end_at' => '2026-12-18 11:00:00']);
        $this->event(['title' => 'Dekat Tiga', 'start_at' => '2026-12-19 09:00:00', 'end_at' => '2026-12-19 11:00:00']);
        $this->event(['title' => 'Dekat Empat', 'start_at' => '2026-12-20 09:00:00', 'end_at' => '2026-12-20 11:00:00']);
        $this->event(['title' => 'Terlalu Jauh', 'start_at' => '2027-01-05 09:00:00', 'end_at' => '2027-01-05 11:00:00']);
        $this->event(['title' => 'Draf Dekat', 'status' => EventStatus::Draft, 'start_at' => '2026-12-17 08:00:00', 'end_at' => '2026-12-17 09:00:00']);

        $response = $this->get(route('home'))->assertOk();

        $response->assertSee('Kegiatan Mendatang')
            ->assertSeeInOrder(['Dekat Satu', 'Dekat Dua', 'Dekat Tiga'])
            ->assertDontSee('Dekat Empat')
            ->assertDontSee('Terlalu Jauh')
            ->assertDontSee('Draf Dekat')
            ->assertSee('dusk="see-all-events"', false);
        $this->assertNoMeetingUrl($response);
    }

    public function test_landing_hides_events_section_when_none_upcoming(): void
    {
        $this->event(['start_at' => '2027-02-01 09:00:00', 'end_at' => '2027-02-01 11:00:00']);

        $this->get(route('home'))
            ->assertOk()
            ->assertDontSee('dusk="upcoming-events"', false)
            ->assertDontSee('Jadwal webinar dan mentoring terdekat akan tampil di bagian ini.');
    }

    private function cardHtml(string $html, int $eventId): string
    {
        $start = strpos($html, 'dusk="event-card-'.$eventId.'"');
        $end = strpos($html, '</article>', $start);

        return substr($html, $start, $end - $start);
    }
}
