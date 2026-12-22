# Panduan Laravel Dusk — Tim AbisLulus

Dokumen ini menjelaskan cara menyiapkan dan menjalankan browser test (Laravel Dusk) serta aturan penulisan test yang disepakati tim, untuk **Sprint 1 dan Sprint 2**.

| Sprint | Test plan | Folder test |
|---|---|---|
| Sprint 1 | `docs/test-plan/test-plan-<nama>.csv` | `tests/Browser/<Nama>/` |
| Sprint 2 | `docs/test-plan/sprint-2/test-plan-s2-<nama>.csv` | `tests/Browser/<Nama>/sprint_2/` |

CSV Sprint 2 diekspor dari sheet **"Sprint 2_Test Plan - Nama"** di `AbisLulus_Dokumen_Test_Plan.xlsx`. Kalau test plan di Excel berubah, ekspor ulang CSV-nya supaya test dan dokumen tetap sama.

---

## 1. Struktur Folder

```
docs/test-plan/
├── test-plan-<nama>.csv           ← test plan Sprint 1
└── sprint-2/
    └── test-plan-s2-<nama>.csv    ← test plan Sprint 2 (aqeel, fakhri, fulca, oktavia)

tests/
├── DuskTestCase.php          ← base class + macro bersama (jangan diubah sendiri-sendiri)
└── Browser/
    ├── ExampleTest.php       ← smoke test landing page
    ├── Concerns/             ← trait bersama (lihat bagian 7)
    ├── Aqeel/                ← Sprint 1: E-Learning               (group: aqeel)
    │   └── sprint_2/         ← Sprint 2: Rating, Rekomendasi, Testimoni (group: aqeel + sprint2)
    ├── Fakhri/               ← Sprint 1: Profil & Riwayat Admin   (group: fakhri)
    │   └── sprint_2/         ← Sprint 2: Kuis, Kursus, Riwayat & Komunitas
    ├── Fulca/                ← Sprint 1: Profil & Riwayat Pengguna (group: fulca)
    │   └── sprint_2/         ← Sprint 2: Karir Webinar (admin & pengguna)
    ├── Oktavia/              ← Sprint 1: Landing Page             (group: oktavia)
    │   └── sprint_2/         ← Sprint 2: Akun Admin & Dashboard
    └── screenshots/          ← hasil screenshot (tidak di-commit)
```

Namespace folder Sprint 2 mengikuti nama foldernya, mis. `Tests\Browser\Fakhri\sprint_2`.

Setiap anggota **hanya** menulis file di folder namanya sendiri. File di `Concerns/`, `DuskTestCase.php`, dan `phpunit.dusk.xml` adalah milik bersama — kalau perlu mengubah, diskusikan dulu di grup supaya tidak konflik.

Sheet **"Sprint 2_Test Plan - Kolektif"** masih kosong. PBI kolektif Sprint 2 sudah diuji di sheet anggota: dashboard (PBI-37, 38) di sheet Oktavia, komunitas (PBI-39) di sheet Fakhri.

---

## 2. Menyiapkan Database `abislulus_dusk`

Dusk memakai database **terpisah** supaya data development tidak terhapus (setiap test menjalankan `migrate:fresh`).

1. Buat database kosong di MySQL (phpMyAdmin / HeidiSQL / terminal):

   ```sql
   CREATE DATABASE abislulus_dusk CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```

2. Tidak perlu menjalankan migration/seeder manual — trait `DatabaseMigrations` di setiap test akan membuat tabel sendiri.

---

## 3. Isi `.env.dusk.local`

Salin `.env` menjadi `.env.dusk.local` di root project, lalu pastikan nilai berikut:

```dotenv
APP_ENV=local
APP_KEY=base64:...            # boleh sama dengan .env, WAJIB terisi
APP_DEBUG=true
APP_URL=http://localhost:8001 # harus sama dengan port server Dusk

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=abislulus_dusk    # JANGAN pakai database development
DB_USERNAME=root
DB_PASSWORD=                  # sesuaikan dengan MySQL masing-masing

SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=sync
MAIL_MAILER=log
FILESYSTEM_DISK=local
```

