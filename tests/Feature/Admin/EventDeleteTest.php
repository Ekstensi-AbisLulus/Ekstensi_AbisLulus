<?php

namespace Tests\Feature\Admin;

use App\Enums\EventStatus;
use App\Enums\OrganizationType;
use App\Enums\RegistrationStatus;
use App\Models\CareerEvent;
use App\Models\EventRegistration;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * PBI-21 Hapus Webinar (DELETE /admin/events/{event}).
 */
class EventDeleteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-12-12 10:00:00', 'Asia/Jakarta'));
    }

    private function upcomingEvent(User $admin, array $attributes = []): CareerEvent
    {
        return CareerEvent::factory()->for($admin, 'admin')->create(array_merge([
            'title' => 'Webinar Mendatang',
            'start_at' => '2026-12-20 09:00:00',
            'end_at' => '2026-12-20 11:00:00',
            'status' => EventStatus::Published,
        ], $attributes));
    }

    /**
     * @return list<EventRegistration>
     */
    private function registerMany(CareerEvent $event, int $count, RegistrationStatus $status = RegistrationStatus::Registered, ?User $user = null): array
    {
        return array_map(fn () => EventRegistration::create([
            'user_id' => ($user ?? User::factory()->create())->id,
            'event_id' => $event->id,
            'status' => $status,
            'registered_at' => now()->subDay(),
            'cancelled_at' => $status === RegistrationStatus::Cancelled ? now() : null,
        ]), range(1, $count));
    }

    private function deleteAs(User $user, CareerEvent $event)
    {
        return $this->actingAs($user)
            ->from(route('admin.events.show', $event))
            ->delete(route('admin.events.destroy', $event));
    }

    public function test_cancelled_completed_and_draft_events_can_be_deleted_keeping_registrations(): void
    {
        $admin = User::factory()->admin()->create();

        $cancelled = $this->upcomingEvent($admin, ['status' => EventStatus::Cancelled]);
        $this->registerMany($cancelled, 2);
        $completed = $this->upcomingEvent($admin, [
            'start_at' => '2026-12-01 09:00:00',
            'end_at' => '2026-12-01 11:00:00',
            'status' => EventStatus::Completed,
        ]);
        $this->registerMany($completed, 1, RegistrationStatus::Attended);
        $draft = $this->upcomingEvent($admin, ['status' => EventStatus::Draft]);
        $this->registerMany($draft, 1);

        foreach ([$cancelled, $completed, $draft] as $event) {
            $this->deleteAs($admin, $event)
                ->assertRedirect(route('admin.events.index'))
                ->assertSessionHas('success', 'Kegiatan berhasil dihapus.');

            $this->assertSoftDeleted($event);
        }

        $this->assertDatabaseCount('career_events', 3);
        $this->assertSame(4, EventRegistration::count());
        $this->assertSame(2, EventRegistration::where('event_id', $cancelled->id)->where('status', RegistrationStatus::Registered)->count());
    }

    public function test_published_event_that_ended_or_has_no_registrants_can_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();

        $ended = $this->upcomingEvent($admin, [
            'start_at' => '2026-12-05 09:00:00',
            'end_at' => '2026-12-05 11:00:00',
        ]);
        $this->registerMany($ended, 3);
        $empty = $this->upcomingEvent($admin);

        $this->deleteAs($admin, $ended)->assertSessionHas('success');
        $this->deleteAs($admin, $empty)->assertSessionHas('success');

        $this->assertSoftDeleted($ended);
        $this->assertSoftDeleted($empty);
        $this->assertSame(3, EventRegistration::where('event_id', $ended->id)->count());
    }

    public function test_upcoming_event_with_active_registrants_is_rejected(): void
    {
        $admin = User::factory()->admin()->create();
        $event = $this->upcomingEvent($admin);
        $this->registerMany($event, 3);
        $this->registerMany($event, 2, RegistrationStatus::Cancelled);

        $this->deleteAs($admin, $event)
            ->assertRedirect(route('admin.events.show', $event))
            ->assertSessionHas('error', 'Kegiatan masih memiliki 3 pendaftar. Ubah statusnya menjadi Dibatalkan terlebih dahulu.');

        $this->assertNotSoftDeleted($event);
    }

    public function test_only_cancelled_registrations_do_not_block_deletion(): void
    {
        $admin = User::factory()->admin()->create();
        $event = $this->upcomingEvent($admin);
        $this->registerMany($event, 4, RegistrationStatus::Cancelled);

        $this->deleteAs($admin, $event)->assertSessionHas('success', 'Kegiatan berhasil dihapus.');

        $this->assertSoftDeleted($event);
        $this->assertSame(4, EventRegistration::where('event_id', $event->id)->count());
    }

    public function test_thumbnail_file_is_kept_after_delete(): void
    {
        Storage::fake('public');

        $admin = User::factory()->admin()->create();
        $path = UploadedFile::fake()->image('sampul.jpg')->store('events', 'public');
        $event = $this->upcomingEvent($admin, ['thumbnail_url' => $path]);

        $this->deleteAs($admin, $event)->assertSessionHas('success');

        Storage::disk('public')->assertExists($path);
        $this->assertSame($path, CareerEvent::withTrashed()->find($event->id)->thumbnail_url);
    }

    public function test_deleted_event_disappears_from_admin_list_community_and_public_detail(): void
    {
        $admin = User::factory()->admin()->create();
        UserProfile::factory()->for($admin)->create([
            'organization_type' => OrganizationType::Community,
            'organization_name' => 'Komunitas Uji',
        ]);
        $deleted = $this->upcomingEvent($admin, ['title' => 'Webinar Terhapus']);
        $this->upcomingEvent($admin, ['title' => 'Webinar Tetap Ada']);

        $this->deleteAs($admin, $deleted)->assertSessionHas('success');

        $this->actingAs($admin)
            ->get(route('admin.events.index'))
            ->assertSee('Kegiatan berhasil dihapus.')
            ->assertSee('Webinar Tetap Ada')
            ->assertDontSee('Webinar Terhapus');

        $this->actingAs($admin)->get(route('admin.events.show', $deleted))->assertNotFound();
        $this->actingAs($admin)->get(route('admin.events.participants', $deleted))->assertNotFound();

        auth()->logout();

        $this->get(route('communities.show', $admin))
            ->assertOk()
            ->assertSee('Webinar Tetap Ada')
            ->assertDontSee('Webinar Terhapus');

        $this->get(route('events.show', $deleted->id))->assertNotFound();
    }

    public function test_user_history_still_shows_deleted_event_with_label_and_no_link(): void
    {
        $admin = User::factory()->admin()->create();
        $participant = User::factory()->create();
        $event = $this->upcomingEvent($admin, ['title' => 'Webinar Riwayat', 'status' => EventStatus::Cancelled]);
        $this->registerMany($event, 1, RegistrationStatus::Registered, $participant);

        $this->deleteAs($admin, $event)->assertSessionHas('success');

        $this->actingAs($participant)
            ->get(route('profile.history.events'))
            ->assertOk()
            ->assertSee('Webinar Riwayat')
            ->assertSee('Konten sudah dihapus')
            ->assertDontSee('dusk="meeting-link"', false)
            ->assertDontSee(route('events.show', $event->id), false);
    }

    public function test_delete_buttons_and_modal_rendered(): void
    {
        $admin = User::factory()->admin()->create();
        $deletable = $this->upcomingEvent($admin, ['title' => 'Webinar Boleh Hapus']);
        $blocked = $this->upcomingEvent($admin, ['title' => 'Webinar Ada Peserta']);
        $this->registerMany($blocked, 2);

        $this->actingAs($admin)
            ->get(route('admin.events.index'))
            ->assertSee('dusk="event-delete-'.$deletable->id.'"', false)
            ->assertSee('dusk="event-delete-'.$blocked->id.'"', false)
            ->assertSee("Hapus kegiatan <strong>'Webinar Boleh Hapus'</strong>?", false)
            ->assertSee('Riwayat peserta tetap tersimpan.')
            ->assertSee('dusk="deleteEventModal-'.$deletable->id.'-confirm"', false)
            ->assertDontSee('dusk="deleteEventModal-'.$blocked->id.'-confirm"', false)
            ->assertSee('Kegiatan masih memiliki 2 pendaftar. Ubah statusnya menjadi Dibatalkan terlebih dahulu.');

        $this->actingAs($admin)
            ->get(route('admin.events.show', $deletable))
            ->assertSee('dusk="event-delete-button"', false)
            ->assertSee('dusk="deleteEventModal-confirm"', false);
    }

    public function test_other_admin_forbidden_and_super_admin_allowed(): void
    {
        $owner = User::factory()->admin()->create();
        $otherAdmin = User::factory()->admin()->create();
        $superAdmin = User::factory()->superAdmin()->create();
        $event = $this->upcomingEvent($owner);

        $this->deleteAs($otherAdmin, $event)->assertForbidden();
        $this->assertNotSoftDeleted($event);

        $this->deleteAs($superAdmin, $event)->assertRedirect(route('admin.events.index'));
        $this->assertSoftDeleted($event);
    }

    public function test_regular_user_forbidden_and_guest_redirected(): void
    {
        $event = $this->upcomingEvent(User::factory()->admin()->create());

        $this->deleteAs(User::factory()->create(), $event)->assertForbidden();

        auth()->logout();

        $this->delete(route('admin.events.destroy', $event))->assertRedirect('/login');
        $this->assertNotSoftDeleted($event);
    }
}
