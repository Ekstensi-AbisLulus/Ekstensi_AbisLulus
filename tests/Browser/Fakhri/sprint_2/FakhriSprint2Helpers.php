<?php

namespace Tests\Browser\Fakhri\sprint_2;

use App\Enums\OrganizationType;
use App\Models\LearningMaterial;
use App\Models\LearningReview;
use App\Models\Testimonial;
use App\Models\User;
use App\Models\UserProfile;
use Facebook\WebDriver\WebDriverBy;
use Illuminate\Support\Facades\Storage;
use Laravel\Dusk\Browser;

/**
 * Helper khusus test Dusk Sprint 2 milik Fakhri (kuis, kursus, komunitas, riwayat).
 * Tidak dipakai anggota lain; helper bersama ada di tests/Browser/Concerns.
 *
 * Dipakai bersama CreatesTestUsers (makeUser/makeAdmin) dan BuildsSprint2Data.
 */
trait FakhriSprint2Helpers
{
    /** @var list<string> */
    private array $courseFilesBefore = [];

    protected function setUpFakhriSprint2Helpers(): void
    {
        $this->courseFilesBefore = Storage::disk('public')->files('courses');
    }

    /**
     * Thumbnail kursus yang diunggah lewat browser disimpan server Dusk ke disk "public" asli.
     * Hapus file baru setelah test (database sudah di-rollback oleh DatabaseMigrations).
     */
    protected function tearDownFakhriSprint2Helpers(): void
    {
        $created = array_diff(Storage::disk('public')->files('courses'), $this->courseFilesBefore);

        if ($created !== []) {
            Storage::disk('public')->delete(array_values($created));
        }
    }

    /**
     * Pengguna role user yang sudah pernah mengisi testimoni, sehingga pop-up testimoni otomatis
     * (dusk.md §9) tidak muncul dan menutupi tombol saat test bukan tentang testimoni.
     */
    protected function makeLearner(array $attributes = [], ?array $profile = []): User
    {
        $user = $this->makeUser($attributes, $profile);

        Testimonial::factory()->create([
            'user_id' => $user->id,
            'is_visible' => false,
        ]);

        return $user;
    }

    /**
     * Rating materi oleh pengguna, agar kunci rating wajib (dusk.md §9) tidak aktif
     * saat pengguna membuka halaman hasil kuis dengan nilai >= skor minimum.
     */
    protected function rateMaterial(User $user, LearningMaterial $material): LearningReview
    {
        return LearningReview::factory()->create([
            'user_id' => $user->id,
            'material_id' => $material->id,
            'rating' => 5,
        ]);
    }

    /**
     * Materi published tanpa kursus milik admin tertentu.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function makeMaterial(User $admin, string $title, array $attributes = []): LearningMaterial
    {
        return LearningMaterial::factory()->create([
            'admin_id' => $admin->id,
            'title' => $title,
        ] + $attributes);
    }

    /**
     * Admin dengan profil Organisasi/Komunitas lengkap.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $profile
     */
    protected function makeOrganizationAdmin(
        array $attributes = [],
        array $profile = [],
        OrganizationType $type = OrganizationType::Community,
        bool $active = true,
    ): User {
        $factory = User::factory()->admin();

        if (! $active) {
            $factory = $factory->inactive();
        }

        return $factory
            ->has(UserProfile::factory()->organization($type)->state($profile), 'profile')
            ->create($attributes)
            ->load('profile');
    }

    /**
     * Satu soal untuk payload form kuis (questions[i][...]).
     *
     * @param  list<string>  $options
     * @return array<string, mixed>
     */
    protected function questionPayload(string $text, array $options, int|string|null $correct = 0, ?int $id = null): array
    {
        $question = [
            'text' => $text,
            'options' => array_map(fn (string $option) => ['text' => $option], $options),
            'correct' => $correct,
        ];

        if ($id !== null) {
            $question = ['id' => $id] + $question;
        }

        return $question;
    }

    /**
     * Payload lengkap POST/PUT kuis untuk submitHiddenForm().
     *
     * @param  list<array<string, mixed>>  $questions
     * @return array<string, mixed>
     */
    protected function quizPayload(int|string|null $materialId, string $title, array $questions, ?string $description = null): array
    {
        return [
            'material_id' => $materialId,
            'title' => $title,
            'description' => $description,
            'questions' => $questions,
        ];
    }