Catatan:
- `.env.dusk.local` sudah ada di `.gitignore` — **jangan di-commit** (berisi password DB lokal).
- Selama `php artisan dusk` berjalan, Dusk menukar `.env` dengan `.env.dusk.local` sementara, lalu mengembalikannya. Kalau test dihentikan paksa (Ctrl+C) dan `.env` "berubah", cek file `.env.backup` lalu kembalikan.
- Pastikan `php artisan storage:link` sudah pernah dijalankan (untuk fitur upload gambar).
- Jalankan `npm run build` sebelum Dusk (dan setiap kali ada perubahan di `resources/scss` / `resources/js`). Kalau manifest Vite usang, landing page error 500 "Unable to locate file in Vite manifest" dan semua test gagal.

---

## 4. Menjalankan Dusk

> **Kenapa server Dusk tidak memakai `php artisan serve`?**
> Aplikasi membatasi upload 2 MB (foto profil, thumbnail) dan 3 MB (gambar hero, sampul artikel), sedangkan PHP
> bawaan (mis. Herd Lite) sering memakai `upload_max_filesize = 2M`. File yang lebih besar langsung ditolak PHP sehingga
> yang tampil pesan bawaan "The … failed to upload." alih-alih pesan validasi aplikasi, dan test upload gagal.
> `php artisan serve` tidak bisa meneruskan opsi `-d`, jadi server Dusk dijalankan langsung dengan server PHP bawaan
> (cara kerjanya sama dengan `php artisan serve`) dan batas upload dinaikkan **khusus untuk proses ini** —
> `php.ini` global tidak perlu diubah.

> **Server Dusk hanya untuk menjalankan test.** Server di port 8001 (mode `dusk.local`) memakai database
> `abislulus_dusk`, yang **dikosongkan setelah setiap test** oleh `DatabaseMigrations`. Jangan membukanya untuk
> mencoba aplikasi secara manual, dan jangan menjalankan server development di port yang sama secara bersamaan:
> matikan server development sebelum menjalankan Dusk, lalu matikan server Dusk (Ctrl+C) setelah selesai.

### Windows (3 terminal)

Di Windows, ChromeDriver dijalankan **manual** di port 9515.

**Terminal 1 — ChromeDriver**
```powershell
php artisan dusk:chrome-driver --detect   # sekali saja / saat Chrome update
vendor\laravel\dusk\bin\chromedriver-win.exe --port=9515
```

**Terminal 2 — server aplikasi (mode Dusk), dari root project**
```powershell
cd public
$env:APP_ENV='dusk.local'
php -d upload_max_filesize=10M -d post_max_size=12M -S 127.0.0.1:8001 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
```

**Terminal 3 — jalankan test**
```powershell
php artisan dusk
```

Biarkan Terminal 1 dan 2 tetap terbuka selama menjalankan test.

### Mac (2 terminal)

Di Mac, ChromeDriver dijalankan otomatis oleh `DuskTestCase::prepare()`.

**Terminal 1 — server aplikasi**
```bash
php artisan dusk:chrome-driver --detect   # sekali saja / saat Chrome update
chmod +x vendor/laravel/dusk/bin/chromedriver-mac-*   # bila muncul "permission denied"
cd public && APP_ENV=dusk.local php -d upload_max_filesize=10M -d post_max_size=12M -S 127.0.0.1:8001 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
```

**Terminal 2 — jalankan test**
```bash
php artisan dusk
```

### Opsi tambahan

| Kebutuhan | Perintah |
|---|---|
| Melihat browser (tidak headless) | `php artisan dusk --browse` |
| Satu file saja | `php artisan dusk tests/Browser/Fakhri/AdminProfileTest.php` |
| Satu folder Sprint 2 | `php artisan dusk tests/Browser/Fakhri/sprint_2` |
| Satu method saja | `php artisan dusk --filter=test_tc_admin_profile_001` |
| Smoke test saja | `php artisan dusk --group=smoke` |
| Semua test Sprint 2 | `php artisan dusk --group=sprint2` |

Dusk membaca konfigurasi `phpunit.dusk.xml` (berisi seluruh `tests/Browser`). Jangan mengubahnya tanpa kesepakatan tim.

---

## 5. Menjalankan Test per Anggota

