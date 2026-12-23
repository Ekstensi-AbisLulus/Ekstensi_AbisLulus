<?php

namespace Tests\Browser\Fulca\sprint_2;

use App\Enums\EventCategory;
use App\Enums\EventPlatform;
use App\Enums\EventStatus;
use App\Enums\OrganizationType;
use App\Models\CareerEvent;
use App\Models\Testimonial;
use App\Models\User;
use App\Models\UserProfile;
use Carbon\CarbonInterface;
use Facebook\WebDriver\WebDriverBy;
use Illuminate\Support\Facades\Storage;
use Laravel\Dusk\Browser;

/**
 * Helper khusus test Dusk Sprint 2 milik Fulca (kegiatan karir webinar: admin, publik, pendaftaran).
 * Tidak dipakai anggota lain; helper bersama ada di tests/Browser/Concerns.
 *
 * Dipakai bersama CreatesTestUsers (makeUser/makeAdmin) dan BuildsSprint2Data (makeEvent/registerUser).
 */
trait FulcaSprint2Helpers
{
    /** @var list<string> */
    private array $eventFilesBefore = [];

    protected function setUpFulcaSprint2Helpers(): void
    {
        $this->eventFilesBefore = Storage::disk('public')->files('events');
    }

    /**
     * Sampul yang diunggah lewat browser/test disimpan ke disk "public" asli. Hapus file baru setelah test.
     */
    protected function tearDownFulcaSprint2Helpers(): void
    {
        $created = array_diff(Storage::disk('public')->files('events'), $this->eventFilesBefore);

        if ($created !== []) {
            Storage::disk('public')->delete(array_values($created));
        }
    }

    /**
     * Pengguna role user yang sudah pernah mengisi testimoni, sehingga pop-up testimoni otomatis
     * (dusk.md §9) tidak muncul saat pengguna punya >= 3 aktivitas kegiatan.
     */
    protected function makeLearner(array $attributes = [], ?array $profile = []): User
    {
        $user = $this->makeUser($attributes, $profile);

        Testimonial::factory()->create(['user_id' => $user->id, 'is_visible' => false]);

        return $user;
    }

    /**
     * Admin dengan profil Organisasi/Komunitas.
     */
    protected function makeOrganizationAdmin(array $attributes = [], array $profile = [], OrganizationType $type = OrganizationType::Community): User
    {
        return User::factory()->admin()
            ->has(UserProfile::factory()->organization($type)->state($profile), 'profile')
            ->create($attributes);
    }

    /**
     * Kegiatan relatif terhadap now() (makeEvent) tanpa sampul eksternal agar halaman tidak
     * menunggu gambar dari internet.
     */
    protected function event(array $attributes = [], int $startsInMinutes = 1440, int $durationMinutes = 120, ?User $admin = null): CareerEvent
    {
        return $this->makeEvent($attributes + ['thumbnail_url' => null], $startsInMinutes, $durationMinutes, $admin);
    }

    /**
     * URL meeting yang mengarah ke halaman lokal aplikasi, sehingga pengalihan /gabung bisa
     * dibuktikan lewat URL tujuan tanpa bergantung pada situs Zoom/Meet.
     */
    protected function localMeetingUrl(string $tag): string
    {
        return rtrim($this->baseUrl(), '/').'/tentang?sesi='.$tag;
    }

    protected function dt(?CarbonInterface $time): string
    {
        return $time?->format('Y-m-d\TH:i') ?? '';
    }

    /**
     * Isi input datetime-local (format Y-m-d\TH:i) lewat script; mengetik ke input ini di Chrome tidak stabil.
     */
    protected function setDateTime(Browser $browser, string $duskName, ?CarbonInterface $time): void
    {
        $css = json_encode("[dusk=\"{$duskName}\"]", JSON_THROW_ON_ERROR);
        $value = json_encode($this->dt($time), JSON_THROW_ON_ERROR);

        $browser->script("(() => { const el = document.querySelector({$css}); el.value = {$value};"
            ." el.dispatchEvent(new Event('input', {bubbles: true})); el.dispatchEvent(new Event('change', {bubbles: true})); })();");
    }

    /**
     * Isi form tambah/ubah kegiatan. Kunci yang tidak diberikan dibiarkan apa adanya.
     *
     * @param  array<string, mixed>  $data  title, description, category, platform, meeting_url, capacity, status,
     *                                      thumbnail_url, start_at, end_at, registration_closes_at (Carbon|null)
     */
    protected function fillEventForm(Browser $browser, array $data): void
    {
        $text = [
            'title' => 'event-title-input',
            'description' => 'event-description-input',
            'meeting_url' => 'event-meeting-url-input',
            'capacity' => 'event-capacity-input',
            'thumbnail_url' => 'event-thumbnail-url-input',
        ];
        foreach ($text as $key => $dusk) {
            if (array_key_exists($key, $data)) {
                $browser->clear("@{$dusk}");
                if ((string) $data[$key] !== '') {
                    $browser->type("@{$dusk}", (string) $data[$key]);
                }
            }
        }

        $selects = ['category' => 'event-category-select', 'platform' => 'event-platform-select', 'status' => 'event-status-select'];
        foreach ($selects as $key => $dusk) {
            if (array_key_exists($key, $data)) {
                $browser->select("@{$dusk}", $data[$key]);
            }
        }

        $dates = ['start_at' => 'event-start-input', 'end_at' => 'event-end-input', 'registration_closes_at' => 'event-registration-closes-input'];
        foreach ($dates as $key => $dusk) {
            if (array_key_exists($key, $data)) {
                $this->setDateTime($browser, $dusk, $data[$key]);
            }
        }
    }

