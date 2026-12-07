# PRD — AbisLulus: Career Preparation & Mentoring Website

> Dokumen ini adalah sumber kebenaran tunggal (single source of truth) untuk membangun AbisLulus dengan bantuan AI coding agent (vibecoding). Disusun dari **Proposal Pengembangan Proyek (Tim Ekstensi, 4 Okt 2026)**, **Rencana Kerja Sprint #1**, dan **Rencana Kerja Sprint #2**. Bagian bertanda **[ASUMSI]** adalah keputusan yang tidak tertulis eksplisit di dokumen sumber — ubah bila tim memutuskan lain.
>
> **Versi 2 — 7 Des 2026.** Disesuaikan dengan Sprint Planning 2 dan kode di `main` (commit `314610f`). **Arti PBI-30 s.d. PBI-39 berubah** dari versi 1; lihat tabel pemetaan di §12.1.

---

## 0. Ringkasan Cepat

| Item | Nilai |
|---|---|
| Nama produk | **AbisLulus** — E-Learning & Career Mentoring |
| Tim | Ekstensi (SI-48-06) |
| Target pengguna | Lulusan SMA/SMK & fresh graduate (17–24 th) |
| SDG | SDG 8, Target 8.6 (mengurangi pemuda NEET) |
| Prinsip utama | **Semua layanan utama gratis** — tidak ada pembayaran sama sekali |
| Stack | Laravel (PHP) + Blade + **Bootstrap 5** + **MySQL**, arsitektur MVC, server Apache |
| Repo | https://github.com/Ekstensi-AbisLulus/Ekstensi_AbisLulus |
| Jira | https://ekstensi-abislulus.atlassian.net/jira/software/projects/SCRUM/boards/1 |
| Metode | Scrum, 2 sprint; Sprint 1 selesai (18 Nov 2026); **Sprint 2: 3–23 Des 2026** |

---

## 1. Latar Belakang & Masalah

Lulusan baru kesulitan mendapatkan pembelajaran dan kegiatan pengembangan karier karena:

| ID | Masalah | Fitur yang menjawab |
|---|---|---|
| P1 | Layanan belajar & kegiatan karier tersebar di banyak sumber | E-Learning + Career Mentoring dalam satu platform |
| P2 | Biaya jadi hambatan | Semua alur utama gratis (0 transaksi pembayaran) |
| P3 | Sulit mengukur pemahaman setelah belajar daring | Kuis dengan skor + jumlah benar/salah langsung setelah submit |
| P4 | Tidak ada feedback dari pengguna sebelumnya | Rating (1–5) & ulasan, testimoni di landing page |

Data pendukung: BPS 2025 — 19,44% pemuda 15–24 th NEET (nasional), 24,84% (Jawa Barat); kuesioner 33 responden — 80% menganggap hard & soft skill sama penting.

---

## 2. Tujuan & Indikator Keberhasilan

1. Pengguna dapat mengakses E-Learning dan Career Mentoring dari satu aplikasi.
2. 0% transaksi pembayaran pada registrasi, kuis, dan pendaftaran event.
3. 100% kuis yang disubmit langsung menampilkan skor, jumlah benar, dan jumlah salah.
4. Rating (1–5) + ulasan langsung tampil terbarui di halaman detail materi.
5. Semua fitur lulus Black Box Testing.

---

## 3. Ruang Lingkup

### 3.1 Termasuk (In Scope)
- Autentikasi: registrasi (khusus role *user*), login berbasis peran, lupa password.
- Profil & riwayat aktivitas — pengguna dan admin.
- Manajemen E-Learning (materi video via **link**, bukan upload video).
- Manajemen Jenis Kursus: kursus mengelompokkan video E-Learning.
- Manajemen Kuis (admin buat soal + kunci; user mengerjakan & melihat hasil).
- Manajemen Event Career Mentoring (admin CRUD + link Zoom/GMeet; user lihat, daftar, gabung sesi).
- Rating, ulasan & rekomendasi E-Learning; daftar materi berdasarkan rekomendasi pengguna lain.
- Testimoni layanan yang dikurasi Super Admin dan tampil di landing page.
- Daftar komunitas dan akses bergabung (link eksternal milik komunitas).
- Manajemen Landing Page (hero section + artikel) oleh Super Admin.
- Manajemen akun Admin oleh Super Admin.
- Dashboard ringkasan Super Admin dan Admin.
- Super Admin dapat mengontrol/mengelola konten buatan Admin.

### 3.2 Di Luar Lingkup (JANGAN dibangun)
- Aplikasi mobile native.
- Payment gateway / transaksi / marketplace kelas.
- Hosting video mandiri (video hanya berupa link, mis. YouTube).
- **Sertifikat** kuis / ujian resmi.
- Integrasi API Zoom / Google Meet (link diinput manual oleh Admin).
- Rekomendasi berbasis AI (rekomendasi PBI-32 hanya hitungan ulasan pengguna).
- Integrasi rekrutmen / lowongan kerja.
- Registrasi mandiri untuk Admin.
- Verifikasi identitas pemerintah.

> ⚠️ Mockup menampilkan menu **"Lowongan Freelance"**, **"Softskills"**, dan tombol **"Unduh Sertifikat"**. Ketiganya **di luar lingkup** — jangan diimplementasikan. Ganti menu navbar sesuai §8.1.

---

## 4. Aktor & Hak Akses

| Role (`users.role`) | Siapa | Cara mendapat akun | Hak akses |
|---|---|---|---|
| `user` | Lulusan SMA/SMK, fresh graduate (learner) | Registrasi mandiri | Kelola profil, lihat & tonton materi, kerjakan kuis, lihat hasil, rating & ulasan materi, lihat & daftar event, lihat riwayat, kirim testimoni |
| `admin` | Pengelola konten / perwakilan komunitas | Dibuat oleh Super Admin | Kelola profil sendiri + riwayat; CRUD jenis kursus, materi E-Learning, kuis, event Career Mentoring; dashboard admin |
| `super_admin` | Pengelola platform | Seeder | CRUD akun admin, CRUD hero section & artikel, kurasi testimoni, dashboard ringkasan, **boleh mengakses & mengelola semua konten admin** |