Setiap class test diberi atribut `#[Group('<nama>')]`, sehingga tiap anggota bisa menjalankan test miliknya saja. Class Sprint 2 diberi **dua** group: nama anggota dan `sprint2`.

```bash
php artisan dusk --group=aqeel      # Sprint 1 + Sprint 2 milik Aqeel
php artisan dusk --group=fakhri
php artisan dusk --group=fulca
php artisan dusk --group=oktavia
php artisan dusk --group=sprint2    # semua test Sprint 2 (semua anggota)
php artisan dusk tests/Browser/Fakhri/sprint_2   # Sprint 2 milik satu anggota saja
```

### Peta test plan Sprint 2 → file test

| Anggota | Case ID | PBI | File test (`tests/Browser/<Nama>/sprint_2/`) |
|---|---|---|---|
| Fakhri | TC.QuizCreate.001–007 | PBI-14 Membuat Kuis | `QuizCreateTest.php` |
| Fakhri | TC.QuizView.001–008 | PBI-15 Lihat Kuis (admin & pengguna) | `QuizViewTest.php` |
| Fakhri | TC.QuizUpdate.001–007 | PBI-16 Mengupdate Kuis | `QuizUpdateTest.php` |
| Fakhri | TC.QuizAttempt.001–006 | PBI-41 Lihat Jawaban Peserta Kuis | `QuizAttemptTest.php` |
| Fakhri | TC.QuizDelete.001–005 | PBI-17 Menghapus Kuis | `QuizDeleteTest.php` |
| Fakhri | TC.Course.001–008 | PBI-33–36, L1/P0 Kursus | `CourseTest.php` |
| Fakhri | TC.CommHist.001–007 | PBI-39, L2/L3 Riwayat & Komunitas | `CommunityHistoryTest.php` |
| Fulca | TC.EventCreate.001–007 | PBI-18 Membuat Event | `EventCreateTest.php` |
| Fulca | TC.EventView.001–007 | PBI-19 Melihat Event | `EventViewTest.php` |
| Fulca | TC.EventUpdate.001–007 | PBI-20 Update Data Event | `EventUpdateTest.php` |
| Fulca | TC.EventDelete.001–006 | PBI-21 Menghapus Event | `EventDeleteTest.php` |
| Fulca | TC.EventPublic.001–008 | SCRUM-44 Melihat Event (User) | `EventPublicTest.php` |
| Fulca | TC.EventReg.001–008 | SCRUM-45 Mendaftar Event (User) | `EventRegistrationTest.php` |
| Oktavia | TC.AdminCreate.001–006 | PBI-26 Tambah Akun Admin | `AdminAccountCreateTest.php` |
| Oktavia | TC.AdminView.001–006 | PBI-27 Lihat Akun Admin | `AdminAccountViewTest.php` |
| Oktavia | TC.AdminUpdate.001–008 | PBI-28 Update Akun Admin | `AdminAccountUpdateTest.php` |
| Oktavia | TC.AdminDelete.001–006 | PBI-29 Hapus Akun Admin | `AdminAccountDeleteTest.php` |
| Oktavia | TC.DashSuperAdmin.001–005 | PBI-38 Dashboard Super Admin | `SuperAdminDashboardTest.php` |
| Oktavia | TC.DashAdmin.001–006 | PBI-37 Dashboard Admin | `AdminDashboardTest.php` |
| Aqeel | TC.Rating.001–015 | PBI-30 Tambah Rating Rekomendasi | `MaterialRatingTest.php` ✅ |
| Aqeel | TC.Rekomendasi.001–011 | PBI-32 Materi Berdasarkan Rekomendasi | `RecommendedMaterialTest.php` ✅ |
| Aqeel | TC.Testimoni.001–013 | PBI-31 Melihat Testimoni | `TestimonialTest.php` ✅ |

✅ = file sudah ada di `Develop_Sprint2`. Total Sprint 2: 167 Case ID (Fakhri 48, Fulca 43, Oktavia 37, Aqeel 39).

Catatan penomoran: di test plan Fulca, SCRUM-44 dan SCRUM-45 tertulis "PBI 26" dan "PBI 27", padahal nomor itu dipakai Akun Admin milik Oktavia. Rujuk keduanya dengan kode SCRUM sampai tim menyepakati nomor PBI barunya.

