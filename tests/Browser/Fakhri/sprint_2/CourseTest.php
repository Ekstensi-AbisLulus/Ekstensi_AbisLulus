<?php

namespace Tests\Browser\Fakhri\sprint_2;

use App\Models\Course;
use App\Models\LearningMaterial;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Storage;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Concerns\BuildsSprint2Data;
use Tests\Browser\Concerns\CreatesTestUsers;
use Tests\Browser\Concerns\MakesUploadFiles;
use Tests\Browser\Concerns\SendsRawRequests;
use Tests\DuskTestCase;

/**
 * PBI-33–36 — Kursus (L1) & halaman Tentang Kami (P0) (TC.Course.001–008).
 */
#[Group('fakhri')]
#[Group('sprint2')]
class CourseTest extends DuskTestCase
{
    use BuildsSprint2Data, CreatesTestUsers, DatabaseMigrations, FakhriSprint2Helpers, MakesUploadFiles, SendsRawRequests;

    private const VIDEO_URL = 'https://www.youtube.com/watch?v=dQw4w9WgXcQ';

    /**
     * Case ID  : TC.Course.001
     * Test Case: Buat kursus, daftar terisolasi, ubah judul (slug stabil), dan hapus kursus kosong di panel Admin.
     * Expected : Kursus tersimpan dengan slug 'persiapan-cv-ats', thumbnail di storage public/courses, flash
     *            'Kursus berhasil ditambahkan.'; Admin hanya melihat miliknya, Super Admin melihat semua; setelah
     *            judul diubah slug tetap ('Kursus berhasil diperbarui.'); hapus lewat modal → soft delete
     *            ('Kursus berhasil dihapus.').
     */
    public function test_tc_course_001_crud_kursus_slug_stabil(): void
    {
        $adminA = $this->makeAdmin(['name' => 'Admin Kursus A']);
        $adminB = $this->makeAdmin(['name' => 'Admin Kursus B']);
        $superAdmin = $this->makeSuperAdmin();
        Course::factory()->create(['admin_id' => $adminB->id, 'title' => 'Kursus Milik Admin B']);

        $this->browse(function (Browser $browser) use ($adminA, $superAdmin) {
            // Langkah 1: buat kursus.
            $browser->loginAs($adminA)
                ->visit('/admin/courses/create')
                ->type('@course-title-input', 'Persiapan CV ATS')
                ->type('@course-description-input', 'Belajar menyusun CV yang lolos Applicant Tracking System.')
                ->attach('@course-thumbnail-input', $this->imageFile('png'))
                ->assertChecked('@course-publish-switch')
                ->shot('Fakhri/sprint_2/TC.Course.001-step1-form');
            $this->clickCentered($browser, '@course-submit');
            $browser->waitForLocation('/admin/courses')
                ->assertSee('Kursus berhasil ditambahkan.')
                ->assertSee('Persiapan CV ATS')
                ->assertDontSee('Kursus Milik Admin B')
                ->shot('Fakhri/sprint_2/TC.Course.001-step1');

            $course = Course::where('slug', 'persiapan-cv-ats')->firstOrFail();
            $this->assertSame($adminA->id, $course->admin_id);
            $this->assertTrue($course->is_published);
            $this->assertStringStartsWith('courses/', (string) $course->thumbnail_url);
            $this->assertTrue(Storage::disk('public')->exists($course->thumbnail_url), 'File thumbnail ada di storage public/courses.');

            $browser->loginAs($superAdmin)
                ->visit('/admin/courses')
                ->assertSee('Persiapan CV ATS')
                ->assertSee('Kursus Milik Admin B')
                ->shot('Fakhri/sprint_2/TC.Course.001-step1-superadmin');

            // Langkah 2: ubah judul → slug tetap.
            $browser->loginAs($adminA)->visit('/admin/courses');
            $this->clickCentered($browser, '@course-edit-'.$course->id);
            $browser->waitForLocation('/admin/courses/'.$course->id.'/edit')
                ->assertInputValue('@course-title-input', 'Persiapan CV ATS')
                ->type('@course-title-input', 'Persiapan CV ATS 2026');
            $this->clickCentered($browser, '@course-submit');
            $browser->waitForLocation('/admin/courses')
                ->assertSee('Kursus berhasil diperbarui.')
                ->assertSee('Persiapan CV ATS 2026')
                ->shot('Fakhri/sprint_2/TC.Course.001-step2-update');

            $this->assertSame('persiapan-cv-ats', $course->fresh()->slug, 'Slug stabil walau judul berubah.');
            $browser->visit('/e-learning/kursus/persiapan-cv-ats')
                ->assertSeeIn('@course-title', 'Persiapan CV ATS 2026')
                ->shot('Fakhri/sprint_2/TC.Course.001-step2-tautan-publik');

            // Hapus kursus kosong lewat modal konfirmasi.
            $browser->visit('/admin/courses');
            $this->clickCentered($browser, '@course-delete-'.$course->id);
            $this->waitForModalShown($browser, 'deleteCourseModal-'.$course->id);
            $browser->assertSeeIn('@deleteCourseModal-'.$course->id, 'Apakah Anda yakin ingin menghapus kursus "Persiapan CV ATS 2026"?')
                ->click('@deleteCourseModal-'.$course->id.'-confirm')
                ->waitForText('Kursus berhasil dihapus.')
                ->assertDontSee('Persiapan CV ATS 2026')
                ->shot('Fakhri/sprint_2/TC.Course.001-step2-hapus');

            $this->assertSoftDeleted('courses', ['id' => $course->id]);
        });
    }