Aturan:
- `users.status = inactive` → tidak bisa login (tampilkan pesan "Akun dinonaktifkan").
- Halaman yang butuh login diproteksi middleware `auth`; halaman per peran diproteksi middleware `role:...`.
- Data akun seorang pengguna tidak boleh bisa diakses/diubah pengguna lain (cek kepemilikan di setiap update/delete — gunakan Policy).
- Admin hanya boleh mengubah/menghapus konten miliknya sendiri **[ASUMSI]**; Super Admin boleh semua.

---

## 5. Stack & Konvensi Teknis

| Komponen | Pilihan |
|---|---|
| Backend | Laravel 12, PHP |
| View | Blade templates |
| CSS | **Bootstrap 5** (+ Bootstrap Icons). Jangan pakai Tailwind. |
| DB | MySQL |
| Web server | Apache (lokal boleh `php artisan serve` / Laragon / XAMPP) |
| Auth | Session-based Laravel dengan controller auth manual (`app/Http/Controllers/Auth`) |
| Lupa password | Fitur reset bawaan Laravel (`Password` broker, tabel `password_reset_tokens`). Dev: `MAIL_MAILER=log` atau Mailtrap |
| Upload gambar | `storage/app/public` + `php artisan storage:link` (avatar, thumbnail, hero image, cover artikel) |
| Zona waktu | `Asia/Jakarta` (WIB). `config/app.php` masih `UTC`; diubah di PBI-18 agar jam kegiatan, batas pendaftaran, dan presensi benar |
| Desain | Figma (mockup di proposal §4.7) |

Konvensi kode:
- Nama tabel/kolom bahasa Inggris snake_case sesuai ERD (§6). Label UI bahasa Indonesia.
- Validasi lewat **FormRequest**; otorisasi lewat **Policy**; akses peran lewat middleware `EnsureUserHasRole` (`role:admin,super_admin`).
- Gunakan Resource Controller & route model binding.
- Setiap aksi simpan/hapus menampilkan flash message sukses/gagal (Bootstrap alert/toast).
- Hapus selalu lewat modal konfirmasi; tombol "Batal" mengembalikan ke daftar tanpa perubahan.
- Daftar data pakai pagination (10/halaman) + pencarian sederhana by judul.
- **Konten (kursus, materi, kuis, event) dihapus dengan soft delete.** Jangan `forceDelete()`; relasi dari data riwayat ke konten memakai `withTrashed()`.
- Enum disimpan sebagai string di kolom `enum` MySQL; buat PHP Enum class di `app/Enums`.

---

## 6. Model Data (dari ERD & Class Diagram)

### 6.1 Tabel

**users**
| Kolom | Tipe | Catatan |
|---|---|---|
| id | BIGINT PK | |
| name | VARCHAR(100) | |
| email | VARCHAR(150) UNIQUE | |
| password | VARCHAR(255) | hashed |
| role | ENUM(`user`,`admin`,`super_admin`) | default `user` |
| status | ENUM(`active`,`inactive`) | default `active` |
| remember_token, timestamps | | bawaan Laravel |

**user_profiles** (1–0..1 dengan users; PK = FK `user_id`)
| Kolom | Tipe | Catatan |
|---|---|---|
| user_id | BIGINT PK, FK → users.id | cascade delete |
| phone | VARCHAR(25) NULL | "No. HP / WhatsApp" |
| education_level | VARCHAR(50) NULL | Status: Pelajar SMA/SMK / Mahasiswa / Fresh Graduate |
| institution | VARCHAR(150) NULL | |
| graduation_year | YEAR NULL | |
| bio | TEXT NULL | |
| birth_date | DATE NULL | **[ASUMSI — dari mockup profil]** |
| gender | ENUM(`male`,`female`) NULL | **[ASUMSI — dari mockup]** |
| address | VARCHAR(255) NULL | "Alamat Domisili" **[ASUMSI — dari mockup]** |
| linkedin_url | VARCHAR(2048) NULL | "Link CV / Profile LinkedIn" **[ASUMSI — dari mockup]** |
| avatar_path | VARCHAR(2048) NULL | foto profil (sidebar profil) **[ASUMSI]** |
| timestamps | | |

> Profil admin memakai tabel yang sama (`user_profiles`).
> Kolom tambahan Sprint 2 untuk admin: `organization_type` ENUM(`organisasi`,`komunitas`) NULL, `organization_name` VARCHAR(150) NULL, `organization_description` TEXT NULL, `instagram_url`, `website_url`, `join_url` (VARCHAR(2048) NULL). Hanya `komunitas` yang tampil di `/komunitas`.

**courses** (jenis kursus, Sprint 2)
| Kolom | Tipe | Catatan |
|---|---|---|
| id | BIGINT PK | |
| admin_id | FK → users.id | pembuat |
| title | VARCHAR(200) | wajib |
| slug | VARCHAR(220) UNIQUE | otomatis dari judul, tidak berubah saat diedit |
| description | TEXT | wajib |
| thumbnail_url | VARCHAR(2048) NULL | URL atau path upload |
| is_published | BOOLEAN | default true |
| timestamps, deleted_at | | soft delete |

**learning_materials**
| Kolom | Tipe | Catatan |
|---|---|---|
| id | BIGINT PK | |
| admin_id | FK → users.id | pembuat |
| course_id | FK → courses.id NULL | wajib di form; NULL hanya untuk materi lama |
| sort_order | INT | urutan video di kursus |
| title | VARCHAR(200) | wajib |
| description | TEXT | wajib |
| duration_seconds | INT NULL | durasi video yang diisi admin |
| video_url | VARCHAR(2048) | wajib, URL valid (YouTube/Drive); dikonversi ke embed saat ditampilkan |
| thumbnail_url | VARCHAR(2048) NULL | URL atau path upload |
| is_published | BOOLEAN | default true; hanya yang published tampil ke user |
| timestamps, deleted_at | | soft delete |

**material_progress** (Sprint 2) — `id`, `user_id` FK, `material_id` FK, `max_watched_seconds` INT, `duration_seconds` INT NULL, `completed_at` DATETIME NULL, `last_seen_at` DATETIME NULL, timestamps; UNIQUE(`user_id`,`material_id`)