---

## 6. Letak Screenshot

- Screenshot dari macro `shot()` tersimpan di `tests/Browser/screenshots/`, contoh:
  - Sprint 1: `$browser->shot('Fakhri/TC.AdminProfile.001-step4')` → `tests/Browser/screenshots/Fakhri/TC.AdminProfile.001-step4.png`
  - Sprint 2: `$browser->shot('Fakhri/sprint_2/TC.QuizCreate.001-step2')` → `tests/Browser/screenshots/Fakhri/sprint_2/TC.QuizCreate.001-step2.png`
- Saat test **gagal**, Dusk otomatis menyimpan:
  - screenshot `failure-...png` di `tests/Browser/screenshots/`
  - log console browser di `tests/Browser/console/`
  - HTML halaman di `tests/Browser/source/`
- Ketiga folder tersebut ada di `.gitignore`. Untuk kolom **Evidence** test plan, unggah screenshot ke dokumen/spreadsheet tim, bukan ke repo.

---

## 7. Helper Bersama

### Macro `Browser` (terdaftar di `tests/DuskTestCase.php`)

| Macro | Fungsi |
|---|---|
| `->disableHtmlValidation()` | Menyetel `noValidate = true` pada semua form di halaman saat ini, supaya atribut HTML `required`/`type="email"` tidak memblokir submit. Wajib dipakai pada test validasi **negatif**. Panggil **setelah** `visit()` dan sebelum `press()`. |
| `->shot('Nama/TC.Xxx.001-stepN')` | Menyimpan screenshot dengan nama rapi (karakter aneh diganti `-`, subfolder boleh). |

### Trait `Tests\Browser\Concerns\CreatesTestUsers`

Semua akun memakai password **`password`** (konstanta `self::TEST_PASSWORD`).

```php
$user  = $this->makeUser();                                   // role user + profil terisi acak
$admin = $this->makeAdmin(['name' => 'Admin Uji']);           // override atribut user
$admin = $this->makeAdmin([], ['institution' => 'Komunitas']); // override atribut profil
$admin = $this->makeAdmin([], $this->emptyProfile());         // profil ada tapi masih kosong
$super = $this->makeSuperAdmin([], null);                     // tanpa baris user_profiles
```

### Trait `Tests\Browser\Concerns\MakesUploadFiles`

`Storage::fake()` **tidak bisa** dipakai di Dusk karena browser dan server berjalan di proses terpisah. Trait ini membuat file nyata di `storage/framework/testing/dusk-uploads/` dan menghapusnya otomatis setelah setiap test.

```php
$browser->attach('@avatar-input', $this->imageFile());           // PNG valid ±50 KB
$browser->attach('@avatar-input', $this->imageFile('jpg', 200));  // JPG valid ±200 KB
$browser->attach('@avatar-input', $this->largeImageFile(2));      // gambar valid ±2,1 MB (> 2 MB)
$browser->attach('@hero-image',   $this->largeImageFile(3, 'jpg'));// gambar valid > 3 MB
$browser->attach('@avatar-input', $this->nonImageFile());         // file PDF
$browser->attach('@avatar-input', $this->nonImageFile('jpg'));    // teks berekstensi .jpg (palsu)
```

Format gambar yang didukung: `png`, `jpg`/`jpeg`, `gif` (`webp` hanya jika GD di mesin mendukung). Ekstensi PHP **GD** wajib aktif.

### Helper Sprint 2

Helper Sprint 2 ada di dua trait bersama di `tests/Browser/Concerns/`. Pakai trait ini, **jangan menyalin** method-nya ke file test sendiri.

#### Trait `Tests\Browser\Concerns\SendsRawRequests` (aturan 13)