    /**
     * Case ID  : TC.Course.002
     * Test Case: Integrasi field Kursus, urutan otomatis, dan konversi durasi pada form Materi E-Learning.
     * Expected : Materi tersimpan dengan duration_seconds = 750 dan sort_order otomatis 3 (setelah urutan
     *            terakhir); kolom Kursus tampil di /admin/materials dan filter per kursus akurat.
     */
    public function test_tc_course_002_field_kursus_urutan_durasi_materi(): void
    {
        $admin = $this->makeAdmin();
        $course = $this->makeCourseWithMaterials(2, ['title' => 'Kursus Wawancara Kerja'], $admin);
        $otherCourse = $this->makeCourseWithMaterials(1, ['title' => 'Kursus Lainnya'], $admin);

        $this->browse(function (Browser $browser) use ($admin, $course, $otherCourse) {
            $browser->loginAs($admin)
                ->visit('/admin/materials/create')
                ->type('@title-input', 'Video Ketiga Wawancara')
                ->type('@video-url-input', self::VIDEO_URL)
                ->type('@description-input', 'Simulasi pertanyaan wawancara kerja.')
                ->select('@course-select', (string) $course->id)
                ->clear('@sort-order-input')
                ->type('@duration-input', '12:30')
                ->shot('Fakhri/sprint_2/TC.Course.002-step1-form');
            $this->clickCentered($browser, '@submit-button');
            $browser->waitForLocation('/admin/materials')
                ->assertSee('Materi pembelajaran berhasil ditambahkan.');

            $material = LearningMaterial::where('title', 'Video Ketiga Wawancara')->firstOrFail();
            $this->assertSame(750, $material->duration_seconds);
            $this->assertSame(3, $material->sort_order);
            $this->assertSame($course->id, $material->course_id);

            $browser->assertSeeIn('@material-course-'.$material->id, 'Kursus Wawancara Kerja')
                ->shot('Fakhri/sprint_2/TC.Course.002-step1');

            // Filter per kursus.
            $browser->select('@course-filter', (string) $course->id)
                ->clickAndWaitForReload('@search-submit')
                ->assertQueryStringHas('course', (string) $course->id)
                ->assertVisible('@material-row-'.$material->id)
                ->assertMissing('@material-row-'.$otherCourse->materials->first()->id);
            $this->assertSame(3, $this->countElements($browser, '[dusk^="material-row-"]'));
            $browser->shot('Fakhri/sprint_2/TC.Course.002-step1-filter');
        });
    }

