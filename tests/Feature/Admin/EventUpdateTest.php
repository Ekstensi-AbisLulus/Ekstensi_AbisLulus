<?php

namespace Tests\Feature\Admin;

use App\Enums\EventCategory;
use App\Enums\EventPlatform;
use App\Enums\EventStatus;
use App\Enums\RegistrationStatus;
use App\Models\CareerEvent;
use App\Models\EventRegistration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * PBI-20 Update Webinar (/admin/events/{event}/edit).
 */
class EventUpdateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-12-11 10:00:00', 'Asia/Jakarta'));
    }

    private function makeEvent(User $admin, array $attributes = []): CareerEvent
    {
        return CareerEvent::factory()->for($admin, 'admin')->create(array_merge([
            'title' => 'Webinar Lama',
            'description' => 'Deskripsi lama.',
            'category' => EventCategory::Hardskill,
            'start_at' => '2026-12-20 09:00:00',
            'end_at' => '2026-12-20 11:00:00',
            'registration_closes_at' => '2026-12-19 21:00:00',
            'platform' => EventPlatform::Zoom,
            'meeting_url' => 'https://zoom.us/j/1111111111',
            'capacity' => 50,
            'status' => EventStatus::Published,
            'thumbnail_url' => null,
        ], $attributes));
    }

    /**
     * Payload berisi data kegiatan saat ini (format datetime-local) ditambah perubahan.
     *
     * @return array<string, mixed>
     */
    private function payload(CareerEvent $event, array $overrides = []): array
    {
        return array_merge([
            'title' => $event->title,
            'description' => $event->description,
            'category' => $event->category->value,
            'start_at' => $event->start_at->format('Y-m-d\TH:i'),
            'end_at' => $event->end_at->format('Y-m-d\TH:i'),
            'registration_closes_at' => $event->registration_closes_at?->format('Y-m-d\TH:i') ?? '',
            'platform' => $event->platform->value,
            'meeting_url' => $event->meeting_url,
            'capacity' => $event->capacity ?? '',
            'status' => $event->status->value,
        ], $overrides);
    }

    private function registerMany(CareerEvent $event, int $count, RegistrationStatus $status = RegistrationStatus::Registered): void
    {
        foreach (range(1, $count) as $i) {
            EventRegistration::create([
                'user_id' => User::factory()->create()->id,
                'event_id' => $event->id,
                'status' => $status,
                'registered_at' => now()->subDay(),
                'cancelled_at' => $status === RegistrationStatus::Cancelled ? now() : null,
            ]);
        }
    }

    public function test_edit_form_is_prefilled_with_existing_data(): void
    {
        $admin = User::factory()->admin()->create();
        $event = $this->makeEvent($admin, ['thumbnail_url' => 'https://example.com/sampul-lama.jpg']);

        $this->actingAs($admin)
            ->get(route('admin.events.edit', $event))
            ->assertOk()
            ->assertSee('Ubah Kegiatan')
            ->assertSee('value="Webinar Lama"', false)
            ->assertSee('value="2026-12-20T09:00"', false)
            ->assertSee('value="2026-12-20T11:00"', false)
            ->assertSee('value="2026-12-19T21:00"', false)
            ->assertSee('value="https://zoom.us/j/1111111111"', false)
            ->assertSee('Sampul Saat Ini')
            ->assertSee('https://example.com/sampul-lama.jpg', false)
            ->assertSee('value="cancelled"', false)
            ->assertSee('value="completed"', false);
    }

    public function test_admin_can_update_event_including_meeting_url(): void
    {
        $admin = User::factory()->admin()->create();
        $otherAdmin = User::factory()->admin()->create();
        $event = $this->makeEvent($admin);

        $this->actingAs($admin)
            ->put(route('admin.events.update', $event), $this->payload($event, [
                'title' => 'Webinar Baru',
                'description' => 'Deskripsi baru.',
                'category' => EventCategory::Softskill->value,
                'start_at' => '2026-12-22T13:00',
                'end_at' => '2026-12-22T15:00',
                'registration_closes_at' => '2026-12-22T12:00',
                'platform' => EventPlatform::GoogleMeet->value,
                'meeting_url' => 'https://meet.google.com/abc-defg-hij',
                'capacity' => '',
                'admin_id' => $otherAdmin->id,
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.events.show', $event))
            ->assertSessionHas('success', 'Kegiatan berhasil diperbarui.');

        $event->refresh();
        $this->assertSame('Webinar Baru', $event->title);
        $this->assertSame('Deskripsi baru.', $event->description);
        $this->assertSame(EventCategory::Softskill, $event->category);
        $this->assertSame('2026-12-22 13:00', $event->start_at->format('Y-m-d H:i'));
        $this->assertSame('2026-12-22 12:00', $event->registration_closes_at->format('Y-m-d H:i'));
        $this->assertSame(EventPlatform::GoogleMeet, $event->platform);
        $this->assertSame('https://meet.google.com/abc-defg-hij', $event->meeting_url);
        $this->assertNull($event->capacity);
        $this->assertSame($admin->id, $event->admin_id);
    }

    public function test_capacity_below_active_registrations_is_rejected(): void
    {
        $admin = User::factory()->admin()->create();
        $event = $this->makeEvent($admin, ['capacity' => 20]);
        $this->registerMany($event, 12);
        $this->registerMany($event, 3, RegistrationStatus::Cancelled);

        $this->actingAs($admin)
            ->put(route('admin.events.update', $event), $this->payload($event, ['capacity' => '11']))
            ->assertSessionHasErrors(['capacity' => 'Kuota minimal 12 karena sudah ada 12 pendaftar.']);

        $this->assertSame(20, $event->fresh()->capacity);

        // Tepat sama dengan jumlah pendaftar aktif (cancelled tidak dihitung) diterima.
        $this->actingAs($admin)
            ->put(route('admin.events.update', $event), $this->payload($event, ['capacity' => '12']))
            ->assertSessionHasNoErrors();

        $this->assertSame(12, $event->fresh()->capacity);
    }

    public function test_event_that_already_started_can_still_update_description(): void
    {
        $admin = User::factory()->admin()->create();
        $event = $this->makeEvent($admin, [
            'start_at' => '2026-12-11 09:00:00',
            'end_at' => '2026-12-11 12:00:00',
            'registration_closes_at' => '2026-12-10 21:00:00',
        ]);

        $this->actingAs($admin)
            ->put(route('admin.events.update', $event), $this->payload($event, ['description' => 'Deskripsi diperbaiki.']))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.events.show', $event));

        $this->assertSame('Deskripsi diperbaiki.', $event->fresh()->description);
    }

    public function test_changed_start_or_registration_deadline_must_be_in_future(): void
    {
        $admin = User::factory()->admin()->create();
        $event = $this->makeEvent($admin, [
            'start_at' => '2026-12-11 09:00:00',
            'end_at' => '2026-12-11 12:00:00',
            'registration_closes_at' => null,
        ]);

        $this->actingAs($admin)
            ->put(route('admin.events.update', $event), $this->payload($event, ['start_at' => '2026-12-11T08:30']))
            ->assertSessionHasErrors(['start_at' => 'Waktu mulai harus di masa depan.']);

        $this->actingAs($admin)
            ->put(route('admin.events.update', $event), $this->payload($event, ['registration_closes_at' => '2026-12-11T08:00']))
            ->assertSessionHasErrors(['registration_closes_at' => 'Batas pendaftaran harus di masa depan.']);

        // Aturan dasar tetap berlaku walau tanggal tidak berubah.
        $this->actingAs($admin)
            ->put(route('admin.events.update', $event), $this->payload($event, ['end_at' => '2026-12-11T08:00']))
            ->assertSessionHasErrors(['end_at' => 'Waktu selesai harus setelah waktu mulai.']);

        $this->assertSame('2026-12-11 09:00', $event->fresh()->start_at->format('Y-m-d H:i'));
    }

    public function test_status_completed_only_after_event_ended(): void
    {
        $admin = User::factory()->admin()->create();
        $upcoming = $this->makeEvent($admin);

        $this->actingAs($admin)
            ->put(route('admin.events.update', $upcoming), $this->payload($upcoming, ['status' => 'completed']))
            ->assertSessionHasErrors(['status' => 'Status Selesai hanya bisa dipilih setelah waktu selesai kegiatan lewat.']);

        $ended = $this->makeEvent($admin, [
            'start_at' => '2026-12-05 09:00:00',
            'end_at' => '2026-12-05 11:00:00',
            'registration_closes_at' => null,
        ]);

        $this->actingAs($admin)
            ->put(route('admin.events.update', $ended), $this->payload($ended, ['status' => 'completed']))
            ->assertSessionHasNoErrors();

        $this->assertSame(EventStatus::Completed, $ended->fresh()->status);
    }

    public function test_cancel_keeps_registrations_unchanged(): void
    {
        $admin = User::factory()->admin()->create();
        $event = $this->makeEvent($admin);
        $this->registerMany($event, 2);

        $this->actingAs($admin)
            ->put(route('admin.events.update', $event), $this->payload($event, ['status' => 'cancelled']))
            ->assertSessionHasNoErrors();

        $this->assertSame(EventStatus::Cancelled, $event->fresh()->status);
        $this->assertSame(2, $event->registrations()->where('status', RegistrationStatus::Registered)->count());
    }

    public function test_back_to_draft_rejected_when_event_has_active_registrations(): void
    {
        $admin = User::factory()->admin()->create();
        $withRegistrants = $this->makeEvent($admin);
        $this->registerMany($withRegistrants, 3);

        $this->actingAs($admin)
            ->put(route('admin.events.update', $withRegistrants), $this->payload($withRegistrants, ['status' => 'draft']))
            ->assertSessionHasErrors(['status' => 'Kegiatan tidak bisa dikembalikan ke Draf karena sudah ada 3 pendaftar.']);

        $this->assertSame(EventStatus::Published, $withRegistrants->fresh()->status);

        $onlyCancelled = $this->makeEvent($admin);
        $this->registerMany($onlyCancelled, 2, RegistrationStatus::Cancelled);

        $this->actingAs($admin)
            ->put(route('admin.events.update', $onlyCancelled), $this->payload($onlyCancelled, ['status' => 'draft']))
            ->assertSessionHasNoErrors();

        $this->assertSame(EventStatus::Draft, $onlyCancelled->fresh()->status);
    }

    public function test_invalid_status_value_is_rejected(): void
    {
        $admin = User::factory()->admin()->create();
        $event = $this->makeEvent($admin);

        $this->actingAs($admin)
            ->put(route('admin.events.update', $event), $this->payload($event, ['status' => 'ngawur']))
            ->assertSessionHasErrors(['status' => 'Status kegiatan tidak valid.']);
    }

    public function test_uploading_new_thumbnail_deletes_old_file(): void
    {
        Storage::fake('public');

        $admin = User::factory()->admin()->create();
        $oldPath = UploadedFile::fake()->image('lama.jpg')->store('events', 'public');
        $event = $this->makeEvent($admin, ['thumbnail_url' => $oldPath]);

        $this->actingAs($admin)
            ->put(route('admin.events.update', $event), $this->payload($event, [
                'thumbnail' => UploadedFile::fake()->image('baru.jpg'),
            ]))
            ->assertSessionHasNoErrors();

        $newPath = $event->fresh()->thumbnail_url;
        $this->assertNotSame($oldPath, $newPath);
        $this->assertStringStartsWith('events/', $newPath);
        Storage::disk('public')->assertExists($newPath);
        Storage::disk('public')->assertMissing($oldPath);
    }

    public function test_thumbnail_kept_when_no_new_thumbnail_given(): void
    {
        Storage::fake('public');

        $admin = User::factory()->admin()->create();
        $oldPath = UploadedFile::fake()->image('lama.jpg')->store('events', 'public');
        $event = $this->makeEvent($admin, ['thumbnail_url' => $oldPath]);

        $this->actingAs($admin)
            ->put(route('admin.events.update', $event), $this->payload($event, ['title' => 'Judul Saja']))
            ->assertSessionHasNoErrors();

        $this->assertSame($oldPath, $event->fresh()->thumbnail_url);
        Storage::disk('public')->assertExists($oldPath);
    }

    public function test_switching_to_thumbnail_url_deletes_old_file(): void
    {
        Storage::fake('public');

        $admin = User::factory()->admin()->create();
        $oldPath = UploadedFile::fake()->image('lama.jpg')->store('events', 'public');
        $event = $this->makeEvent($admin, ['thumbnail_url' => $oldPath]);

        $this->actingAs($admin)
            ->put(route('admin.events.update', $event), $this->payload($event, ['thumbnail_url' => 'https://example.com/baru.jpg']))
            ->assertSessionHasNoErrors();

        $this->assertSame('https://example.com/baru.jpg', $event->fresh()->thumbnail_url);
        Storage::disk('public')->assertMissing($oldPath);
    }

    public function test_failed_update_keeps_old_thumbnail_and_discards_new_upload(): void
    {
        Storage::fake('public');

        $admin = User::factory()->admin()->create();
        $oldPath = UploadedFile::fake()->image('lama.jpg')->store('events', 'public');
        $event = $this->makeEvent($admin, ['thumbnail_url' => $oldPath]);

        $this->actingAs($admin)
            ->put(route('admin.events.update', $event), $this->payload($event, [
                'thumbnail' => UploadedFile::fake()->image('baru.jpg'),
                'meeting_url' => 'bukan-link',
            ]))
            ->assertSessionHasErrors('meeting_url');

        $this->assertSame($oldPath, $event->fresh()->thumbnail_url);
        Storage::disk('public')->assertExists($oldPath);
        $this->assertCount(1, Storage::disk('public')->files('events'));
    }

    public function test_registrant_warning_shown_only_when_event_has_active_registrations(): void
    {
        $admin = User::factory()->admin()->create();
        $warning = 'Pastikan mereka mengetahui perubahan ini.';

        $empty = $this->makeEvent($admin);
        $this->actingAs($admin)
            ->get(route('admin.events.edit', $empty))
            ->assertDontSee($warning);

        $withRegistrants = $this->makeEvent($admin);
        $this->registerMany($withRegistrants, 4);
        $this->registerMany($withRegistrants, 1, RegistrationStatus::Cancelled);

        $this->actingAs($admin)
            ->get(route('admin.events.edit', $withRegistrants))
            ->assertSee('Ada 4 pendaftar. '.$warning)
            ->assertSee('dusk="event-registrant-warning"', false);
    }

    public function test_other_admin_is_forbidden(): void
    {
        $owner = User::factory()->admin()->create();
        $otherAdmin = User::factory()->admin()->create();
        $event = $this->makeEvent($owner);

        $this->actingAs($otherAdmin)->get(route('admin.events.edit', $event))->assertForbidden();
        $this->actingAs($otherAdmin)
            ->put(route('admin.events.update', $event), $this->payload($event, ['title' => 'Dibajak']))
            ->assertForbidden();

        $this->assertSame('Webinar Lama', $event->fresh()->title);
    }

    public function test_super_admin_cannot_update_event(): void
    {
        $owner = User::factory()->admin()->create();
        $superAdmin = User::factory()->superAdmin()->create();
        $event = $this->makeEvent($owner);

        $this->actingAs($superAdmin)->get(route('admin.events.show', $event))->assertOk();
        $this->actingAs($superAdmin)->get(route('admin.events.edit', $event))->assertForbidden();
        $this->actingAs($superAdmin)
            ->put(route('admin.events.update', $event), $this->payload($event, ['title' => 'Diubah Super Admin']))
            ->assertForbidden();

        $event->refresh();
        $this->assertNotSame('Diubah Super Admin', $event->title);
        $this->assertSame($owner->id, $event->admin_id);
    }

    public function test_regular_user_forbidden_and_guest_redirected(): void
    {
        $event = $this->makeEvent(User::factory()->admin()->create());
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('admin.events.edit', $event))->assertForbidden();
        $this->actingAs($user)->put(route('admin.events.update', $event), $this->payload($event))->assertForbidden();

        auth()->logout();

        $this->get(route('admin.events.edit', $event))->assertRedirect('/login');
        $this->put(route('admin.events.update', $event), $this->payload($event))->assertRedirect('/login');
    }
}