| Method | Fungsi |
|---|---|
| `submitHiddenForm($browser, $action, $method = 'POST', $fields = [])` | Mengirim form tersembunyi (dengan `_token` dan `_method`) dari browser, lalu menunggu halaman dimuat ulang. Dipakai untuk langkah "Kirim POST/PUT/PATCH/DELETE ... langsung". `$fields` boleh bersarang: `['questions' => [['options' => [['text' => 'A'], ['text' => 'B']]]]]` dikirim sebagai `questions[0][options][0][text]`, `questions[0][options][1][text]`. Nilai `true`/`false` dikirim `'1'`/`'0'`, `null` dikirim `''`. |
| `fetchJson($browser, $url, $method = 'POST', $body = [])` | Mengirim request JSON (`fetch`) dari browser. Mengembalikan `['status' => int, 'body' => string, 'json' => ?array]`. |
| `fetchStatus($browser, $url, $method = 'POST', $body = [])` | Sama dengan `fetchJson()`, tetapi hanya mengembalikan `status` dan `body`. Cocok untuk memastikan 403/404/419. |

Panggil setelah `loginAs()` dan `visit()` sebuah halaman aplikasi (token CSRF diambil dari `<meta name="csrf-token">` halaman itu).

- `fetchJson()`/`fetchStatus()` boleh dipanggil dari halaman error 403/404 bawaan Laravel (yang tidak punya meta CSRF): helper otomatis memakai cookie `XSRF-TOKEN` sebagai header `X-XSRF-TOKEN`. Tanpa token, request ditolak CSRF dengan **419** sebelum sampai ke pemeriksaan role, sehingga test 403 menjadi salah.
- `submitHiddenForm()` **harus** dipanggil dari halaman aplikasi biasa (mis. `->visit('/')` dulu), karena form tidak bisa mengirim header.

#### Trait `Tests\Browser\Concerns\BuildsSprint2Data`

| Method | Fungsi |
|---|---|
| `completeVideo($user, $material)` | Mengisi `material_progress` selesai tanpa memutar video (membuka kuis). Mengembalikan `MaterialProgress`. |
| `mountMockYoutubePlayer($browser, $initialSeconds, $durationSeconds)` | Mengganti player YouTube dengan tiruan yang bisa dikendalikan test (`window.__mockYtState`, `window.__mockYtHandlers`). Panggil setelah `visit()` halaman materi. |
| `makeCourseWithMaterials($count = 3, $courseAttributes = [], $admin = null, $materialAttributes = [])` | Kursus published berisi `$count` materi published (`sort_order` 1..N). Admin baru dibuat bila `$admin` kosong. Relasi `materials` sudah dimuat. |
| `makeQuizWithQuestions($questions = 5, $options = 4, $attributes = [], $material = null)` | Kuis lengkap dengan soal & opsi; **opsi pertama tiap soal adalah jawaban benar**. Bila `$material` diberikan, kuis ditautkan ke materi itu dan dibuat oleh pemilik materinya. Relasi `questions.options` sudah dimuat. |
| `makeAttempt($user, $quiz, $correct = null, $completedAt = null)` | Percobaan kuis selesai beserta `quiz_answers` untuk setiap soal. `$correct` soal pertama dijawab benar, sisanya salah (`null` = semua benar). Skor dihitung dengan `QuizAttempt::calculateScore()`, sama seperti saat pengguna submit. |
| `makeEvent($attributes = [], $startsInMinutes = 1440, $durationMinutes = 120, $admin = null)` | Kegiatan published yang mulai `$startsInMinutes` menit dari sekarang (negatif = sudah mulai/lewat). Atribut lain (`capacity`, `registration_closes_at`, `status`, `meeting_url`, ...) lewat `$attributes`. Ingat jarak aman (aturan 14). |
| `registerUser($user, $event, $status = RegistrationStatus::Registered, $attributes = [])` | Pendaftaran kegiatan dengan status tertentu (enum atau string `'registered'`, `'cancelled'`, `'attended'`, `'absent'`). Status `cancelled` otomatis mengisi `cancelled_at`; `checked_in_at`, `checked_out_at`, dll. lewat `$attributes`. |

Contoh pemakaian:

```php
use Tests\Browser\Concerns\BuildsSprint2Data;
use Tests\Browser\Concerns\SendsRawRequests;

class QuizUpdateTest extends DuskTestCase
{
    use BuildsSprint2Data, CreatesTestUsers, DatabaseMigrations, SendsRawRequests;

    public function test_tc_quiz_update_00x_ringkasan(): void
    {
        $admin = $this->makeAdmin();
        $quiz = $this->makeQuizWithQuestions(2, 4, ['created_by' => $admin->id]);
        $title = $quiz->title;

        $this->browse(function (Browser $browser) use ($admin, $quiz) {
            $browser->loginAs($admin)->visit('/admin/dashboard');

            $this->submitHiddenForm($browser, "/admin/quizzes/{$quiz->id}", 'PUT', [
                'title' => '',
                'questions' => [
                    ['text' => 'Soal 1', 'correct' => 0, 'options' => [['text' => 'A'], ['text' => 'B']]],
                ],
            ]);

            $browser->assertSee('...');
        });

        $this->assertSame($title, $quiz->fresh()->title); // data tidak berubah
    }
}
```

Nama field pada contoh di atas hanya ilustrasi; cocokkan dengan FormRequest fitur yang diuji.

Kedua trait dipakai bersama oleh semua anggota (termasuk test Aqeel). Perubahan pada trait harus tetap kompatibel dengan pemanggil yang sudah ada; tambahkan parameter baru di akhir dengan nilai default, dan jalankan `php artisan dusk --group=sprint2` setelahnya.

---

## 8. Aturan Penulisan Test Dusk Tim

1. **Satu class per kelompok PBI, satu method per Case ID.**
   Nama method: `test_tc_<prefix>_<nomor>_<ringkasan>` dengan huruf kecil & underscore.
   Contoh: Case ID `TC.AdminProfile.001` → `test_tc_admin_profile_001_lengkapi_profil`.

2. **Docblock setiap method** berisi Case ID dan Test Case dari CSV test plan.

3. **Setiap class** memakai trait `DatabaseMigrations` (**BUKAN** `RefreshDatabase` — transaksi tidak terlihat oleh server yang melayani browser) dan atribut `#[Group('<nama anggota>')]` dengan huruf kecil (`aqeel`, `fakhri`, `fulca`, `oktavia`).

4. **Data uji dibuat di dalam test** lewat factory/model (atau helper `makeUser()` dkk.). Jangan bergantung pada seeder.

5. **Login memakai `$browser->loginAs($user)`**, kecuali test yang memang menguji form login.

6. **Selector memakai atribut `dusk="..."`** (diakses dengan `@nama`, mis. `->type('@phone', '0812...')`). Anggota hanya boleh menambahkan atribut `dusk` pada view milik fiturnya sendiri, **tanpa mengubah tampilan atau logika**. Butuh selector di view milik anggota lain → minta ke pemiliknya.

7. **Ambil screenshot (`shot()`) di langkah akhir setiap Case ID** untuk kolom Evidence, dengan pola `<Anggota>/<Case ID>-step<N>`.

8. **Test harus independen** dan tidak bergantung pada urutan eksekusi. Jangan memakai data/hasil dari test lain.

9. **Test hanya memverifikasi.** Kalau langkah gagal karena bug aplikasi, jangan ubah kode aplikasi dan jangan melemahkan assertion supaya lolos. Laporkan sebagai **Fail** beserta penyebabnya.

### Tambahan aturan Sprint 2

10. **Lokasi & group.** File di `tests/Browser/<Nama>/sprint_2/`, namespace `Tests\Browser\<Nama>\sprint_2`, atribut `#[Group('<nama>')]` **dan** `#[Group('sprint2')]`.

11. **Satu class per bagian PBI di CSV, satu method per Case ID** (lihat peta di bagian 5). Nama method dari Case ID: `TC.QuizCreate.001` → `test_tc_quiz_create_001_<ringkasan>`. Baris CSV yang kolom PBI ID dan Case ID-nya kosong adalah langkah lanjutan dari Case ID di atasnya.

12. **Docblock** berisi Case ID, Test Case, dan ringkasan Expected Result dari CSV, serta catatan bagian yang tidak diotomasi (aturan 16).

13. **Langkah "Kirim POST/PUT/PATCH/DELETE ... langsung"** di test plan dikirim dari browser (form tersembunyi dengan `_token` dan `_method`, atau `fetch` untuk JSON), supaya sesi login ikut terbawa. Jangan memakai `Http::` atau `$this->post()`, karena itu tidak melewati browser. Setelahnya, pastikan data di database memang tidak berubah untuk kasus yang harus ditolak.