**quizzes**
| Kolom | Tipe | Catatan |
|---|---|---|
| id | BIGINT PK | |
| material_id | FK → learning_materials.id **NULL** | wajib dipilih di form; NULL hanya untuk kuis lama |
| created_by | FK → users.id | |
| title | VARCHAR(200) | |
| description | TEXT NULL | |
| timestamps, deleted_at | | soft delete |

**questions** — `id`, `quiz_id` FK (cascade), `question_text` TEXT, `sort_order` INT, timestamps, `deleted_at` *(migration baru di PBI-16)*
**answer_options** — `id`, `question_id` FK (cascade), `option_text` TEXT, `is_correct` BOOLEAN, `sort_order` INT
> Aturan: setiap soal minimal 2 opsi dan **tepat 1** opsi benar (pilihan ganda).

**quiz_attempts**
| Kolom | Tipe | Catatan |
|---|---|---|
| id | BIGINT PK | |
| user_id | FK → users.id | |
| quiz_id | FK → quizzes.id | |
| score | DECIMAL(5,2) | `correct / total × 100` |
| correct_count | INT | |
| incorrect_count | INT | soal tak dijawab dihitung salah |
| started_at | DATETIME | |
| completed_at | DATETIME NULL | |

**quiz_answers** — `id`, `attempt_id` FK, `question_id` FK, `selected_option_id` FK NULL → answer_options.id, `is_correct` BOOLEAN, `answered_at` DATETIME; UNIQUE(`attempt_id`,`question_id`)

**learning_reviews**
| Kolom | Tipe | Catatan |
|---|---|---|
| id | BIGINT PK | |
| user_id | FK → users.id | |
| material_id | FK → learning_materials.id | |
| rating | TINYINT | 1–5, wajib |
| is_recommended | BOOLEAN NULL | *migration baru di PBI-30*; wajib di form, NULL hanya untuk ulasan lama |
| review_text | TEXT NULL | |
| timestamps | | |
| | UNIQUE(`user_id`,`material_id`) | 1 ulasan per user per materi (edit, bukan tambah) |

**career_events**
| Kolom | Tipe | Catatan |
|---|---|---|
| id | BIGINT PK | |
| admin_id | FK → users.id | |
| title | VARCHAR(200) | |
| description | TEXT | |
| start_at, end_at | DATETIME | end_at > start_at |
| registration_closes_at | DATETIME NULL | batas pendaftaran, ≤ start_at |
| meeting_url | VARCHAR(2048) | link Zoom/GMeet |
| platform | ENUM(`zoom`,`google_meet`,`other`) | |
| capacity | INT NULL | NULL = tanpa batas |
| checkin_code, checkout_code | VARCHAR NULL | kode presensi, ter-hash |
| checkin_window_minutes, checkout_window_minutes | SMALLINT | default 15 dan 10 |
| status | ENUM(`draft`,`published`,`cancelled`,`completed`) | hanya `published` yang bisa didaftar |
| category | ENUM(`hardskill`,`softskill`) NULL | **[ASUMSI — mockup riwayat kegiatan punya kolom Kategori]** |
| thumbnail_url | VARCHAR(2048) NULL | **[ASUMSI — mockup ada kolom Sampul]** |
| timestamps, deleted_at | | soft delete |

**event_registrations** — `id`, `user_id` FK, `event_id` FK, `status` ENUM(`registered`,`cancelled`,`attended`,`absent`), `registered_at` DATETIME, `joined_at`, `checked_in_at`, `checked_out_at`, `cancelled_at` (DATETIME NULL); UNIQUE(`user_id`,`event_id`)

**articles**
| Kolom | Tipe | Catatan |
|---|---|---|
| id | BIGINT PK | |
| super_admin_id | FK → users.id | |
| title | VARCHAR(200) | |
| slug | VARCHAR(220) UNIQUE | auto dari title |
| excerpt | TEXT NULL | |
| content | LONGTEXT | |
| cover_image_url | VARCHAR(2048) NULL | |
| status | ENUM(`draft`,`published`) | |
| published_at | DATETIME NULL | diisi saat publish |
| timestamps | | |

**hero_sections** — `id`, `super_admin_id` FK, `title` VARCHAR(200), `subtitle` TEXT NULL, `image_url` VARCHAR(2048), `target_url` VARCHAR(2048) NULL, `is_active` BOOLEAN, timestamps

**testimonials** — *tidak ada di ERD, dibutuhkan FR-10 / PBI-30–31* **[ASUMSI]**
`id`, `user_id` FK, `content` TEXT, `rating` TINYINT NULL (1–5), `is_visible` BOOLEAN, timestamps
Tambahan *(migration baru di PBI-30)*: `status` ENUM(`pending`,`approved`,`rejected`) default `pending`, `reviewed_at` DATETIME NULL, `reviewed_by` FK → users.id NULL; default `is_visible` menjadi false. Tampil di landing hanya bila `approved` dan `is_visible`.

**password_reset_tokens**, **sessions**, dll. — bawaan Laravel.

### 6.2 Relasi Eloquent
- `User` hasOne `UserProfile`; hasMany `LearningMaterial` (admin_id), `Quiz` (created_by), `CareerEvent` (admin_id), `QuizAttempt`, `LearningReview`, `EventRegistration`, `Article`, `HeroSection`, `Testimonial`.
- `Course` belongsTo `User` (admin_id), hasMany `LearningMaterial` (urut sort_order).
- `LearningMaterial` belongsTo `Course`; hasMany `Quiz`, `LearningReview`, `MaterialProgress`; accessor `averageRating`, `reviewsCount`.
- `Quiz` hasMany `Question` (ordered by sort_order), `QuizAttempt`; belongsTo `LearningMaterial` (nullable).
- `Question` hasMany `AnswerOption`.
- `QuizAttempt` hasMany `QuizAnswer`; method `calculateScore()`.
- `CareerEvent` hasMany `EventRegistration`; belongsToMany `User` via registrations; accessor `remainingSeats`.

### 6.3 Seeder
- `RoleUserSeeder`: 1 super admin (`superadmin@abislulus.test` / `password`), 2 admin, 5 user, semua dengan profil.
- `ContentSeeder` (dev only): 6 materi, 2 kuis × 5 soal × 4 opsi, 4 event, 3 artikel, 1 hero aktif, beberapa review & testimoni.

