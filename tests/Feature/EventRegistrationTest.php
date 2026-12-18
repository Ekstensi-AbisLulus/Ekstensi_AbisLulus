<?php

namespace Tests\Feature;

use App\Enums\EventStatus;
use App\Enums\RegistrationStatus;
use App\Models\CareerEvent;
use App\Models\EventRegistration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Pendaftaran, pembatalan, dan gabung sesi kegiatan oleh pengguna.
 */
class EventRegistrationTest extends TestCase
{
    use RefreshDatabase;

    private const MEETING_URL = 'https://zoom.us/j/rahasia-12345';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-12-18 10:00:00', 'Asia/Jakarta'));
    }

    private function event(array $attributes = []): CareerEvent
    {
        return CareerEvent::factory()->create(array_merge([
            'title' => 'Webinar Karier',
            'start_at' => '2026-12-22 09:00:00',
            'end_at' => '2026-12-22 11:00:00',
            'registration_closes_at' => null,
            'status' => EventStatus::Published,
            'meeting_url' => self::MEETING_URL,
            'capacity' => 10,
        ], $attributes));
    }

    private function registration(CareerEvent $event, User $user, RegistrationStatus $status = RegistrationStatus::Registered): EventRegistration
    {
        return EventRegistration::create([
            'user_id' => $user->id,
            'event_id' => $event->id,
            'status' => $status,
            'registered_at' => now()->subDay(),
            'cancelled_at' => $status === RegistrationStatus::Cancelled ? now()->subHours(2) : null,
        ]);
    }

    // ---------------------------------------------------------------- daftar

    public function test_user_can_register_and_event_appears_in_history(): void
    {
        $user = User::factory()->create();
        $event = $this->event();

        $this->actingAs($user)
            ->post(route('events.register', $event))
            ->assertRedirect(route('events.show', $event))
            ->assertSessionHas('success', 'Berhasil mendaftar. Kegiatan sudah masuk ke riwayatmu.');

        $registration = EventRegistration::sole();
        $this->assertSame($user->id, $registration->user_id);
        $this->assertSame(RegistrationStatus::Registered, $registration->status);
        $this->assertTrue($registration->registered_at->equalTo(now()));

        $this->actingAs($user)
            ->get(route('profile.history.events'))
            ->assertOk()
            ->assertSee('Webinar Karier')
            ->assertSee(route('events.show', $event), false)
            ->assertSee(route('events.join', $event), false)
            ->assertSee('Gabung Sesi')
            ->assertDontSee(self::MEETING_URL, false);
    }

    public function test_capacity_cannot_be_exceeded_when_two_users_take_last_seat(): void
    {
        $event = $this->event(['capacity' => 2]);
        $this->registration($event, User::factory()->create());
        $this->registration($event, User::factory()->create(), RegistrationStatus::Cancelled);

        $first = User::factory()->create();
        $second = User::factory()->create();

        $this->actingAs($first)->post(route('events.register', $event))->assertSessionHas('success');
        $this->actingAs($second)
            ->post(route('events.register', $event))
            ->assertRedirect(route('events.show', $event))
            ->assertSessionHas('error', 'Kuota kegiatan sudah penuh.');

        $this->assertSame(2, $event->activeRegistrations()->count());
        $this->assertFalse(EventRegistration::where('user_id', $second->id)->exists());
    }

    public function test_registration_rejected_for_draft_started_closed_cancelled_and_duplicate(): void
    {
        $user = User::factory()->create();

        $draft = $this->event(['status' => EventStatus::Draft]);
        $this->actingAs($user)->post(route('events.register', $draft))->assertNotFound();

        $cases = [
            'Kegiatan sudah dimulai, pendaftaran ditutup.' => $this->event(['start_at' => '2026-12-18 09:00:00', 'end_at' => '2026-12-18 12:00:00']),
            'Pendaftaran kegiatan ini sudah ditutup.' => $this->event(['registration_closes_at' => '2026-12-18 08:00:00']),
            'Kegiatan ini dibatalkan oleh penyelenggara.' => $this->event(['status' => EventStatus::Cancelled]),
            'Kegiatan sudah berakhir.' => $this->event(['start_at' => '2026-12-10 09:00:00', 'end_at' => '2026-12-10 11:00:00']),
        ];

        foreach ($cases as $message => $event) {
            $this->actingAs($user)
                ->post(route('events.register', $event))
                ->assertSessionHas('error', $message);
        }

        $this->assertSame(0, EventRegistration::count());

        $registered = $this->event();
        $this->registration($registered, $user);

        $this->actingAs($user)
            ->post(route('events.register', $registered))
            ->assertSessionHas('error', 'Kamu sudah terdaftar di kegiatan ini.');

        $this->assertSame(1, EventRegistration::count());
    }

    public function test_re_registering_after_cancel_reuses_same_row(): void
    {
        $user = User::factory()->create();
        $event = $this->event();
        $old = $this->registration($event, $user, RegistrationStatus::Cancelled);

        $this->actingAs($user)
            ->post(route('events.register', $event))
            ->assertSessionHas('success');

        $this->assertSame(1, EventRegistration::count());
        $fresh = $old->fresh();
        $this->assertSame(RegistrationStatus::Registered, $fresh->status);
        $this->assertNull($fresh->cancelled_at);
        $this->assertTrue($fresh->registered_at->equalTo(now()));
    }

    public function test_admin_super_admin_and_guest_cannot_register(): void
    {
        $event = $this->event();

        $this->actingAs(User::factory()->admin()->create())->post(route('events.register', $event))->assertForbidden();
        $this->actingAs(User::factory()->superAdmin()->create())->post(route('events.register', $event))->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->delete(route('events.unregister', $event))->assertForbidden();

        auth()->logout();

        $this->post(route('events.register', $event))->assertRedirect('/login');
        $this->delete(route('events.unregister', $event))->assertRedirect('/login');

        $this->assertSame(0, EventRegistration::count());
    }

    // ---------------------------------------------------------------- batal

    public function test_user_can_cancel_before_start_and_seat_is_released(): void
    {
        $event = $this->event(['capacity' => 1]);
        $owner = User::factory()->create();
        $waiting = User::factory()->create();
        $registration = $this->registration($event, $owner);

        $this->actingAs($waiting)->post(route('events.register', $event))->assertSessionHas('error', 'Kuota kegiatan sudah penuh.');

        $this->actingAs($owner)
            ->delete(route('events.unregister', $event))
            ->assertRedirect(route('events.show', $event))
            ->assertSessionHas('success', 'Pendaftaran berhasil dibatalkan.');

        $fresh = $registration->fresh();
        $this->assertSame(RegistrationStatus::Cancelled, $fresh->status);
        $this->assertTrue($fresh->cancelled_at->equalTo(now()));

        $this->actingAs($waiting)->post(route('events.register', $event))->assertSessionHas('success');
        $this->assertSame(1, $event->activeRegistrations()->count());
    }

    public function test_cancel_only_affects_own_registration(): void
    {
        $event = $this->event();
        $owner = User::factory()->create();
        $registration = $this->registration($event, $owner);

        $this->actingAs(User::factory()->create())
            ->delete(route('events.unregister', $event))
            ->assertSessionHas('error', 'Kamu tidak memiliki pendaftaran aktif di kegiatan ini.');

        $this->assertSame(RegistrationStatus::Registered, $registration->fresh()->status);
    }

    public function test_cannot_cancel_after_event_started_or_when_already_cancelled(): void
    {
        $user = User::factory()->create();

        $started = $this->event(['start_at' => '2026-12-18 09:30:00', 'end_at' => '2026-12-18 12:00:00']);
        $registration = $this->registration($started, $user);

        $this->actingAs($user)
            ->delete(route('events.unregister', $started))
            ->assertSessionHas('error', 'Pendaftaran tidak dapat dibatalkan karena kegiatan sudah dimulai.');
        $this->assertSame(RegistrationStatus::Registered, $registration->fresh()->status);

        $cancelled = $this->event();
        $this->registration($cancelled, $user, RegistrationStatus::Cancelled);

        $this->actingAs($user)
            ->delete(route('events.unregister', $cancelled))
            ->assertSessionHas('error', 'Kamu tidak memiliki pendaftaran aktif di kegiatan ini.');
    }

    // ---------------------------------------------------------------- gabung

    public function test_join_rejects_guest_admin_non_participant_and_cancelled_registration(): void
    {
        $event = $this->event(['start_at' => '2026-12-18 10:05:00', 'end_at' => '2026-12-18 12:00:00']);

        $this->get(route('events.join', $event))->assertRedirect('/login');
        $this->actingAs(User::factory()->admin()->create())->get(route('events.join', $event))->assertForbidden();

        $this->actingAs(User::factory()->create())
            ->get(route('events.join', $event))
            ->assertRedirect(route('events.show', $event))
            ->assertSessionHas('error', 'Kamu belum terdaftar di kegiatan ini.');

        $cancelledUser = User::factory()->create();
        $this->registration($event, $cancelledUser, RegistrationStatus::Cancelled);

        $this->actingAs($cancelledUser)
            ->get(route('events.join', $event))
            ->assertSessionHas('error', 'Kamu belum terdaftar di kegiatan ini.');
    }

    public function test_join_respects_time_window_and_redirects_valid_participant(): void
    {
        $user = User::factory()->create();
        $event = $this->event(['start_at' => '2026-12-18 10:16:00', 'end_at' => '2026-12-18 12:00:00']);
        $registration = $this->registration($event, $user);

        // 16 menit sebelum mulai: belum dibuka.
        $this->actingAs($user)
            ->get(route('events.join', $event))
            ->assertRedirect(route('events.show', $event))
            ->assertSessionHas('error', 'Link dapat dibuka 15 menit sebelum kegiatan dimulai (pukul 10:01 WIB).');
        $this->assertNull($registration->fresh()->joined_at);

        // Tepat 15 menit sebelum mulai: dibuka.
        $this->travelTo(Carbon::parse('2026-12-18 10:01:00', 'Asia/Jakarta'));
        $this->actingAs($user)->get(route('events.join', $event))->assertRedirect(self::MEETING_URL);
        $firstJoin = $registration->fresh()->joined_at;
        $this->assertTrue($firstJoin->equalTo(now()));

        // Saat berlangsung: tetap bisa, joined_at tidak ditimpa.
        $this->travelTo(Carbon::parse('2026-12-18 11:00:00', 'Asia/Jakarta'));
        $this->actingAs($user)->get(route('events.join', $event))->assertRedirect(self::MEETING_URL);
        $this->assertTrue($registration->fresh()->joined_at->equalTo($firstJoin));

        // Setelah selesai: ditolak.
        $this->travelTo(Carbon::parse('2026-12-18 12:01:00', 'Asia/Jakarta'));
        $this->actingAs($user)
            ->get(route('events.join', $event))
            ->assertSessionHas('error', 'Kegiatan sudah berakhir.');
    }

    public function test_join_rejected_when_event_cancelled(): void
    {
        $user = User::factory()->create();
        $event = $this->event(['start_at' => '2026-12-18 10:05:00', 'end_at' => '2026-12-18 12:00:00', 'status' => EventStatus::Cancelled]);
        $this->registration($event, $user);

        $this->actingAs($user)
            ->get(route('events.join', $event))
            ->assertSessionHas('error', 'Kegiatan ini dibatalkan oleh penyelenggara.');
    }

    // ---------------------------------------------------------------- tampilan

    public function test_detail_shows_disabled_join_before_window_and_cancel_modal(): void
    {
        $user = User::factory()->create();
        $event = $this->event();
        $this->registration($event, $user);

        $response = $this->actingAs($user)->get(route('events.show', $event))->assertOk();

        $response->assertSeeInOrder(['dusk="event-registered-badge"', 'dusk="event-unregister-button"'], false)
            ->assertSee('dusk="cancel-registration-modal"', false)
            ->assertSee(route('events.unregister', $event), false)
            ->assertSee('Gabung Sesi')
            ->assertSee('Link dibuka 22 Desember 2026, 08:45 WIB')
            ->assertDontSee(route('events.join', $event), false)
            ->assertDontSee(self::MEETING_URL, false);
    }

    public function test_detail_shows_active_join_during_event_without_cancel(): void
    {
        $user = User::factory()->create();
        $event = $this->event(['start_at' => '2026-12-18 09:30:00', 'end_at' => '2026-12-18 12:00:00']);
        $this->registration($event, $user);

        $this->actingAs($user)
            ->get(route('events.show', $event))
            ->assertOk()
            ->assertSee('dusk="event-registered-badge"', false)
            ->assertSee(route('events.join', $event), false)
            ->assertDontSee('dusk="event-unregister-button"', false)
            ->assertDontSee('dusk="cancel-registration-modal"', false)
            ->assertDontSee(self::MEETING_URL, false);
    }

    public function test_history_hides_meeting_url_and_links_titles_except_deleted(): void
    {
        $user = User::factory()->create();
        $active = $this->event(['title' => 'Kegiatan Aktif']);
        $deleted = $this->event(['title' => 'Kegiatan Dihapus', 'status' => EventStatus::Cancelled]);
        $this->registration($active, $user);
        $this->registration($deleted, $user);
        $deleted->delete();

        $html = $this->actingAs($user)
            ->get(route('profile.history.events'))
            ->assertOk()
            ->assertSee(route('events.show', $active), false)
            ->assertDontSee(route('events.show', $deleted->id).'"', false)
            ->assertSee('Konten sudah dihapus')
            ->assertDontSee('Buka Link')
            ->assertDontSee('zoom.us', false)
            ->getContent();

        $this->assertSame(1, substr_count($html, 'dusk="meeting-link"'));
    }
}