14. **Waktu.** Server Dusk berjalan di proses terpisah, jadi `Carbon::setTestNow()` dan `$this->travel()` **tidak berlaku** di browser. Buat jadwal relatif terhadap `now()` dengan jarak aman (mis. `now()->addMinutes(30)`, bukan `addMinute()`). Zona waktu aplikasi `Asia/Jakarta`; input `datetime-local` diisi dengan format `Y-m-d\TH:i`.

15. **Video & kuis.** Jangan memutar video YouTube sungguhan. Untuk membuka kuis, isi `material_progress` sebagai selesai. Untuk menguji perilaku player (anti-skip, kecepatan), pakai player tiruan seperti di test Aqeel.

16. **Langkah yang tidak bisa diuji browser** — jumlah query SQL/N+1, jaringan lambat (Slow 3G), dua request yang benar-benar bersamaan, menunggu berjam-jam/berbulan-bulan — **jangan dipalsukan**. Uji bagian yang terlihat di browser, lalu tulis di docblock: "Bagian X diverifikasi Feature Test `<nama test>`" bila ada, atau "Tidak dapat diotomasi Dusk". Di test plan, beri status **Sebagian** atau jelaskan di kolom Keterangan.

17. **Data pribadi & link meeting.** Untuk kasus yang memastikan sesuatu *tidak* tampil (email/No. HP peserta, `meeting_url`, password setelah validasi gagal), periksa HTML utuh lewat `$browser->script('return document.documentElement.outerHTML')`, bukan hanya teks yang terlihat.

18. **Screenshot** dengan pola `<Nama>/sprint_2/<Case ID>-step<N>`.

### Contoh kerangka (hanya ilustrasi format)

```php
<?php

namespace Tests\Browser\Fakhri;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Concerns\CreatesTestUsers;
use Tests\Browser\Concerns\MakesUploadFiles;
use Tests\DuskTestCase;

#[Group('fakhri')]
class AdminProfileTest extends DuskTestCase
{
    use CreatesTestUsers, DatabaseMigrations, MakesUploadFiles;

    /**
     * Case ID  : TC.Contoh.001
     * Test Case: <salin kolom "Test Case" dari CSV>
     */
    public function test_tc_contoh_001_ringkasan(): void
    {
        $admin = $this->makeAdmin([], $this->emptyProfile());

        $this->browse(function (Browser $browser) use ($admin) {
            $browser->loginAs($admin)
                ->visit('/halaman')
                // ... langkah sesuai test plan ...
                ->shot('Fakhri/TC.Contoh.001-step4');
        });
    }
}
```

Kerangka Sprint 2:

```php
<?php

namespace Tests\Browser\Fakhri\sprint_2;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Concerns\CreatesTestUsers;
use Tests\DuskTestCase;

#[Group('fakhri')]
#[Group('sprint2')]
class QuizCreateTest extends DuskTestCase
{
    use CreatesTestUsers, DatabaseMigrations;

    /**
     * Case ID  : TC.QuizCreate.001
     * Test Case: <salin kolom "Test Case" dari CSV Sprint 2>
     * Expected : <ringkasan Expected Result>
     * Catatan  : <bagian yang tidak diotomasi, bila ada>
     */
    public function test_tc_quiz_create_001_ringkasan(): void
    {
        $admin = $this->makeAdmin();

        $this->browse(function (Browser $browser) use ($admin) {
            $browser->loginAs($admin)
                ->visit('/admin/quizzes/create')
                // ... langkah sesuai test plan ...
                ->shot('Fakhri/sprint_2/TC.QuizCreate.001-step2');
        });
    }
}
```

---

## 9. Perilaku Aplikasi Sprint 2 yang Memengaruhi Test

Fitur Sprint 2 menambahkan pop-up dan penguncian yang bisa mengganggu test anggota lain bila tidak disiapkan datanya.