    /**
     * Case ID  : TC.Course.003
     * Test Case: Katalog /e-learning, detail kursus publik, navigasi prev/next, dan progres belajar User.
     * Expected : Katalog menampilkan kursus (jumlah video & nama organisasi pengunggah) dan seksi 'Materi Lainnya';
     *            User baru melihat progres 0%, badge kuis, tombol mulai ke video #1; setelah video #1 selesai → 50%,
     *            tombol ke video #2, dan tombol berikutnya di halaman video #1; setelah semua selesai → 100% & 'Selesai'.
     * Catatan  : Progres video ditandai lewat completeVideo() (tanpa memutar YouTube). Tombol navigasi di UI
     *            bertuliskan "Video berikutnya" (test plan menyebut 'Selanjutnya').
     */
    public function test_tc_course_003_katalog_detail_progres_navigasi(): void
    {
        $organization = $this->makeOrganizationAdmin(['name' => 'Admin Pengunggah'], ['organization_name' => 'Komunitas Karier Bandung']);
        $course = $this->makeCourseWithMaterials(2, ['title' => 'Kursus Siap Kerja Digital'], $organization);
        [$video1, $video2] = $course->materials->sortBy('sort_order')->values()->all();
        $this->makeQuizWithQuestions(2, 2, ['title' => 'Kuis Video Satu'], $video1);
        $standalone = $this->makeMaterial($organization, 'Video Mandiri Tips Wawancara');
        $user = $this->makeLearner();
        $this->rateMaterial($user, $video2);

        $this->browse(function (Browser $browser) use ($user, $course, $video1, $video2, $standalone) {
            // Langkah 1: katalog & pencarian kursus.
            $browser->loginAs($user)
                ->visit('/e-learning')
                ->assertSeeIn('@course-card', 'Kursus Siap Kerja Digital')
                ->assertSeeIn('@course-card [dusk="course-video-count"]', '2 video')
                ->assertSeeIn('@course-card [dusk="course-uploader"]', 'Komunitas Karier Bandung')
                ->assertSeeIn('@standalone-heading', 'Materi Lainnya')
                ->assertPresent('@start-button-'.$standalone->id)
                ->shot('Fakhri/sprint_2/TC.Course.003-step1-katalog');

            $browser->type('@search-input', 'Siap Kerja')
                ->clickAndWaitForReload('@search-submit')
                ->assertSeeIn('@course-card', 'Kursus Siap Kerja Digital');
            $this->clickCentered($browser, '@course-button-'.$course->id);
            $browser->waitForLocation('/e-learning/kursus/'.$course->slug)
                ->assertSeeIn('@course-title', 'Kursus Siap Kerja Digital')
                ->assertSeeIn('@course-percent', '0%')
                ->assertSeeIn('@course-completed-count', '0 dari 2 video selesai ditonton')
                ->assertSeeIn('@course-video-'.$video1->id, 'Kuis')
                ->assertDontSeeIn('@course-video-'.$video2->id, 'Kuis')
                ->assertAttributeContains('@course-progress [dusk="course-continue-button"]', 'href', '/e-learning/'.$video1->id)
                ->shot('Fakhri/sprint_2/TC.Course.003-step1');

            // Langkah 2: video #1 selesai → 50%.
            $this->completeVideo($user, $video1);
            $browser->refresh()
                ->assertSeeIn('@course-percent', '50%')
                ->assertSeeIn('@course-completed-count', '1 dari 2 video selesai ditonton')
                ->assertAttributeContains('@course-progress [dusk="course-continue-button"]', 'href', '/e-learning/'.$video2->id)
                ->assertPresent('@course-video-'.$video1->id.' [dusk="video-state-done"]')
                ->shot('Fakhri/sprint_2/TC.Course.003-step2-50');

            $browser->visit('/e-learning/'.$video1->id)
                ->assertAttributeContains('@next-video', 'href', '/e-learning/'.$video2->id)
                ->assertSeeIn('@next-video', 'Video berikutnya')
                ->assertMissing('@previous-video')
                ->shot('Fakhri/sprint_2/TC.Course.003-step2-navigasi');

            // Semua video selesai → 100% & badge Selesai.
            $this->completeVideo($user, $video2);
            $browser->visit('/e-learning/kursus/'.$course->slug)
                ->assertSeeIn('@course-percent', '100%')
                ->assertSeeIn('@course-done-badge', 'Selesai')
                ->assertSeeIn('@course-completed-count', '2 dari 2 video selesai ditonton')
                ->shot('Fakhri/sprint_2/TC.Course.003-step2-100');
        });
    }