---

## 7. Spesifikasi Fitur (per Product Backlog Item)

Format: **PBI — user story** → kriteria penerimaan (AC). FR = Functional Requirement di proposal.

### F1. Autentikasi (FR-01) — Kolektif
**PBI-01 Registrasi** — Sebagai lulusan baru, saya ingin mendaftar dengan data diri & email agar bisa mengakses program.
- Form: nama lengkap, email, password, konfirmasi password.
- Validasi: semua wajib, email format valid & unik, password min 8 karakter & cocok dengan konfirmasi.
- Akun baru otomatis `role=user`, `status=active`, dan baris `user_profiles` kosong dibuat.
- Sukses → auto login → redirect ke halaman profil dengan pesan "Lengkapi profilmu".
- Tidak ada pilihan role di form (admin tidak bisa daftar sendiri).

**PBI-02 Login** — Sebagai user/admin/super admin, saya ingin login agar dapat mengakses fitur sesuai hak akses.
- Form: email, password, "Ingat saya", link "Lupa password?", link "Daftar sekarang".
- Gagal → pesan "Email atau password salah" (tanpa membedakan mana yang salah).
- `status=inactive` → ditolak dengan pesan khusus.
- Redirect setelah login: `user` → `/` (beranda), `admin` → `/admin/dashboard`, `super_admin` → `/super-admin/dashboard`.
- Logout tersedia di dropdown avatar navbar.
- Rate limit percobaan login (bawaan Laravel throttle).

**PBI-03 Lupa Password**
- Input email → kirim link reset (token, kedaluwarsa 60 menit). Respons sama baik email terdaftar maupun tidak.
- Halaman reset: password baru + konfirmasi → sukses → redirect login dengan pesan.

### F2. Profil & Riwayat Pengguna (FR-03, UC-02) — Fulca
**PBI-04 Melengkapi profil** — Halaman `/profil`, layout sidebar (avatar, menu: Profil · Aktivitas E-Learning · Aktivitas Kegiatan) + form.
- Field: nama lengkap, tanggal lahir, gender, No. HP/WA, alamat domisili, status (Pelajar SMA/SMK / Mahasiswa / Fresh Graduate), institusi, tahun lulus, bio, link CV/LinkedIn, foto profil.
- Wajib: nama, No. HP, status. Lainnya opsional. No. HP hanya angka/+, 10–15 digit; URL valid; foto jpg/png ≤ 2 MB.
- Tombol "Simpan Perubahan" → flash sukses. Error validasi tampil di bawah field.

**PBI-05 Mengedit profil** — Form yang sama terisi data lama; perubahan tersimpan & langsung tampil. Opsional: ubah password (password lama wajib).

**PBI-06 Riwayat aktivitas E-Learning & hasil kuis**
- Tab **Aktivitas E-Learning**: tabel thumbnail, judul materi, judul kuis (link ke kuis), nilai kuis terakhir, tanggal. *(Tanpa kolom "Unduh Sertifikat".)*
- Tab **Aktivitas Kegiatan**: tabel sampul, judul kegiatan, kategori, tanggal, status pendaftaran, status kehadiran. Saat ini baris event terdaftar memuat tombol "Buka Link" berisi link meeting; prompt U2 menggantinya dengan "Gabung Sesi".
- Empty state: "Belum ada riwayat aktivitas".
- Catatan dependensi: data kuis & pendaftaran event baru ada di Sprint 2 → di Sprint 1 bangun halamannya + empty state; query otomatis terisi setelah fitur kuis/event selesai.

### F3. Profil & Riwayat Admin (FR-04, UC-03) — Fakhri
**PBI-07 Melengkapi profil admin**, **PBI-08 Mengedit profil admin** — sama seperti F2 tetapi di panel admin (`/admin/profil`), field: nama, No. HP, institusi/komunitas, bio, foto.
**PBI-09 Riwayat aktivitas admin** — halaman `/admin/riwayat` berisi tiga tab: materi E-Learning, kuis, dan event yang **dibuat oleh admin ini**, dengan tanggal dibuat/diubah dan tombol aksi cepat (edit) ke masing-masing. Empty state bila belum ada.

### F4. Manajemen E-Learning (FR-05, UC-04) — Aqeel
**PBI-10 Tambah materi** — Form: judul, deskripsi, link video, thumbnail (upload/URL), status publish. Validasi: judul ≤ 200, deskripsi wajib, link video URL valid.
**PBI-11 Daftar materi (admin)** — Halaman "Manajemen E-Learning": tabel (checkbox, thumbnail, judul, pembuat, tanggal unggah, aksi lihat/edit/hapus), tombol "+ Tambah Materi Baru", pencarian by judul, pagination.
**PBI-12 Edit materi** — Form terisi data lama (judul, deskripsi, link video, thumbnail, publish).
**PBI-13 Hapus materi** — Modal konfirmasi; batal → tidak terjadi apa-apa. Soft delete: ulasan, kuis, dan progres tetap tersimpan untuk riwayat pengguna.

Sisi user (dibutuhkan agar fitur bisa didemokan):
- `/e-learning`: daftar kursus (lihat F10), ditambah "Materi Lainnya" untuk materi lama tanpa kursus.
- `/e-learning/{id}`: video embed, judul, tombol **"Mulai Kuis"** (jika ada kuis), deskripsi materi, rating rata-rata + daftar ulasan, form rating/ulasan (jika login).
- Materi bisa dilihat tamu; kuis & ulasan butuh login **[ASUMSI]**.

### F5. Manajemen Kuis (FR-06, UC-05) — Fakhri, Sprint 2
**PBI-14 Tambah kuis** — Sebagai admin, saya ingin membuat kuis beserta soal dan kunci jawabannya, agar pemahaman pengguna terhadap konten E-Learning dapat diuji.
- Pilih materi (wajib; admin hanya materi miliknya, super admin semua), judul, deskripsi, lalu soal dinamis (tambah/hapus soal & opsi via JS) dan 1 kunci per soal.
- Validasi: ≥ 1 soal, 2–6 opsi per soal, tepat 1 benar. Satu materi maksimal 1 kuis aktif **[ASUMSI]**, karena halaman materi hanya menampilkan satu tombol "Mulai Kuis".
- Kuis, soal, dan opsi disimpan dalam satu DB transaction.