| Perilaku | Kapan muncul | Cara menyiapkan di test |
|---|---|---|
| **Kunci rating wajib** (`EnsureMandatoryRatingCompleted`). Pengguna tidak bisa membuka halaman lain sebelum mengirim rating materi. | Pengguna membuka halaman hasil kuis, sudah menyelesaikan video, nilainya ≥ skor minimum rating, dan belum pernah memberi rating materi itu. | Bila rating bukan yang diuji: buat `LearningReview` untuk pengguna & materi itu sebelum membuka hasil kuis, atau pakai nilai di bawah skor minimum. |
| **Pop-up testimoni** otomatis (muncul setelah jeda acak ±1–2 detik, bisa menutupi tombol). | Pengguna punya ≥ 3 aktivitas (materi di riwayat + percobaan kuis selesai + pendaftaran kegiatan yang tidak dibatalkan) dan belum pernah mengisi testimoni. | Bila testimoni bukan yang diuji: buat data aktivitas < 3, atau buat satu `Testimonial` untuk pengguna itu. Kalau terpaksa, tutup dengan tombol "Nanti Saja" setelah `waitFor`. |
| **Kuis terkunci** sampai video selesai. | Kuis yang terhubung ke materi. | Isi `material_progress` sebagai selesai untuk pengguna itu. |
| **Link meeting tidak tampil** ke pengguna; akses lewat "Gabung Sesi" dalam jendela waktu tertentu. | Halaman kegiatan pengguna & riwayat. | Atur `start_at`/`end_at` relatif terhadap `now()` supaya berada di dalam/luar jendela yang diuji. |

---

## 10. Mengisi Hasil ke Test Plan

1. Setelah test selesai, buat tabel: `Case ID | method | Pass/Fail/Sebagian | catatan | screenshot`.
2. Salin ke kolom **Status (Pass/Fail)** dan **Keterangan** di sheet "Sprint 2_Test Plan - Nama". Format Keterangan yang disarankan: `Dusk: <Class>::<method> | Feature: <test lama>`.
3. Unggah screenshot dari `tests/Browser/screenshots/<Nama>/sprint_2/` ke Drive, lalu tempel link-nya di kolom **Evidence**.
4. Commit test **tanpa** screenshot: `git add tests/Browser/<Nama>/sprint_2` (ditambah view yang diberi atribut `dusk`), jangan `git add .`.

---

## 11. Masalah Umum

| Gejala | Solusi |
|---|---|
| `session not created: This version of ChromeDriver only supports Chrome version ...` | Jalankan `php artisan dusk:chrome-driver --detect`, lalu restart ChromeDriver. |
| `Failed to connect to localhost port 9515` | ChromeDriver belum berjalan (Windows: Terminal 1). |
| Halaman kosong / `Connection refused` di screenshot | Server Dusk (Terminal 2, lihat bagian 4) belum berjalan, atau `APP_URL` tidak sama dengan port. |
| Membuka aplikasi di browser muncul `Table 'abislulus_dusk.sessions' doesn't exist` | Yang terbuka adalah server Dusk (database test sudah dikosongkan). Matikan server Dusk, lalu jalankan server development biasa (`php artisan serve`; tambahkan `--port=8001` bila port 8000 dipakai Apache/XAMPP). |
| Test upload gagal dengan pesan "The … failed to upload." | Server Dusk dijalankan dengan `php artisan serve` (batas upload PHP 2 MB). Jalankan ulang dengan perintah `php -d upload_max_filesize=10M …` di bagian 4. |
| Data development hilang | `DB_DATABASE` di `.env.dusk.local` salah — harus `abislulus_dusk`. |
| Submit form validasi negatif tidak terjadi apa-apa | Lupa memanggil `->disableHtmlValidation()` setelah `visit()`. |
| Setelah membuka hasil kuis, semua halaman kembali ke materi/hasil kuis dengan pesan "Harap lengkapi dan kirim rating rekomendasi…" | Kunci rating wajib aktif (bagian 9). Siapkan `LearningReview` lebih dulu atau pakai nilai di bawah skor minimum. |
| Klik tombol gagal: `element click intercepted` oleh modal | Pop-up testimoni atau rating muncul (bagian 9). Siapkan data agar pop-up tidak muncul, atau tunggu modal lalu tutup. |
| Test jadwal kegiatan kadang gagal di dekat batas waktu | Jarak waktu terlalu mepet. Pakai selisih minimal 30 menit dari `now()` (aturan 14). |
| Test berhenti dengan error 500 "Unable to locate file in Vite manifest" setelah `git pull` | Ada perubahan JS baru (mis. `video-progress.js`, `testimonial-prompt.js`). Jalankan `npm run build`. |