<?php

namespace Tests\Browser\Oktavia\sprint_2;

use App\Enums\OrganizationType;
use App\Models\CareerEvent;
use App\Models\Course;
use App\Models\LearningMaterial;
use App\Models\Quiz;
use App\Models\Testimonial;
use App\Models\User;
use App\Models\UserProfile;
use Facebook\WebDriver\WebDriverBy;
use Illuminate\Support\Facades\Storage;
use Laravel\Dusk\Browser;

/**
 * Helper khusus test Dusk Sprint 2 milik Oktavia (akun admin & dashboard).
 * Tidak dipakai anggota lain; helper bersama ada di tests/Browser/Concerns.
 *
 * Dipakai bersama CreatesTestUsers (makeUser/makeAdmin/makeSuperAdmin, password "password").
 */
trait OktaviaSprint2Helpers
{
    /** @var list<string> */
    private array $avatarFilesBefore = [];

    protected function setUpOktaviaSprint2Helpers(): void
    {
        $this->avatarFilesBefore = Storage::disk('public')->files('avatars');
    }

    /**
     * File avatar yang dibuat test disimpan ke disk "public" asli. Hapus file baru setelah test.
     */
    protected function tearDownOktaviaSprint2Helpers(): void
    {
        $created = array_diff(Storage::disk('public')->files('avatars'), $this->avatarFilesBefore);

        if ($created !== []) {
            Storage::disk('public')->delete(array_values($created));
        }
    }

    /**
     * Login lewat form /login (bukan loginAs) agar alur login dan baris sesi database benar-benar terbentuk.
     * Sesi lama di browser ini dikeluarkan lebih dulu.
     */
    protected function loginViaForm(Browser $browser, string $email, string $password = 'password'): Browser
    {
        $browser->logout()
            ->visit('/login')
            ->waitFor('input[name="email"]')
            ->clear('email')
            ->type('email', $email)
            ->type('password', $password)
            ->clickAndWaitForReload('form[action$="/login"] button[type="submit"]');

        return $browser;
    }

    /**
     * Pengguna role user yang sudah pernah mengisi testimoni, sehingga pop-up testimoni otomatis
     * (dusk.md §9) tidak muncul saat pengguna punya >= 3 aktivitas.
     */
    protected function makeLearner(array $attributes = [], ?array $profile = []): User
    {
        $user = $this->makeUser($attributes, $profile);
        Testimonial::factory()->create(['user_id' => $user->id, 'is_visible' => false]);

        return $user;
    }

    protected function makeOrganizationAdmin(array $attributes = [], array $profile = [], OrganizationType $type = OrganizationType::Community): User
    {
        return User::factory()->admin()
            ->has(UserProfile::factory()->organization($type)->state($profile), 'profile')
            ->create($attributes);
    }

    // ---- Konten milik admin tertentu (tanpa gambar eksternal, tanpa membuat admin tambahan) ----

    protected function courseFor(User $admin, array $attributes = []): Course
    {
        return Course::factory()->create($attributes + ['admin_id' => $admin->id, 'thumbnail_url' => null]);
    }

    protected function materialFor(User $admin, array $attributes = []): LearningMaterial
    {
        return LearningMaterial::factory()->create($attributes + ['admin_id' => $admin->id, 'thumbnail_url' => null]);
    }

    protected function quizFor(User $admin, LearningMaterial $material, array $attributes = []): Quiz
    {
        return Quiz::factory()->create($attributes + ['material_id' => $material->id, 'created_by' => $admin->id]);
    }

    protected function eventFor(User $admin, array $attributes = [], int $startsInMinutes = 1440, int $durationMinutes = 120): CareerEvent
    {
        return $this->makeEvent($attributes + ['thumbnail_url' => null], $startsInMinutes, $durationMinutes, $admin);
    }

    // ---- Interaksi browser ----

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

    protected function visibleHref(Browser $browser, string $css): string
    {
        $selector = json_encode($css, JSON_THROW_ON_ERROR);

        return (string) $browser->script(
            "const el = Array.from(document.querySelectorAll({$selector})).find(e => e.offsetParent !== null); return el ? el.href : '';"
        )[0];
    }

    protected function countElements(Browser $browser, string $css): int
    {
        return count($browser->driver->findElements(WebDriverBy::cssSelector($css)));
    }

    /**
     * ID admin sesuai urutan baris tabel daftar akun admin.
     *
     * @return list<int>
     */
    protected function adminRowIds(Browser $browser): array
    {
        $ids = $browser->script(
            "return Array.from(document.querySelectorAll('[dusk^=\"admin-row-\"]')).map(r => parseInt(r.getAttribute('dusk').replace('admin-row-', ''), 10));"
        )[0];

        return array_map('intval', $ids ?? []);
    }

    /**
     * HTML lengkap halaman (aturan 17: cek kebocoran data sensitif, mis. password).
     */
    protected function pageHtml(Browser $browser): string
    {
        return (string) $browser->script('return document.documentElement.outerHTML;')[0];
    }

    /**
     * Hapus batas maxlength / ubah tipe input agar nilai di luar batas (BVA invalid) bisa dikirim lewat form asli.
     */
    protected function relaxInput(Browser $browser, string $duskName, ?string $type = null): void
    {
        $css = json_encode("[dusk=\"{$duskName}\"]", JSON_THROW_ON_ERROR);
        $setType = $type ? "el.type = '{$type}';" : '';
        $browser->script("(() => { const el = document.querySelector({$css}); el.removeAttribute('maxlength'); el.removeAttribute('minlength'); {$setType} })();");
    }

    /**
     * Isi form tambah/ubah akun admin. Kunci yang tidak diberikan dibiarkan apa adanya.
     *
     * @param  array{name?: string, email?: string, password?: string, password_confirmation?: string}  $data
     */
    protected function fillAdminForm(Browser $browser, array $data): void
    {
        $fields = [
            'name' => 'name-input',
            'email' => 'email-input',
            'password' => 'password-input',
            'password_confirmation' => 'password-confirmation-input',
        ];

        foreach ($fields as $key => $dusk) {
            if (array_key_exists($key, $data)) {
                $browser->clear("@{$dusk}");

                if ($data[$key] !== '') {
                    $browser->type("@{$dusk}", $data[$key]);
                }
            }
        }
    }

    protected function submitAdminForm(Browser $browser): void
    {
        $this->clickCentered($browser, '@submit-button');
        $browser->waitUntil("document.readyState === 'complete'", 10)->pause(200);
    }

    /**
     * Payload PUT akun admin dari data tersimpan.
     *
     * @return array<string, string>
     */
    protected function adminUpdatePayload(User $admin, array $overrides = []): array
    {
        return $overrides + [
            'name' => $admin->name,
            'email' => $admin->email,
            'status' => $admin->status->value,
            'password' => '',
            'password_confirmation' => '',
        ];
    }

    protected function assertForbiddenPage(Browser $browser): void
    {
        $browser->assertSee('403');
    }

    protected function assertNotFoundPage(Browser $browser): void
    {
        $browser->assertSee('404');
    }
}