**PBI-15 Lihat kuis** — Sebagai admin, saya ingin melihat kuis, agar soal tetap akurat dan relevan.
- Daftar (judul, materi, jumlah soal, jumlah percobaan, tanggal, aksi), pencarian, pagination. Detail menampilkan soal, opsi, kunci, dan statistik nilai.
- Admin hanya melihat kuis miliknya; super admin semua.

**PBI-16 Update kuis** — Sebagai admin, saya ingin mengedit kuis, agar soal yang tidak sesuai menjadi sesuai dan relevan.
- **Nilai dan jawaban percobaan lama tidak boleh berubah.** Soal yang sudah pernah dijawab lalu diubah/dihapus di-soft-delete dan diganti baris baru, karena menghapusnya permanen ikut menghapus `quiz_answers`.

**PBI-17 Hapus kuis** — Sebagai admin, saya ingin menghapus kuis, agar kuis yang tidak diperlukan tidak lagi tersedia.
- Modal konfirmasi, soft delete. Soal, percobaan, dan nilai tetap ada di riwayat pengguna.

Sisi user (belum punya PBI, lihat §10.3 — prompt F1 & F2):
- Semua soal dalam satu halaman (radio), tombol "Kembali ke Materi" & "Submit Quiz". Kuis terkunci sampai video selesai ditonton.
- Submit → `quiz_attempts` + `quiz_answers` dalam satu DB transaction → halaman hasil: **skor, jumlah benar, jumlah salah**, ringkasan per soal. Boleh diulang.

### F6. Manajemen Karir Webinar (FR-07, UC-06) — Fulca, Sprint 2
**PBI-18 Tambah webinar** — Sebagai admin, saya ingin membuat kegiatan karir webinar, agar pengguna dapat mengikuti kegiatan karir webinar.
- Form: judul, deskripsi, kategori, sampul (upload/URL), mulai & selesai, batas pendaftaran, platform, link meeting, kuota (kosong = tanpa batas), status draf/dipublikasikan.

**PBI-19 Lihat webinar** — Sebagai admin, saya ingin melihat kegiatan karir webinar, agar informasinya selalu sesuai.
- Daftar dengan pencarian, filter kategori & status; detail; daftar peserta. Admin hanya melihat miliknya; super admin semua.

**PBI-20 Update webinar** — Sebagai admin, saya ingin mengedit konten karir webinar, agar isi konten yang tidak sesuai menjadi sesuai dan relevan.
- Termasuk link meeting dan status. Kuota tidak boleh di bawah jumlah pendaftar aktif.

**PBI-21 Hapus webinar** — Sebagai admin, saya ingin menghapus kegiatan karir webinar, agar kegiatan yang batal atau selesai tidak ditampilkan.
- Modal konfirmasi, soft delete. Kegiatan yang belum selesai dan masih punya pendaftar aktif harus diubah ke status Dibatalkan dulu **[ASUMSI]**. Riwayat pendaftar tetap ada.

Sisi user (belum punya PBI, lihat §10.3 — prompt U0–U4):
- `/kegiatan` (daftar event published mendatang) dan `/kegiatan/{event}` (detail, sisa kuota, tombol "Daftar").
- Daftar: login, event `published`, belum mulai, belum lewat batas pendaftaran, kuota tersedia. Bisa dibatalkan sebelum mulai.
- **Link meeting tidak pernah ditampilkan di HTML pengguna**; akses lewat tombol "Gabung Sesi" bagi peserta terdaftar.

### F7. Manajemen Landing Page (FR-08, UC-07) — Oktavia
**PBI-22 Tambah hero & artikel** — Hero: judul, subjudul, gambar (upload), target URL, aktif. Artikel: judul, slug otomatis, ringkasan, konten (textarea; editor WYSIWYG opsional), cover, status draft/published.
**PBI-23 Lihat hero & artikel** — daftar di panel Super Admin + pratinjau; di landing publik tampil hero aktif (carousel jika >1) dan 3–6 artikel terbaru berstatus published.
**PBI-24 Ubah hero & artikel** — form terisi data lama; ganti gambar menghapus file lama dari storage.
**PBI-25 Hapus hero & artikel** — modal konfirmasi; file gambar ikut dihapus.

Landing page publik `/` berisi: navbar, hero, highlight layanan (E-Learning & Career Mentoring), materi populer, event mendatang, artikel terbaru, testimoni, footer. Halaman `/artikel` & `/artikel/{slug}`.

### F8. Manajemen Akun Admin (FR-11, UC-08) — Oktavia, Sprint 2
**PBI-26 Tambah akun admin** — Sebagai super admin, saya ingin membuat akun admin, agar ada pengelola yang dapat mengelola konten platform.
- Form nama, email, password + konfirmasi. Role selalu `admin`, status `active`, dan baris `user_profiles` kosong ikut dibuat.

**PBI-27 Lihat akun admin** — Sebagai super admin, saya ingin melihat daftar akun admin, agar dapat memantau pengelola platform.
- Tabel nama, email, organisasi, status, jumlah konten, tanggal dibuat; pencarian & filter status; halaman detail. Hanya akun ber-role `admin` (ID lain → 404).

**PBI-28 Update akun admin** — Sebagai super admin, saya ingin mengubah data akun admin, agar data pengelola selalu mutakhir.
- Nama, email, status aktif/nonaktif, reset password (opsional). Akun nonaktif langsung kehilangan akses; kontennya tetap tampil.

**PBI-29 Hapus akun admin** — Sebagai super admin, saya ingin menghapus akun admin, agar akses admin yang tidak lagi diperlukan dapat dicabut.
- Modal konfirmasi. Kursus, materi, kuis, dan event milik admin (termasuk yang sudah di-soft-delete) dipindahkan ke super admin yang menghapus, lalu akun dihapus, dalam satu DB transaction **[ASUMSI]**.