    /**
     * Payload valid untuk POST/PUT kegiatan lewat submitHiddenForm(). Nilai waktu boleh Carbon.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function eventPayload(array $overrides = []): array
    {
        $start = now()->addDays(2)->setTime(9, 0);

        $payload = $overrides + [
            'title' => 'Webinar Karier Digital',
            'description' => 'Belajar strategi karier digital untuk lulusan baru.',
            'category' => EventCategory::Hardskill->value,
            'thumbnail_url' => '',
            'start_at' => $start,
            'end_at' => $start->copy()->addHours(2),
            'registration_closes_at' => '',
            'platform' => EventPlatform::Zoom->value,
            'meeting_url' => 'https://zoom.us/j/123456',
            'capacity' => '',
            'status' => EventStatus::Published->value,
        ];

        return array_map(fn ($value) => $value instanceof CarbonInterface ? $this->dt($value) : $value, $payload);
    }

    /**
     * Payload PUT dari data kegiatan tersimpan (semua field terisi seperti form edit).
     *
     * @return array<string, mixed>
     */
    protected function eventPayloadFrom(CareerEvent $event, array $overrides = []): array
    {
        return $this->eventPayload($overrides + [
            'title' => $event->title,
            'description' => $event->description,
            'category' => $event->category->value,
            'thumbnail_url' => '',
            'start_at' => $event->start_at,
            'end_at' => $event->end_at,
            'registration_closes_at' => $event->registration_closes_at ?? '',
            'platform' => $event->platform->value,
            'meeting_url' => $event->meeting_url,
            'capacity' => $event->capacity ?? '',
            'status' => $event->status->value,
        ]);
    }

    protected function clickCentered(Browser $browser, string $selector): void
    {
        $css = json_encode($browser->resolver->format($selector), JSON_THROW_ON_ERROR);

        $browser->script("document.querySelector({$css})?.scrollIntoView({block: 'center'});");
        $browser->pause(100)->click($selector);
    }

    protected function waitForModalShown(Browser $browser, string $duskName): void
    {
        $css = json_encode("[dusk=\"{$duskName}\"]", JSON_THROW_ON_ERROR);

        $browser->waitFor("@{$duskName}")
            ->waitUntil("(() => { const m = document.querySelector({$css}); return !!m && m.classList.contains('show') && getComputedStyle(m).opacity === '1'; })()", 5)
            ->pause(150);
    }

    protected function waitForModalHidden(Browser $browser, string $duskName): void
    {
        $css = json_encode("[dusk=\"{$duskName}\"]", JSON_THROW_ON_ERROR);

        $browser->waitUntil("(() => { const m = document.querySelector({$css}); return !m || getComputedStyle(m).display === 'none'; })()", 5);
    }

    /**
     * Klik elemen pertama yang terlihat (paginator Laravel merender versi mobile yang tersembunyi).
     */
    protected function clickVisibleAndWaitForReload(Browser $browser, string $css): void
    {
        $selector = json_encode($css, JSON_THROW_ON_ERROR);

        $marked = $browser->script(<<<JS
            const el = Array.from(document.querySelectorAll({$selector})).find(e => e.offsetParent !== null);
            if (el) { el.setAttribute('data-dusk-visible-target', '1'); el.scrollIntoView({block: 'center'}); }
            return !!el;
        JS)[0];

        $this->assertTrue((bool) $marked, "Tidak ada elemen terlihat untuk selector {$css}.");
        $browser->pause(100)->clickAndWaitForReload('[data-dusk-visible-target="1"]');
    }

    protected function countElements(Browser $browser, string $css): int
    {
        return count($browser->driver->findElements(WebDriverBy::cssSelector($css)));
    }

    /**
     * HTML lengkap halaman (aturan 17: cek kebocoran data sensitif, mis. meeting_url).
     */
    protected function pageHtml(Browser $browser): string
    {
        return (string) $browser->script('return document.documentElement.outerHTML;')[0];
    }

    /**
     * Href tautan visible pertama yang cocok (untuk paginasi yang menyimpan query string).
     */
    protected function visibleHref(Browser $browser, string $css): string
    {
        $selector = json_encode($css, JSON_THROW_ON_ERROR);

        return (string) $browser->script(
            "const el = Array.from(document.querySelectorAll({$selector})).find(e => e.offsetParent !== null); return el ? el.href : '';"
        )[0];
    }
}
