<?php

namespace Tests\Feature\Admin;

use App\Enums\EventCategory;
use App\Enums\EventPlatform;
use App\Enums\EventStatus;
use App\Models\CareerEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * PBI-18 Tambah Webinar (/admin/events/create).
 */
class EventCreateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        // Waktu tetap (WIB) agar validasi "di masa depan" deterministik.
        $this->travelTo(Carbon::parse('2026-12-11 10:00:00', 'Asia/Jakarta'));
    }

    /**
     * @return array<string, mixed>
     */
    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Webinar Persiapan Wawancara',
            'description' => 'Tips menghadapi wawancara kerja pertama.',
            'category' => EventCategory::Softskill->value,
            'start_at' => '2026-12-20T09:00',
            'end_at' => '2026-12-20T11:30',
            'registration_closes_at' => '2026-12-19T21:00',
            'platform' => EventPlatform::Zoom->value,
            'meeting_url' => 'https://zoom.us/j/1234567890',
            'capacity' => '',
            'status' => EventStatus::Published->value,
        ], $overrides);
    }

    public function test_app_uses_jakarta_timezone(): void
    {
        $this->assertSame('Asia/Jakarta', config('app.timezone'));
    }

    public function test_admin_can_open_create_form(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('admin.events.create'))
            ->assertOk()
            ->assertSee('Tambah Kegiatan')
            ->assertSee('type="datetime-local"', false)
            ->assertSee('Aktifkan Waiting Room dan passcode (Zoom) atau matikan akses cepat (Google Meet). Link hanya untuk peserta terdaftar.')
            ->assertDontSee('checkin_code');
    }

    public function test_admin_can_create_event_with_uploaded_thumbnail_and_without_capacity(): void
    {
        Storage::fake('public');

        $admin = User::factory()->admin()->create();
        $pngBytes = (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

        $this->actingAs($admin)
            ->post(route('admin.events.store'), $this->validPayload([
                'thumbnail' => UploadedFile::fake()->createWithContent('sampul.png', $pngBytes),
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.events.index'))
            ->assertSessionHas('success', 'Kegiatan berhasil ditambahkan.');

        $event = CareerEvent::sole();

        $this->assertSame($admin->id, $event->admin_id);
        $this->assertNull($event->capacity);
        $this->assertSame(EventStatus::Published, $event->status);
        $this->assertSame(EventCategory::Softskill, $event->category);
        $this->assertStringStartsWith('events/', $event->thumbnail_url);
        Storage::disk('public')->assertExists($event->thumbnail_url);
        $this->assertSame(Storage::disk('public')->url($event->thumbnail_url), $event->thumbnailSrc());
    }

    public function test_admin_can_create_event_with_thumbnail_url_and_capacity(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('admin.events.store'), $this->validPayload([
                'thumbnail_url' => 'https://example.com/sampul.jpg',
                'capacity' => '50',
                'status' => EventStatus::Draft->value,
                'registration_closes_at' => '',
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.events.index'));

        $event = CareerEvent::sole();

        $this->assertSame(50, $event->capacity);
        $this->assertSame(EventStatus::Draft, $event->status);
        $this->assertNull($event->registration_closes_at);
        $this->assertSame('https://example.com/sampul.jpg', $event->thumbnailSrc());
    }

    public function test_stored_time_matches_typed_time(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('admin.events.store'), $this->validPayload())
            ->assertSessionHasNoErrors();

        $raw = DB::table('career_events')->first();
        $this->assertSame('2026-12-20 09:00:00', $raw->start_at);
        $this->assertSame('2026-12-20 11:30:00', $raw->end_at);
        $this->assertSame('2026-12-19 21:00:00', $raw->registration_closes_at);

        $event = CareerEvent::sole();
        $this->assertSame('2026-12-20T09:00', $event->start_at->format('Y-m-d\TH:i'));
        $this->assertSame('Asia/Jakarta', $event->start_at->timezoneName);
    }

    public function test_start_within_wib_today_but_already_past_is_rejected(): void
    {
        $admin = User::factory()->admin()->create();

        // 08:00 WIB hari ini sudah lewat (sekarang 10:00 WIB); di UTC jam 08:00 masih "masa depan".
        $this->actingAs($admin)
            ->post(route('admin.events.store'), $this->validPayload([
                'start_at' => '2026-12-11T08:00',
                'end_at' => '2026-12-11T09:00',
                'registration_closes_at' => '',
            ]))
            ->assertSessionHasErrors(['start_at' => 'Waktu mulai harus di masa depan.']);

        $this->assertDatabaseCount('career_events', 0);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
     */
    public static function invalidPayloads(): array
    {
        return [
            'selesai sebelum mulai' => [['end_at' => '2026-12-20T08:00'], 'end_at', 'Waktu selesai harus setelah waktu mulai.'],
            'mulai di masa lalu' => [['start_at' => '2026-12-01T09:00', 'end_at' => '2026-12-01T10:00', 'registration_closes_at' => ''], 'start_at', 'Waktu mulai harus di masa depan.'],
            'batas pendaftaran setelah mulai' => [['registration_closes_at' => '2026-12-20T09:30'], 'registration_closes_at', 'Batas pendaftaran tidak boleh melewati waktu mulai.'],
            'link bukan url' => [['meeting_url' => 'bukan-link'], 'meeting_url', 'Link meeting harus berupa URL yang valid (http/https).'],
            'link bukan http/https' => [['meeting_url' => 'ftp://zoom.us/j/123'], 'meeting_url', 'Link meeting harus berupa URL yang valid (http/https).'],
            'link kosong' => [['meeting_url' => ''], 'meeting_url', 'Link meeting wajib diisi.'],
            'kuota 0' => [['capacity' => '0'], 'capacity', 'Kuota minimal 1. Kosongkan bila tanpa batas.'],
            'kuota desimal' => [['capacity' => '2.5'], 'capacity', 'Kuota harus berupa bilangan bulat.'],
            'status dibatalkan' => [['status' => EventStatus::Cancelled->value], 'status', 'Status kegiatan baru hanya boleh Draf atau Dipublikasikan.'],
            'kategori tidak valid' => [['category' => 'lainnya'], 'category', 'Kategori tidak valid.'],
            'platform tidak valid' => [['platform' => 'teams'], 'platform', 'Platform tidak valid.'],
            'judul kosong' => [['title' => '   '], 'title', 'Judul kegiatan wajib diisi.'],
            'url sampul bukan http' => [['thumbnail_url' => 'javascript:alert(1)'], 'thumbnail_url', 'URL sampul harus berupa URL yang valid (http/https).'],
        ];
    }

    #[DataProvider('invalidPayloads')]
    public function test_invalid_input_is_rejected(array $overrides, string $field, string $message): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->from(route('admin.events.create'))
            ->post(route('admin.events.store'), $this->validPayload($overrides))
            ->assertRedirect(route('admin.events.create'))
            ->assertSessionHasErrors([$field => $message]);

        $this->assertDatabaseCount('career_events', 0);
    }

    public function test_thumbnail_must_be_allowed_image_under_two_megabytes(): void
    {
        Storage::fake('public');

        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('admin.events.store'), $this->validPayload([
                'thumbnail' => UploadedFile::fake()->create('sampul.pdf', 100, 'application/pdf'),
            ]))
            ->assertSessionHasErrors('thumbnail');

        $this->actingAs($admin)
            ->post(route('admin.events.store'), $this->validPayload([
                'thumbnail' => UploadedFile::fake()->image('besar.jpg')->size(3000),
            ]))
            ->assertSessionHasErrors(['thumbnail' => 'Ukuran gambar sampul maksimal 2 MB.']);

        $this->assertDatabaseCount('career_events', 0);
    }

    public function test_admin_id_cannot_be_forged_from_input(): void
    {
        $admin = User::factory()->admin()->create();
        $otherAdmin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('admin.events.store'), $this->validPayload(['admin_id' => $otherAdmin->id]))
            ->assertSessionHasNoErrors();

        $this->assertSame($admin->id, CareerEvent::sole()->admin_id);
    }

    public function test_super_admin_cannot_create_event(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();

        $this->actingAs($superAdmin)->get(route('admin.events.create'))->assertForbidden();
        $this->actingAs($superAdmin)
            ->post(route('admin.events.store'), $this->validPayload())
            ->assertForbidden();

        $this->assertDatabaseCount('career_events', 0);
    }

    public function test_regular_user_is_forbidden(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('admin.events.create'))->assertForbidden();
        $this->actingAs($user)->post(route('admin.events.store'), $this->validPayload())->assertForbidden();

        $this->assertDatabaseCount('career_events', 0);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('admin.events.create'))->assertRedirect('/login');
        $this->post(route('admin.events.store'), $this->validPayload())->assertRedirect('/login');

        $this->assertDatabaseCount('career_events', 0);
    }

    public function test_policy_limits_admin_to_own_events(): void
    {
        $admin = User::factory()->admin()->create();
        $otherAdmin = User::factory()->admin()->create();
        $superAdmin = User::factory()->superAdmin()->create();
        $user = User::factory()->create();

        $own = CareerEvent::factory()->for($admin, 'admin')->create();
        $other = CareerEvent::factory()->for($otherAdmin, 'admin')->create();

        $this->assertTrue($admin->can('viewAny', CareerEvent::class));
        $this->assertTrue($admin->can('create', CareerEvent::class));
        foreach (['view', 'update', 'delete'] as $ability) {
            $this->assertTrue($admin->can($ability, $own));
            $this->assertFalse($admin->can($ability, $other));
            $this->assertFalse($user->can($ability, $own));
        }
        // Super Admin hanya dapat melihat (view-only).
        $this->assertTrue($superAdmin->can('viewAny', CareerEvent::class));
        $this->assertTrue($superAdmin->can('view', $other));
        $this->assertFalse($superAdmin->can('create', CareerEvent::class));
        $this->assertFalse($superAdmin->can('update', $other));
        $this->assertFalse($superAdmin->can('delete', $other));
        $this->assertFalse($user->can('viewAny', CareerEvent::class));
        $this->assertFalse($user->can('create', CareerEvent::class));
    }
}