### F9. Testimoni dan Ulasan (FR-09, FR-10, UC-09) — Aqeel, Sprint 2
**PBI-30 Tambah ulasan** — Sebagai pengguna, saya ingin memberikan rekomendasi kepada pengguna lain dalam ulasan terhadap layanan pada website AbisLulus, agar pengguna lain dapat melihat testimoni yang diberikan oleh pengguna lain.
- **Bagian A, ulasan video:** di detail materi, rating 1–5 (wajib), "Apakah kamu merekomendasikan materi ini?" Ya/Tidak (wajib), teks (opsional, ≤ 1000). Satu ulasan per user per materi, bisa diedit. Syarat: video selesai ditonton, dan kuis sudah dikerjakan bila ada.
- **Bagian B, testimoni layanan:** rating 1–5 dan isi 20–500 karakter, satu per user, bisa diedit. Syarat **[ASUMSI]**: menyelesaikan ≥ 1 materi atau hadir penuh di ≥ 1 kegiatan. Testimoni baru/diedit berstatus `pending`.

**PBI-31 Lihat testimoni** — Sebagai pengguna, saya ingin melihat hasil testimoni layanan pada website AbisLulus, agar pengguna lain mengetahui cerita dan pengalaman yang saya rasakan.
- Section testimoni di landing page: nama, foto, status pendidikan, rating, isi; maksimal 6 **[ASUMSI]**.
- Super Admin memilih testimoni yang tampil (setujui, sembunyikan, tolak).
- Rata-rata rating dan daftar ulasan materi tetap tampil di detail materi.

**PBI-32 Lihat materi berdasarkan hasil rekomendasi pengguna lain** — Sebagai pengguna, saya tertarik mengakses materi pembelajaran yang direkomendasikan oleh pengguna lain berdasarkan ulasan yang mereka isi pada video.
- Urutan: jumlah "Ya, merekomendasikan" terbanyak → rata-rata rating → terbaru. Hanya materi yang tampil publik dan punya ≥ 1 rekomendasi.
- Tampil di landing page (menggantikan placeholder "Materi Populer") dan di halaman `/e-learning/rekomendasi`.

> Ulasan untuk kegiatan dan master opsi feedback belum punya PBI; lihat §10.3 (T1).

### F10. Manajemen Jenis Kursus — Aqeel, Sprint 2 ✅ sudah ada di `main` (commit `194e0bd`)
**PBI-33 Tambah jenis kursus** — Sebagai admin, saya ingin membuat jenis kursus yang berisikan list video e-learning sesuai jenis kursus yang dipilih oleh pengguna, agar tidak tercampur dengan list video e-learning lainnya.
- Form: judul, deskripsi, thumbnail, status publish. Form materi wajib memilih kursus.

**PBI-34 Lihat kursus** — Sebagai pengguna, saya ingin melihat jenis-jenis kursus yang ada untuk memilih daftar list video e-learning, agar daftar yang muncul sesuai dengan pilihan.
- `/e-learning` menampilkan kursus published; `/e-learning/kursus/{slug}` menampilkan videonya berurutan. Draf/terhapus → 404. Admin punya daftar di `/admin/courses`.

**PBI-35 Update kursus** — Sebagai admin, saya ingin mengubah jenis kursus, agar jenis kursus yang tidak sesuai dapat terubah.
- Admin hanya miliknya; slug tetap.

**PBI-36 Hapus kursus** — Sebagai admin, saya ingin menghapus jenis kursus, agar jenis kursus yang tidak diperlukan terhapus.
- Modal konfirmasi, soft delete; ditolak bila masih punya materi aktif.

### F11. Dashboard (FR-02) — Kolektif, Sprint 2
**PBI-37 Lihat dashboard admin** — Sebagai admin, saya ingin melihat dashboard yang berisi rangkuman data dari jumlah akun pengguna & admin, serta jumlah e-learning & kegiatan karir webinar.
- Empat kartu angka se-platform sesuai user story, ditambah ringkasan "Konten Saya" **[ASUMSI]**.

**PBI-38 Lihat dashboard super admin** — Sebagai super admin, saya ingin melihat dashboard yang berisi rangkuman data dari jumlah akun pengguna & admin, serta jumlah e-learning & kegiatan karir webinar.
- Empat kartu yang sama beserta rincian statusnya dan pintasan ke halaman pengelolaan.

### F12. Komunitas — Kolektif, Sprint 2 ✅ sudah ada di `main` (commit `314610f`)
**PBI-39 Lihat daftar komunitas dan akses bergabung** — Sebagai pengguna, saya tertarik memperluas koneksi dan menambah kesempatan baru dengan terhubung melalui akses komunitas, untuk itu saya perlu dapat mengakses daftar komunitas yang tersedia.
- `/komunitas`: kartu komunitas, pencarian, tombol "Gabung Komunitas" ke `join_url`. `/komunitas/{user}`: profil, kursus, kegiatan mendatang.
- Hanya admin aktif dengan `organization_type = komunitas`.

---

## 8. Informasi Arsitektur UI

### 8.1 Navbar publik/user
Logo AbisLulus · **Home** · **E-Learning** · **Kegiatan** · **Artikel** · **Komunitas** · **Tentang Kami** · (tamu: tombol Masuk / Daftar | login: avatar dropdown → Profil, Riwayat, Keluar)

### 8.2 Panel Admin & Super Admin
Layout sidebar kiri (avatar + menu) + konten kanan, tabel bergaya card.
- Admin: Dashboard · Profil · Riwayat Aktivitas · Manajemen Kursus · Manajemen E-Learning · Manajemen Kuis · Manajemen Kegiatan
- Super Admin: semua menu Admin + Manajemen Akun Admin · Hero Section · Artikel · Testimoni

### 8.3 Gaya visual (dari mockup)
- Latar putih/abu muda, kartu putih rounded + shadow halus, aksen **biru** (`#2563EB`-ish) untuk tombol utama.
- Font sans-serif modern (mis. Poppins/Inter via Google Fonts).
- Aksi tabel: ikon lingkaran — lihat (biru), edit (hijau), hapus (merah).
- Login: ilustrasi di kiri, form di kanan. Responsif hingga layar smartphone.

### 8.4 Peta Route