    /**
     * Case ID  : TC.Course.004
     * Test Case: Halaman publik Tentang Kami (/tentang) untuk Guest dan Pengguna login.
     * Expected : Informasi AbisLulus sesuai PRD (gratis, E-Learning & Career Mentoring); User login mendapat CTA
     *            belajar; tidak ada fitur di luar lingkup (Lowongan/Sertifikat) maupun data pribadi (NIM).
     * Catatan  : CTA untuk User login bertuliskan "Jelajahi E-Learning" (ke /e-learning); Guest "Daftar Gratis".
     */
    public function test_tc_course_004_halaman_tentang(): void
    {
        $user = $this->makeLearner();

        $this->browse(function (Browser $browser) use ($user) {
            $browser->visit('/tentang')
                ->assertSeeIn('@about-hero', 'AbisLulus')
                ->assertSee('Career Mentoring')
                ->assertSee('gratis')
                ->assertSeeIn('@about-cta', 'Daftar Gratis')
                ->assertAttributeContains('@about-cta', 'href', '/register')
                ->assertDontSee('Lowongan')
                ->assertDontSee('Sertifikat')
                ->assertDontSee('NIM')
                ->shot('Fakhri/sprint_2/TC.Course.004-step1-guest');

            $browser->loginAs($user)
                ->visit('/tentang')
                ->assertSeeIn('@about-cta', 'Jelajahi E-Learning')
                ->assertAttributeContains('@about-cta', 'href', '/e-learning')
                ->assertDontSee('Lowongan')
                ->assertDontSee('Sertifikat')
                ->shot('Fakhri/sprint_2/TC.Course.004-step1-user');
        });
    }