    /**
     * Gulir elemen ke tengah layar lalu klik. Mencegah klik tertutup topbar/navbar yang sticky.
     */
    protected function clickCentered(Browser $browser, string $selector): void
    {
        $css = json_encode($browser->resolver->format($selector), JSON_THROW_ON_ERROR);

        $browser->script("document.querySelector({$css})?.scrollIntoView({block: 'center'});");
        $browser->pause(100)->click($selector);
    }

    /**
     * Isi soal ke-$i (indeks 0) pada form kuis: teks, jumlah opsi (klik Tambah/Hapus Opsi), teks opsi, dan kunci.
     *
     * @param  list<string>  $options
     */
    protected function fillQuestion(Browser $browser, int $i, string $text, array $options, int $correct): void
    {
        $browser->type("@question-{$i}-text", $text);

        $count = count($browser->elements("[dusk=\"question-{$i}\"] [data-option]"));

        while ($count < count($options)) {
            $this->clickCentered($browser, "@add-option-{$i}");
            $count++;
        }

        while ($count > count($options)) {
            $this->clickCentered($browser, "[dusk=\"question-{$i}\"] [data-option]:last-child [data-action=\"remove-option\"]");
            $count--;
        }

        foreach (array_values($options) as $j => $option) {
            $browser->type("@question-{$i}-option-{$j}", $option);
        }

        $this->clickCentered($browser, "@question-{$i}-correct-{$correct}");
    }

    /**
     * Tunggu modal Bootstrap selesai fade-in (opacity 1) agar klik tombolnya tidak diabaikan.
     */
    protected function waitForModalShown(Browser $browser, string $duskName): void
    {
        $css = json_encode("[dusk=\"{$duskName}\"]", JSON_THROW_ON_ERROR);

        $browser->waitFor("@{$duskName}")
            ->waitUntil("(() => { const m = document.querySelector({$css}); return !!m && m.classList.contains('show') && getComputedStyle(m).opacity === '1'; })()", 5)
            ->pause(150);
    }

    /**
     * Tunggu modal Bootstrap tertutup penuh.
     */
    protected function waitForModalHidden(Browser $browser, string $duskName): void
    {
        $css = json_encode("[dusk=\"{$duskName}\"]", JSON_THROW_ON_ERROR);

        $browser->waitUntil("(() => { const m = document.querySelector({$css}); return !m || getComputedStyle(m).display === 'none'; })()", 5);
    }

    /**
     * Klik elemen pertama yang TERLIHAT untuk selector CSS lalu tunggu halaman dimuat ulang.
     * Paginasi Bootstrap Laravel merender dua versi (mobile tersembunyi & desktop), sehingga
     * selector biasa bisa mengenai tautan yang tersembunyi.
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

    /**
     * Klik tombol submit kuis pengguna lalu terima dialog konfirmasi "Masih ada N soal belum dijawab ...".
     */
    protected function submitQuizWithUnanswered(Browser $browser, int $unanswered): void
    {
        $this->clickCentered($browser, '@quiz-submit');

        $browser->waitForDialog()
            ->assertDialogOpened("Masih ada {$unanswered} soal belum dijawab dan akan dihitung salah. Kirim sekarang?")
            ->acceptDialog();
    }

    /**
     * Jumlah elemen yang cocok dengan selector CSS.
     */
    protected function countElements(Browser $browser, string $css): int
    {
        return count($browser->driver->findElements(WebDriverBy::cssSelector($css)));
    }

    /**
     * Jumlah tautan yang href-nya berakhiran $suffix (mis. "/kuis/5"), untuk memastikan tidak ada tautan rusak.
     */
    protected function countLinksEndingWith(Browser $browser, string $suffix): int
    {
        $suffix = json_encode($suffix, JSON_THROW_ON_ERROR);

        return (int) $browser->script(
            "return Array.from(document.querySelectorAll('a[href]')).filter(a => new URL(a.href).pathname === {$suffix}).length;"
        )[0];
    }
}