```
# Publik
GET  /                          landing
GET  /e-learning                daftar kursus + materi tanpa kursus
GET  /e-learning/rekomendasi    materi rekomendasi pengguna (baru, PBI-32; daftarkan sebelum {material})
GET  /e-learning/kursus/{slug}  detail kursus
GET  /e-learning/{material}     detail materi
GET  /kegiatan                  daftar event
GET  /kegiatan/{event}          detail event
GET  /artikel, /artikel/{slug}
GET  /komunitas, /komunitas/{user}
GET  /tentang

# Guest
GET|POST /register, /login
GET|POST /forgot-password, /reset-password/{token}

# Auth + role:user
GET|PUT  /profil
GET      /profil/riwayat/e-learning
GET      /profil/riwayat/kegiatan
GET      /kuis/{quiz}                     kerjakan
POST     /kuis/{quiz}/submit
GET      /kuis/hasil/{attempt}
POST|PUT /e-learning/{material}/ulasan
POST     /kegiatan/{event}/daftar
DELETE   /kegiatan/{event}/daftar
GET      /profil/testimoni                (baru, PBI-30)
POST|PUT /testimoni
POST     /logout

# prefix /admin, role:admin,super_admin
dashboard · profil · riwayat
resource courses · resource materials · resource quizzes · resource events (+ /events/{event}/peserta)

# prefix /super-admin, role:super_admin
dashboard · resource admins · resource hero-sections · resource articles · testimonials (index, toggle visibility; setujui/tolak baru di PBI-31)
```

---

## 9. Kebutuhan Non-Fungsional

| ID | Aspek | Kriteria penerimaan |
|---|---|---|
| NFR-01 | Performance | Halaman utama termuat ≤ 3 detik pada koneksi normal (eager loading, hindari N+1, pagination) |
| NFR-02 | Security | Fitur terautentikasi wajib login; data akun tidak bisa diakses user lain; CSRF aktif; password di-hash; validasi semua input; escape output Blade (`{{ }}`) |
| NFR-03 | Reliability | Login, E-Learning, kuis, dan pendaftaran event berjalan tanpa error pada penggunaan normal; operasi multi-tabel pakai DB transaction |
| NFR-04 | Usability | Layanan utama bisa ditemukan & dipakai tanpa panduan; pesan error berbahasa Indonesia yang jelas |
| NFR-05 | Scalability | Tetap berjalan saat data user/materi/kuis/event bertambah (index FK, pagination) |
| NFR-06 | Compliance | Data pribadi hanya dipakai sesuai kebutuhan layanan; tidak ditampilkan publik kecuali nama & avatar di ulasan/testimoni |

---

## 10. Rencana Sprint

### Sprint 1 — fondasi (29 Okt – 16 Nov 2026, batas akhir 18 Nov)
Objektif: autentikasi, e-learning, profil & riwayat (user & admin), landing page.

| Minggu | Kolektif | Aqeel (E-Learning) | Fakhri (Profil Admin) | Fulca (Profil User) | Oktavia (Landing Page) |
|---|---|---|---|---|---|
| 1 · 29 Okt–4 Nov | PBI-01 Registrasi | PBI-10, PBI-11 | PBI-07 | PBI-04 | PBI-22, PBI-23 |
| 2 · 5–11 Nov | PBI-02 Login | PBI-12 | PBI-08 | PBI-05 | PBI-24 |
| 3 · 12–16 Nov | PBI-03 Lupa Password | PBI-13 | PBI-09 | PBI-06 | PBI-25 |

**Tugas fondasi (kerjakan paling awal, prasyarat semua fitur):** inisialisasi project Laravel + Bootstrap, **semua migration dari §6 sekaligus**, model + relasi, enum, middleware role, layout Blade (publik, panel admin), seeder super admin. Dengan begitu PBI-06 dan PBI-09 bisa langsung membaca tabel kuis/event walau fiturnya belum dibuat.

### Sprint 2 — fitur lanjutan (3–23 Des 2026)
Objektif: testimoni & ulasan, jenis kursus, kuis, karir webinar, akun admin, dashboard super admin, dashboard admin, komunitas.

#### 10.1 Jadwal sesuai Sprint Planning 2
| Pekan | Aqeel | Fakhri (Kuis) | Fulca (Webinar) | Oktavia (Akun Admin) | Kolektif |
|---|---|---|---|---|---|
| 1 · 3–9 Des | PBI-33, 34, 35, 36 ✅ | PBI-14 | PBI-18 | PBI-26 | — |
| 2 · 10–16 Des | *(kosong di planning)* | PBI-15, 16 | PBI-19, 20 | PBI-27, 28 | PBI-39 ✅ |
| 3 · 17–23 Des | PBI-30, 31, 32 | PBI-17 | PBI-21 | PBI-29 | PBI-37, 38 |

✅ = kodenya sudah ada di `main`; tinggal verifikasi, test plan, dan Jira.

#### 10.2 Dependensi penting
- PBI-30 butuh progres video (A1) dan pengerjaan kuis (F1). Tanpa A1, tidak ada pengguna yang memenuhi syarat mengisi ulasan.
- PBI-31 butuh PBI-30 bagian B; PBI-32 butuh PBI-30 bagian A.
- PBI-21 butuh aturan pendaftar aktif; pendaftaran user (U1) sebaiknya sudah ada untuk demo.

#### 10.3 Pekerjaan pendukung tanpa PBI di Sprint Planning 2
Berasal dari dokumen "Langkah Kerja Sprint 2". Jadwal dan pemilik adalah **usulan**.
| Kode | Isi | Usulan pemilik | Usulan pekan |
|---|---|---|---|
| L4 | Lupa password via Mailtrap | Siapa saja | 1 |
| A1 | Progres video & pencegahan skip | Aqeel | 2 (mengisi pekan kosong) |
| F1 | Pengguna mengerjakan kuis, terkunci sampai video selesai | Fakhri | 2 |
| U0, U1 | Halaman publik kegiatan; pendaftaran & pembatalan | Fulca | 2 |
| F2 | Riwayat percobaan kuis | Fakhri | 3 |
| U2, U3, U4 | Gabung sesi aman, presensi, kegiatan terdekat | Fulca | 3 |
| T1 | Master opsi feedback & ulasan kegiatan | Aqeel | bila waktu cukup |