    /**
     * Case ID  : TC.Course.005
     * Test Case: Validasi form Kursus dan field Kursus/Urutan/Durasi pada Materi E-Learning.
     * Expected : Pesan bahasa Indonesia untuk setiap pelanggaran; tidak ada kursus/materi baru tersimpan.
     * Catatan  : Thumbnail > 2 MB & bukan gambar diunggah lewat browser; judul 201 karakter, URL tidak valid, dan
     *            field materi di luar batas dikirim langsung lewat POST (input memakai maxlength/select).
     */
    public function test_tc_course_005_validasi_kursus_dan_field_materi(): void
    {
        $adminA = $this->makeAdmin();
        $adminB = $this->makeAdmin();
        $ownCourse = Course::factory()->create(['admin_id' => $adminA->id, 'title' => 'Kursus Sah Admin A']);
        $courseB = Course::factory()->create(['admin_id' => $adminB->id, 'title' => 'Kursus Admin B']);
        $deletedCourse = Course::factory()->create(['admin_id' => $adminA->id, 'title' => 'Kursus Terhapus']);
        $deletedCourse->delete();
        $coursesBefore = Course::withTrashed()->count();

        $material = fn (array $override) => $override + [
            'title' => 'Materi Validasi',
            'description' => 'Deskripsi materi validasi.',
            'video_url' => self::VIDEO_URL,
            'is_published' => 1,
            'course_id' => $ownCourse->id,
            'sort_order' => '',
            'duration' => '10:00',
        ];

        $this->browse(function (Browser $browser) use ($adminA, $courseB, $deletedCourse, $material) {
            // Langkah 1a: judul & deskripsi kosong + thumbnail > 2 MB.
            $browser->loginAs($adminA)
                ->visit('/admin/courses/create')
                ->disableHtmlValidation()
                ->attach('@course-thumbnail-input', $this->largeImageFile(3));
            $this->clickCentered($browser, '@course-submit');
            $browser->waitForText('Judul kursus wajib diisi.')
                ->assertSee('Deskripsi kursus wajib diisi.')
                ->assertSee('Ukuran gambar thumbnail maksimal 2 MB.')
                ->shot('Fakhri/sprint_2/TC.Course.005-step1-kosong-besar');

            // Langkah 1b: file bukan gambar.
            $browser->disableHtmlValidation()
                ->type('@course-title-input', 'Kursus File Salah')
                ->type('@course-description-input', 'Deskripsi kursus.')
                ->attach('@course-thumbnail-input', $this->nonImageFile('pdf'));
            $this->clickCentered($browser, '@course-submit');
            $browser->waitForText('File thumbnail harus berupa gambar.')
                ->shot('Fakhri/sprint_2/TC.Course.005-step1-bukan-gambar');

            // Langkah 1c: judul 201 karakter & URL thumbnail tidak valid.
            $this->submitHiddenForm($browser, '/admin/courses', 'POST', [
                'title' => str_repeat('K', 201),
                'description' => 'Deskripsi kursus.',
                'thumbnail_url' => 'bukan-url',
                'is_published' => 1,
            ]);
            $browser->assertPathIs('/admin/courses/create')
                ->assertSee('Judul kursus maksimal 200 karakter.')
                ->assertSee('URL thumbnail harus berupa URL yang valid (http/https).')
                ->shot('Fakhri/sprint_2/TC.Course.005-step1-judul-url');

            // Langkah 2: field Kursus/Urutan/Durasi pada form materi.
            $browser->visit('/admin/materials/create');
            $this->submitHiddenForm($browser, '/admin/materials', 'POST', $material(['course_id' => '', 'sort_order' => '0', 'duration' => '0:00']));
            $browser->assertPathIs('/admin/materials/create')
                ->assertSee('Kursus wajib dipilih.')
                ->assertSee('Urutan minimal 1.')
                ->assertSee('Durasi video minimal 0:01.')
                ->shot('Fakhri/sprint_2/TC.Course.005-step2-kosong-nol');

            $this->submitHiddenForm($browser, '/admin/materials', 'POST', $material(['course_id' => $courseB->id, 'sort_order' => '10000', 'duration' => '12:60']));
            $browser->assertSee('Kursus tidak valid.')
                ->assertSee('Urutan maksimal 9999.')
                ->assertSee('Durasi video harus berformat menit:detik, misalnya 12:30.')
                ->shot('Fakhri/sprint_2/TC.Course.005-step2-admin-lain-batas-atas');

            $this->submitHiddenForm($browser, '/admin/materials', 'POST', $material(['course_id' => $deletedCourse->id]));
            $browser->assertSee('Kursus tidak valid.')
                ->shot('Fakhri/sprint_2/TC.Course.005-step2-kursus-terhapus');
        });

        $this->assertSame($coursesBefore, Course::withTrashed()->count(), 'Tidak ada kursus baru.');
        $this->assertDatabaseCount('learning_materials', 0);
    }

    /**
     * Case ID  : TC.Course.006
     * Test Case: Penolakan penghapusan kursus yang masih memiliki materi aktif.
     * Expected : Flash error 'Kursus tidak dapat dihapus karena masih memiliki 2 materi aktif. Pindahkan atau hapus
     *            materinya terlebih dahulu.' dan kursus tetap aktif.
     * Catatan  : Modal tidak menampilkan tombol konfirmasi untuk kursus bermateri, sehingga DELETE dikirim langsung.
     */
    public function test_tc_course_006_tolak_hapus_kursus_bermateri(): void
    {
        $admin = $this->makeAdmin();
        $course = $this->makeCourseWithMaterials(2, ['title' => 'Kursus Masih Berisi'], $admin);
        $modal = 'deleteCourseModal-'.$course->id;

        $this->browse(function (Browser $browser) use ($admin, $course, $modal) {
            $browser->loginAs($admin)->visit('/admin/courses');
            $this->clickCentered($browser, '@course-delete-'.$course->id);
            $this->waitForModalShown($browser, $modal);
            $browser->assertSeeIn('@'.$modal, 'Kursus ini masih memiliki 2 materi aktif.')
                ->assertMissing('@'.$modal.'-confirm')
                ->shot('Fakhri/sprint_2/TC.Course.006-step1-modal');

            $browser->visit('/admin/courses');
            $this->submitHiddenForm($browser, '/admin/courses/'.$course->id, 'DELETE');
            $browser->assertPathIs('/admin/courses')
                ->assertSee('Kursus tidak dapat dihapus karena masih memiliki 2 materi aktif. Pindahkan atau hapus materinya terlebih dahulu.')
                ->assertVisible('@course-row-'.$course->id)
                ->shot('Fakhri/sprint_2/TC.Course.006-step1');
        });

        $this->assertNull($course->fresh()->deleted_at, 'Kursus tetap aktif.');
    }

    /**
     * Case ID  : TC.Course.007
     * Test Case: 404 publik untuk kursus draf/terhapus & materi di dalam kursus draf, serta RBAC panel kursus.
     * Expected : Ketiga URL publik 404; User & Admin B ditolak 403; Guest ke /login; Super Admin diizinkan.
     */
    public function test_tc_course_007_404_publik_dan_rbac_kursus(): void
    {
        $adminA = $this->makeAdmin();
        $adminB = $this->makeAdmin();
        $superAdmin = $this->makeSuperAdmin();
        $user = $this->makeLearner();

        $draftCourse = Course::factory()->unpublished()->create(['admin_id' => $adminA->id, 'title' => 'Kursus Draf Rahasia']);
        $materialInDraft = LearningMaterial::factory()->forCourse($draftCourse, 1)->create(['title' => 'Materi Dalam Kursus Draf', 'is_published' => true]);
        $deletedCourse = Course::factory()->create(['admin_id' => $adminA->id, 'title' => 'Kursus Sudah Dihapus']);
        $deletedCourse->delete();
        $course = Course::factory()->create(['admin_id' => $adminA->id, 'title' => 'Kursus Aktif Admin A']);

        $this->browse(function (Browser $browser) use ($adminB, $superAdmin, $user, $draftCourse, $deletedCourse, $materialInDraft, $course) {
            // Langkah 1: akses publik (Guest).
            $browser->visit('/e-learning/kursus/'.$draftCourse->slug)
                ->assertSee('404')->assertDontSee('Kursus Draf Rahasia')
                ->shot('Fakhri/sprint_2/TC.Course.007-step1-draf');
            $browser->visit('/e-learning/kursus/'.$deletedCourse->slug)
                ->assertSee('404')->assertDontSee('Kursus Sudah Dihapus')
                ->shot('Fakhri/sprint_2/TC.Course.007-step1-terhapus');
            $browser->visit('/e-learning/'.$materialInDraft->id)
                ->assertSee('404')->assertDontSee('Materi Dalam Kursus Draf')
                ->shot('Fakhri/sprint_2/TC.Course.007-step1-materi-dalam-draf');

            // Langkah 2: RBAC panel kursus.
            $browser->visit('/admin/courses')->assertPathIs('/login')
                ->shot('Fakhri/sprint_2/TC.Course.007-step2-guest');

            $browser->loginAs($user)->visit('/admin/courses')->assertSee('403')
                ->shot('Fakhri/sprint_2/TC.Course.007-step2-user');

            $browser->loginAs($adminB)
                ->visit('/admin/courses/'.$course->id.'/edit')
                ->assertSee('403')
                ->shot('Fakhri/sprint_2/TC.Course.007-step2-admin-b-edit')
                ->visit('/admin/courses');
            $this->submitHiddenForm($browser, '/admin/courses/'.$course->id, 'DELETE');
            $browser->assertSee('403')->shot('Fakhri/sprint_2/TC.Course.007-step2-admin-b-hapus');
            $this->assertNull($course->fresh()->deleted_at);

            $browser->loginAs($superAdmin)
                ->visit('/admin/courses/'.$course->id.'/edit')
                ->assertInputValue('@course-title-input', 'Kursus Aktif Admin A')
                ->visit('/admin/courses')
                ->assertVisible('@course-row-'.$course->id)
                ->assertPresent('@course-delete-'.$course->id)
                ->shot('Fakhri/sprint_2/TC.Course.007-step2-superadmin');
        });
    }