Aturan Scrum dari dosen: tiap anggota minimal 1 fitur ≥ 3 PBI, tidak ada pekan kosong per anggota, semua PBI dipindah ke Jira (assignee, tanggal, user story, mockup), daily report di Slack.

---

## 11. Definition of Done (per PBI)
- [ ] Semua AC di §7 terpenuhi dan dicoba manual di Chrome (desktop + mobile view).
- [ ] Validasi & pesan error berjalan; akses peran yang salah ditolak (403/redirect).
- [ ] Tidak ada error di log Laravel; tidak ada query N+1 yang jelas.
- [ ] Ada Feature Test minimal untuk alur sukses + satu alur gagal (`php artisan test`) **[ASUMSI — disarankan]**.
- [ ] Kode di-push ke branch fitur, PR ke `main`/`develop`, issue Jira dipindah ke Done.
- [ ] Black Box Test case dicatat (input, langkah, hasil harapan, hasil aktual).

---

## 12. Isu & Inkonsistensi di Dokumen Sumber (perlu diputuskan tim)

### 12.1 Pemetaan nomor PBI versi 1 → versi 2
| Isi | Nomor lama (PRD v1) | Nomor sekarang (Sprint Planning 2) |
|---|---|---|
| Beri rating/ulasan materi | PBI-30 | PBI-30 bagian A |
| Lihat rating materi | PBI-31 | PBI-31 (pendamping) |
| Beri testimoni | PBI-32 | PBI-30 bagian B |
| Lihat testimoni | PBI-33 | PBI-31 |
| Dashboard super admin | PBI-34 | PBI-38 |
| Materi rekomendasi | — | PBI-32 |
| Jenis kursus | — | PBI-33–36 |
| Dashboard admin | tanpa nomor | PBI-37 |
| Komunitas | — | PBI-39 |

Komentar `TODO` di controller placeholder masih memakai nomor lama; abaikan nomornya dan ikuti tabel ini.

### 12.2 Isu Sprint Planning 2
1. **PBI-35 bentrok.** Test plan Kolektif (TC.Auth.025–027) memakai PBI-35 untuk Logout, sedangkan Sprint Planning 2 memakainya untuk Update Kursus. Usulan: Logout menjadi PBI-40.
2. **Catatan batas "18 November 2026"** di Sprint Planning 2 adalah sisa Sprint 1; semua tanggal PBI-nya 3–23 Desember 2026.
3. **Aqeel tidak punya PBI pada 10–16 Des**, padahal planning mensyaratkan tidak ada pekan kosong. Usulan: A1 dijadikan PBI untuk pekan itu.
4. **Sisi pengguna untuk kuis dan webinar tidak punya PBI** (§10.3). Tanpa itu, kuis dan webinar buatan admin belum bisa dipakai pengguna.
5. "Daftar Komunitas" (PBI-39) ada di tabel tetapi tidak disebut di daftar objektif.

### 12.3 Isu dokumen lama
1. **Penomoran PBI di Tabel 28 & 29 proposal tidak cocok** dengan Product Backlog (menyebut PBI-35–41 yang tidak ada). PRD ini memakai **Sprint Planning #1** untuk Sprint 1 dan **Sprint Planning #2** untuk Sprint 2.
2. **FR di skenario use case salah rujuk** (mis. UC-04 → FR-03, UC-07 → FR-09). Rujukan yang benar ada di §7.
3. **Testimoni (FR-10)** tidak punya tabel di ERD → ditambahkan tabel `testimonials`.
4. **Pendaftaran event oleh user** ada di ruang lingkup tapi tidak punya PBI → masih belum punya PBI di Sprint Planning 2 (§12.2).
5. **Rating kegiatan** ada di ruang lingkup tapi tidak di backlog/ERD → stretch goal.
6. Mockup memuat **sertifikat, Lowongan Freelance, Softskills** yang di luar lingkup → tidak dibangun.
7. Field profil di mockup (tgl lahir, gender, alamat, LinkedIn) tidak ada di ERD → ditambahkan ke `user_profiles`.
8. Proposal §4.3 menyebut "Bursa Talenta" — salah nama, yang benar AbisLulus.

---

## 13. Panduan untuk AI Coding Agent (Vibecoding)

Tempel bagian ini (atau seluruh file) ke agent di awal sesi.

**Aturan kerja**
1. Baca PRD ini dulu. Jangan bangun apa pun yang ada di §3.2 (di luar lingkup).
2. Kerjakan **satu PBI per sesi/prompt**. Setelah selesai, sebutkan file yang diubah dan cara mengetesnya.
3. Ikuti skema §6 persis (nama tabel/kolom). Kolom bertanda "migration baru di PBI-xx" dibuat saat PBI itu dikerjakan; selain itu tanyakan dulu.
4. Gunakan Blade + Bootstrap 5, FormRequest, Policy, middleware `role`. Jangan tambah framework frontend (React/Vue/Tailwind/Livewire) kecuali diminta.
5. UI berbahasa Indonesia; kode & nama variabel bahasa Inggris.
6. Jika ada kode dari versi project lama, porting logikanya ke struktur ini, jangan menyalin mentah-mentah.
7. Jangan ubah migration yang sudah di-push; buat migration baru untuk perubahan.

**Prompt per PBI** — pakai `prompts-sprint2-pbi.md`. Fondasi (setup, migration dasar, middleware, layout) sudah selesai; jangan dibuat ulang.

**Format commit** — `SCRUM-xx PBI yy - Judul` (contoh `SCRUM-10 PBI 07 - Lengkapi Profile (Admin)`).
**Branch** — `<Nama>_Sprint2` per anggota, lalu Pull Request.

---

## 14. Tim

| Nama | NIM | Fitur Sprint 1 | Fitur Sprint 2 |
|---|---|---|---|
| Fulca Liya Rufaidah | 102022580003 | Profil & Riwayat (Pengguna) | Karir Webinar |
| Oktavia Rosa Laili | 102022580013 | Landing Page | Akun Admin |
| Muhammad Fakhri Abdullah | 102022580033 | Profil & Riwayat (Admin) | Kuis |
| Muhammad Aqeel Jabbar | 102022580052 | E-Learning | Testimoni & Ulasan, Jenis Kursus |
| Kolektif | — | Autentikasi | Dashboard Super Admin & Admin, Komunitas |