    /**
     * Case ID  : TC.Course.008
     * Test Case: Keunikan slug terhadap kursus soft-deleted, tanpa progres personal untuk Guest/Admin, dan anti N+1.
     * Expected : Kursus baru 'Karier Digital' mendapat slug 'karier-digital-2'; Guest & Admin tidak melihat blok
     *            progres personal; User melihat progres pada kursus 11 video.
     * Catatan  : Status Sebagian — "jumlah query SQL konstan O(1)" tidak diukur di Dusk (aturan 16); terverifikasi
     *            di CourseProgressViewTest. Keunikan slug juga diuji di Sprint2SchemaTest.
     */
    public function test_tc_course_008_slug_unik_dan_tanpa_progres_guest_admin(): void
    {
        $admin = $this->makeAdmin();
        $old = Course::factory()->create(['admin_id' => $admin->id, 'title' => 'Karier Digital']);
        $this->assertSame('karier-digital', $old->slug);
        $old->delete();
        $bigCourse = $this->makeCourseWithMaterials(11, ['title' => 'Kursus Sebelas Video'], $admin);
        $user = $this->makeLearner();

        $this->browse(function (Browser $browser) use ($admin, $user, $bigCourse) {
            // Langkah 1: slug unik terhadap kursus terhapus.
            $browser->loginAs($admin)
                ->visit('/admin/courses/create')
                ->type('@course-title-input', 'Karier Digital')
                ->type('@course-description-input', 'Kursus karier digital versi baru.');
            $this->clickCentered($browser, '@course-submit');
            $browser->waitForLocation('/admin/courses')
                ->assertSee('Kursus berhasil ditambahkan.')
                ->shot('Fakhri/sprint_2/TC.Course.008-step1');
            $this->assertSame('karier-digital-2', Course::where('title', 'Karier Digital')->value('slug'));

            // Langkah 2: Admin & Guest tanpa progres personal; User dengan progres.
            $browser->visit('/e-learning/kursus/'.$bigCourse->slug)
                ->assertSeeIn('@course-title', 'Kursus Sebelas Video')
                ->assertMissing('@course-percent')
                ->assertMissing('@course-completed-count')
                ->shot('Fakhri/sprint_2/TC.Course.008-step2-admin');

            $browser->logout()
                ->visit('/e-learning/kursus/'.$bigCourse->slug)
                ->assertMissing('@course-percent')
                ->assertMissing('@course-completed-count')
                ->assertVisible('@course-login-button')
                ->shot('Fakhri/sprint_2/TC.Course.008-step2-guest');

            $browser->loginAs($user)
                ->visit('/e-learning/kursus/'.$bigCourse->slug)
                ->assertSeeIn('@course-percent', '0%')
                ->assertSeeIn('@course-completed-count', '0 dari 11 video selesai ditonton');
            $this->assertSame(11, $this->countElements($browser, '[dusk^="course-video-"]:not([dusk="course-video-list"])'));
            $browser->shot('Fakhri/sprint_2/TC.Course.008-step2-user');
        });
    }
}
