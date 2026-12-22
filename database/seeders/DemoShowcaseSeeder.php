<?php

namespace Database\Seeders;

use App\Enums\ArticleStatus;
use App\Enums\EducationLevel;
use App\Enums\EventCategory;
use App\Enums\EventPlatform;
use App\Enums\EventStatus;
use App\Enums\Gender;
use App\Enums\OrganizationType;
use App\Enums\RegistrationStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Article;
use App\Models\CareerEvent;
use App\Models\Course;
use App\Models\HeroSection;
use App\Models\LearningMaterial;
use App\Models\LearningReview;
use App\Models\MaterialProgress;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Data demo agar setiap fitur yang sudah dibangun terlihat bekerja: kuis terkunci/terbuka,
 * jawaban peserta, kuis terhapus, kegiatan penuh/ditutup/berlangsung/selesai, komunitas,
 * admin nonaktif, pagination artikel, dan lain-lain.
 *
 * Sengaja TIDAK dipanggil dari DatabaseSeeder agar data dasar PRD §6.3 (dan test yang
 * menghitungnya) tidak berubah. Jalankan setelah `php artisan migrate:fresh --seed`:
 *   php artisan db:seed --class=DemoShowcaseSeeder
 * Aman dijalankan ulang: semua data dicari dulu berdasarkan email/judul.
 */
class DemoShowcaseSeeder extends Seeder
{
    private const PASSWORD = 'password';

    public function run(): void
    {
        if (app()->isProduction()) {
            return;
        }

        $superAdmin = User::query()->where('role', UserRole::SuperAdmin)->orderBy('id')->first();
        $admin1 = User::query()->where('email', 'admin1@abislulus.test')->first();

        if (! $superAdmin || ! $admin1) {
            $this->command?->warn('Jalankan DatabaseSeeder dulu (php artisan migrate:fresh --seed).');

            return;
        }

        DB::transaction(function () use ($superAdmin, $admin1): void {
            $users = $this->seedUsers();
            $admin3 = $this->seedAdmins();

            $this->seedCourses($admin1, $admin3);
            $this->seedLearning($users);
            $this->seedQuizAttempts($users);
            $this->seedDeletedQuiz($admin1, $users);
            $this->seedEvents($admin1, $users);
            $this->seedReviews($users);
            $this->seedArticlesAndHero($superAdmin);
        });

        $this->command?->info('Data demo siap. Semua akun demo memakai password "'.self::PASSWORD.'".');
    }

    // --- Akun ---

    /**
     * user1–user5 dari RoleUserSeeder + user6–user8 (profil lengkap) + user9 (profil kosong).
     *
     * @return Collection<string, User> key = bagian lokal email, mis. "user1"
     */
    private function seedUsers(): Collection
    {
        $new = [
            ['Agus Firmansyah', 'user6@abislulus.test', Gender::Male, EducationLevel::FreshGraduate, 'SMKN 2 Bandung', 2025],
            ['Nadia Kartika', 'user7@abislulus.test', Gender::Female, EducationLevel::CollegeStudent, 'Universitas Padjadjaran', 2027],
            ['Fajar Nugroho', 'user8@abislulus.test', Gender::Male, EducationLevel::HighSchool, 'SMAN 5 Bandung', 2026],
        ];

        foreach ($new as $i => [$name, $email, $gender, $level, $institution, $year]) {
            $this->account($name, $email, UserRole::User, [
                'phone' => '08570000001'.$i,
                'gender' => $gender,
                'education_level' => $level,
                'institution' => $institution,
                'graduation_year' => $year,
                'birth_date' => now()->subYears(19 + $i)->format('Y-m-d'),
                'address' => 'Bandung, Jawa Barat',
            ]);
        }

        // Profil sengaja kosong: memperlihatkan alert "Lengkapi profilmu" & kuis terkunci.
        $this->account('Pengguna Baru', 'user9@abislulus.test', UserRole::User, []);

        return User::query()
            ->where('role', UserRole::User)
            ->where('email', 'like', 'user%@abislulus.test')
            ->get()
            ->keyBy(fn (User $user) => strstr($user->email, '@', true));
    }

    /**
     * admin3 = komunitas aktif (tampil di /komunitas), admin4 = organisasi nonaktif.
     */
    private function seedAdmins(): User
    {
        $admin3 = $this->account('Komunitas UI/UX Bandung', 'admin3@abislulus.test', UserRole::Admin, [
            'phone' => '081200000013',
            'institution' => 'Komunitas UI/UX Bandung',
            'organization_type' => OrganizationType::Community,
            'organization_name' => 'Komunitas UI/UX Bandung',
            'organization_description' => 'Ruang belajar desain antarmuka untuk pemula: kelas portofolio, review karya, dan berbagi info magang di bidang desain.',
            'bio' => 'Mentor desain produk dan pengelola komunitas.',
            'instagram_url' => 'https://instagram.com/uiuxbandung',
            'website_url' => 'https://uiuxbandung.id',
            'join_url' => 'https://chat.whatsapp.com/DemoUiUxBandung',
        ]);

        $admin4 = $this->account('Organisasi Karier Nusantara', 'admin4@abislulus.test', UserRole::Admin, [
            'phone' => '081200000014',
            'institution' => 'Organisasi Karier Nusantara',
            'organization_type' => OrganizationType::Organization,
            'organization_name' => 'Organisasi Karier Nusantara',
            'organization_description' => 'Akun contoh yang dinonaktifkan Super Admin.',
        ]);
        $admin4->forceFill(['status' => UserStatus::Inactive])->save();

        return $admin3;
    }

    /**
     * @param  array<string, mixed>  $profile
     */
    private function account(string $name, string $email, UserRole $role, array $profile): User
    {
        $user = User::query()->firstOrCreate(
            ['email' => $email],
            ['name' => $name, 'password' => self::PASSWORD, 'role' => $role],
        );

        if ($user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        if (! $user->profile()->exists()) {
            $user->profile()->create($profile);
        }

        return $user;
    }

    // --- Kursus & materi ---

    private function seedCourses(User $admin1, User $admin3): void
    {
        $course = Course::query()->firstOrCreate(
            ['title' => 'Karier Digital Kreatif'],
            [
                'admin_id' => $admin3->id,
                'description' => 'Mulai karier di bidang kreatif: dasar UI/UX, menyusun portofolio, dan presentasi karya ke rekruter.',
                'thumbnail_url' => 'https://picsum.photos/seed/abislulus-kursus-4/640/360',
                'is_published' => true,
            ],
        );

        $videos = [
            ['Dasar UI/UX untuk Pemula', 'Mengenal perbedaan UI dan UX, prinsip desain dasar, dan alat yang dipakai desainer pemula.', 812, true],
            ['Menyusun Portofolio Desain Pertama', 'Memilih karya, menulis studi kasus singkat, dan menata portofolio daring yang mudah dibaca rekruter.', 967, true],
            ['Presentasi Karya di Depan Rekruter', 'Materi masih disiapkan admin (draf) sehingga belum tampil di halaman publik.', 640, false],
        ];

        foreach ($videos as $i => [$title, $description, $duration, $published]) {
            LearningMaterial::query()->firstOrCreate(
                ['title' => $title],
                [
                    'admin_id' => $admin3->id,
                    'course_id' => $course->id,
                    'sort_order' => $i + 1,
                    'description' => $description,
                    'video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
                    'duration_seconds' => $duration,
                    'thumbnail_url' => 'https://picsum.photos/seed/abislulus-kreatif-'.($i + 1).'/640/360',
                    'is_published' => $published,
                ],
            );
        }

        // Kursus draf: tampil di panel admin, 404 di publik.
        $draft = Course::query()->firstOrCreate(
            ['title' => 'Persiapan Psikotes Kerja'],
            [
                'admin_id' => $admin1->id,
                'description' => 'Kursus yang masih disusun: latihan tes logika, numerik, dan kepribadian.',
                'thumbnail_url' => null,
                'is_published' => false,
            ],
        );

        LearningMaterial::query()
            ->where('title', 'Persiapan Psikotes Kerja')
            ->whereNull('course_id')
            ->update(['course_id' => $draft->id, 'sort_order' => 1]);
    }

    /**
     * Progres video. user1: kursus "Siap Kerja" selesai, "Skill Digital" setengah jalan.
     * user2–user8 menyelesaikan materi berkuis agar kuisnya terbuka. user9 tanpa progres.
     *
     * @param  Collection<string, User>  $users
     */
    private function seedLearning(Collection $users): void
    {
        $siapKerja = $this->courseMaterials('Siap Kerja: CV & Wawancara');
        $skillDigital = $this->courseMaterials('Skill Digital & Komunikasi Kantor');

        foreach ($siapKerja as $i => $material) {
            $this->progress($users['user1'], $material, true, now()->subDays(6 - $i));
        }

        if ($skillDigital->isNotEmpty()) {
            $this->progress($users['user1'], $skillDigital->first(), true, now()->subDays(2));
            $this->progress($users['user1'], $skillDigital->last(), false, now()->subHours(5), 0.35);
        }

        foreach (['user2', 'user3', 'user4', 'user5', 'user6', 'user7', 'user8'] as $u => $key) {
            foreach ($siapKerja as $i => $material) {
                $this->progress($users[$key], $material, true, now()->subDays(8 - $u)->subHours($i));
            }
        }

        // Materi Excel (kuis lama yang dihapus + kuis baru).
        $excel = $skillDigital->first();
        if ($excel) {
            $this->progress($users['user2'], $excel, true, now()->subDays(4));
        }
    }

    /**
     * @return Collection<int, LearningMaterial>
     */
    private function courseMaterials(string $courseTitle): Collection
    {
        return Course::query()->where('title', $courseTitle)->first()?->materials()->get() ?? collect();
    }

    private function progress(User $user, LearningMaterial $material, bool $completed, CarbonInterface $at, float $ratio = 1.0): void
    {
        $duration = $material->duration_seconds ?? 600;

        MaterialProgress::query()->updateOrCreate(
            ['user_id' => $user->id, 'material_id' => $material->id],
            [
                'max_watched_seconds' => $completed ? $duration : (int) round($duration * $ratio),
                'duration_seconds' => $material->duration_seconds,
                'completed_at' => $completed ? $at : null,
                'last_seen_at' => $at,
            ],
        );
    }

    // --- Kuis ---

    /**
     * Setiap baris: user => daftar percobaan; tiap percobaan = jumlah jawaban benar (dari 5 soal).
     *
     * @param  Collection<string, User>  $users
     */
    private function seedQuizAttempts(Collection $users): void
    {
        $plans = [
            'Kuis: Membuat CV yang Menarik' => [
                'user1' => [3, 5],
                'user2' => [4],
                'user3' => [2, 3, 5],
                'user4' => [1, 3],
                'user5' => [5],
                'user6' => [3],
                'user7' => [2],
                'user8' => [4, 5],
            ],
            'Kuis: Wawancara Kerja' => [
                'user1' => [4],
                'user2' => [5],
                'user3' => [3],
                'user4' => [2, 4],
                'user6' => [1],
                'user7' => [5],
            ],
        ];

        foreach ($plans as $title => $plan) {
            $quiz = Quiz::query()->where('title', $title)->first();
            if (! $quiz) {
                continue;
            }

            foreach ($plan as $key => $attempts) {
                // Idempoten: lewati percobaan yang jumlahnya sudah terpenuhi (termasuk dari seeder lain).
                $existing = $quiz->attempts()->where('user_id', $users[$key]->id)->count();

                foreach (array_slice($attempts, $existing, null, true) as $n => $correct) {
                    $this->attempt($users[$key], $quiz, $correct, now()->subDays(count($attempts) - $n)->subHours((int) substr($key, 4)));
                }
            }
        }
    }

    /**
     * Satu percobaan dengan jawaban per soal: $correct soal pertama dijawab benar, sisanya salah.
     * Skor = benar ÷ total × 100, sama seperti QuizController@submit.
     */
    private function attempt(User $user, Quiz $quiz, int $correct, CarbonInterface $completedAt): void
    {
        $startedAt = $completedAt->copy()->subMinutes(6);

        $questions = $quiz->questions()->with('options')->orderBy('sort_order')->get();
        $total = $questions->count();
        $correct = min($correct, $total);

        $attempt = QuizAttempt::query()->create([
            'user_id' => $user->id,
            'quiz_id' => $quiz->id,
            'score' => $total > 0 ? round($correct / $total * 100, 2) : 0,
            'correct_count' => $correct,
            'incorrect_count' => $total - $correct,
            'started_at' => $startedAt->copy()->startOfMinute(),
            'completed_at' => $completedAt->copy()->startOfMinute(),
        ]);

        foreach ($questions->values() as $i => $question) {
            /** @var Question $question */
            $option = $i < $correct
                ? $question->options->firstWhere('is_correct', true)
                : $question->options->firstWhere('is_correct', false);

            QuizAnswer::query()->create([
                'attempt_id' => $attempt->id,
                'question_id' => $question->id,
                'selected_option_id' => $option?->id,
                'is_correct' => (bool) $option?->is_correct,
                'answered_at' => $completedAt->copy()->startOfMinute(),
            ]);
        }
    }

    /**
     * Kuis lama pada materi Excel: dikerjakan lalu dihapus (soft delete); kemudian kuis baru dibuat.
     *
     * @param  Collection<string, User>  $users
     */
    private function seedDeletedQuiz(User $admin1, Collection $users): void
    {
        $excel = LearningMaterial::query()->where('title', 'Dasar Microsoft Excel untuk Dunia Kerja')->first();
        if (! $excel) {
            return;
        }

        $questions = [
            ['Rumus untuk menjumlahkan sel A1 sampai A5 adalah...', ['=SUM(A1:A5)', '=ADD(A1:A5)', '=TOTAL(A1-A5)', '=PLUS(A1:A5)'], 0],
            ['Fungsi untuk mencari data di tabel berdasarkan kolom pertama...', ['IF', 'VLOOKUP', 'COUNT', 'ROUND'], 1],
            ['Rumus rata-rata nilai B2 sampai B10 adalah...', ['=MEAN(B2:B10)', '=AVG(B2-B10)', '=AVERAGE(B2:B10)', '=MID(B2:B10)'], 2],
            ['Fitur untuk membuat grafik dari data tabel berada di menu...', ['Insert', 'Review', 'View', 'File'], 0],
            ['Fungsi IF digunakan untuk...', ['Mengurutkan data', 'Membuat kondisi benar/salah', 'Menghapus baris', 'Mencetak halaman'], 1],
        ];

        $old = Quiz::withTrashed()->where('title', 'Kuis Excel Dasar (Versi Lama)')->first();

        if (! $old) {
            $old = $this->quiz($excel, $admin1, 'Kuis Excel Dasar (Versi Lama)', 'Versi lama kuis Excel yang sudah diganti.', $questions);
            $this->attempt($users['user1'], $old, 3, now()->subDays(9));
            $this->attempt($users['user2'], $old, 5, now()->subDays(8));
            $old->delete();
        }

        if (! Quiz::query()->where('title', 'Kuis: Dasar Microsoft Excel')->exists()) {
            $new = $this->quiz($excel, $admin1, 'Kuis: Dasar Microsoft Excel', 'Kuis terbaru untuk materi Excel.', $questions);
            $this->attempt($users['user2'], $new, 4, now()->subDays(1));
        }
    }

    /**
     * @param  list<array{0: string, 1: list<string>, 2: int}>  $questions
     */
    private function quiz(LearningMaterial $material, User $admin, string $title, string $description, array $questions): Quiz
    {
        $quiz = Quiz::query()->create([
            'material_id' => $material->id,
            'created_by' => $admin->id,
            'title' => $title,
            'description' => $description,
        ]);

        foreach ($questions as $q => [$text, $options, $correctIndex]) {
            $question = $quiz->questions()->create(['question_text' => $text, 'sort_order' => $q + 1]);

            foreach ($options as $o => $optionText) {
                $question->options()->create([
                    'option_text' => $optionText,
                    'is_correct' => $o === $correctIndex,
                    'sort_order' => $o + 1,
                ]);
            }
        }

        return $quiz;
    }

    // --- Kegiatan ---

    /**
     * Berlangsung, penuh, pendaftaran ditutup, dan selesai dengan kehadiran campuran.
     *
     * @param  Collection<string, User>  $users
     */
    private function seedEvents(User $admin1, Collection $users): void
    {
        $ongoingStart = now()->subMinutes(30)->startOfMinute();
        $ongoing = $this->event($admin1, 'Live Q&A: Tanya Jawab Bersama HRD', EventCategory::Softskill, EventPlatform::Zoom, $ongoingStart, 120, 50, EventStatus::Published, 5);
        foreach (['user1', 'user2', 'user3', 'user4', 'user6', 'user7'] as $i => $key) {
            $this->registration($ongoing, $users[$key], [
                'registered_at' => $ongoingStart->copy()->subDays(3)->addHours($i),
                'joined_at' => $i < 3 ? $ongoingStart->copy()->addMinutes(2 + $i) : null,
            ]);
        }

        $fullStart = now()->addDays(3)->setTime(19, 0);
        $full = $this->event($admin1, 'Bootcamp Mini: Excel untuk Admin Kantor', EventCategory::Hardskill, EventPlatform::GoogleMeet, $fullStart, 120, 4, EventStatus::Published, 6);
        foreach (['user2', 'user3', 'user4', 'user5'] as $i => $key) {
            $this->registration($full, $users[$key], ['registered_at' => now()->subDays(2)->addHours($i)]);
        }

        $closedStart = now()->addDays(6)->setTime(16, 0);
        $closed = $this->event($admin1, 'Webinar: Tips Lolos Seleksi Magang', EventCategory::Hardskill, EventPlatform::Zoom, $closedStart, 90, 80, EventStatus::Published, 7);
        $closed->forceFill(['registration_closes_at' => now()->subHour()])->save();
        $this->registration($closed, $users['user1'], ['registered_at' => now()->subDays(1)]);

        $doneStart = now()->subDays(3)->setTime(19, 0);
        $done = $this->event($admin1, 'Kelas Karier: Membaca Peluang Kerja Digital', EventCategory::Hardskill, EventPlatform::Zoom, $doneStart, 120, 40, EventStatus::Completed, 8);
        $doneEnd = $doneStart->copy()->addHours(2);
        $attendance = [
            'user1' => ['checked_in_at' => $doneStart->copy()->addMinutes(3), 'checked_out_at' => $doneEnd->copy()->subMinutes(4)],
            'user6' => ['checked_in_at' => $doneStart->copy()->addMinutes(6), 'checked_out_at' => $doneEnd->copy()->subMinutes(2)],
            'user5' => ['status' => RegistrationStatus::Attended],
            'user2' => ['checked_in_at' => $doneStart->copy()->addMinutes(10)],
            'user3' => ['status' => RegistrationStatus::Absent],
            'user4' => ['status' => RegistrationStatus::Cancelled, 'cancelled_at' => $doneStart->copy()->subDays(1)],
            'user7' => [],
        ];
        foreach ($attendance as $key => $fields) {
            $this->registration($done, $users[$key], $fields + ['registered_at' => $doneStart->copy()->subDays(5)]);
        }
    }

    private function event(User $admin, string $title, EventCategory $category, EventPlatform $platform, CarbonInterface $start, int $minutes, ?int $capacity, EventStatus $status, int $seed): CareerEvent
    {
        return CareerEvent::query()->updateOrCreate(
            ['title' => $title],
            [
                'admin_id' => $admin->id,
                'description' => 'Kegiatan demo AbisLulus. Sesi daring gratis bersama praktisi untuk lulusan SMA/SMK dan fresh graduate.',
                'start_at' => $start,
                'end_at' => $start->copy()->addMinutes($minutes),
                'meeting_url' => $platform === EventPlatform::Zoom
                    ? 'https://zoom.us/j/98765432'.$seed
                    : 'https://meet.google.com/demo-abl-'.$seed,
                'platform' => $platform,
                'capacity' => $capacity,
                'status' => $status,
                'category' => $category,
                'thumbnail_url' => 'https://picsum.photos/seed/abislulus-event-'.$seed.'/640/360',
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    private function registration(CareerEvent $event, User $user, array $fields): void
    {
        $event->registrations()->updateOrCreate(
            ['user_id' => $user->id],
            $fields + ['status' => RegistrationStatus::Registered],
        );
    }

    // --- Ulasan, artikel, hero ---

    /**
     * @param  Collection<string, User>  $users
     */
    private function seedReviews(Collection $users): void
    {
        $reviews = [
            ['Cara Membuat CV yang Dilirik HRD', 'user6', 5, 'Template CV-nya langsung saya pakai untuk melamar.'],
            ['Cara Membuat CV yang Dilirik HRD', 'user7', 4, 'Penjelasannya runtut dan mudah diikuti.'],
            ['Persiapan Wawancara Kerja Pertama', 'user6', 5, 'Metode STAR-nya sangat membantu saat wawancara.'],
            ['Persiapan Wawancara Kerja Pertama', 'user8', 4, null],
            ['Dasar UI/UX untuk Pemula', 'user7', 5, 'Pas untuk yang baru mulai belajar desain.'],
        ];

        foreach ($reviews as [$title, $key, $rating, $text]) {
            $material = LearningMaterial::query()->where('title', $title)->first();
            if (! $material) {
                continue;
            }

            LearningReview::query()->firstOrCreate(
                ['user_id' => $users[$key]->id, 'material_id' => $material->id],
                ['rating' => $rating, 'review_text' => $text],
            );
        }
    }

    private function seedArticlesAndHero(User $superAdmin): void
    {
        $articles = [
            'Cara Menjawab "Ceritakan Tentang Dirimu" Saat Wawancara',
            'Menyusun Portofolio Walau Belum Punya Pengalaman Kerja',
            '7 Kesalahan Umum Saat Mengirim Lamaran Lewat Email',
            'Mengenal Jenis Psikotes yang Sering Dipakai Perusahaan',
            'Tips Bertahan di Bulan Pertama Bekerja',
            'Membangun Jaringan Profesional Sejak di Bangku Sekolah',
            'Magang atau Langsung Kerja? Pertimbangkan Hal Ini',
        ];

        foreach ($articles as $i => $title) {
            Article::query()->firstOrCreate(
                ['title' => $title],
                [
                    'super_admin_id' => $superAdmin->id,
                    'excerpt' => 'Panduan praktis untuk lulusan baru: '.mb_strtolower($title).'.',
                    'content' => "Artikel demo AbisLulus.\n\nBagian ini berisi panduan langkah demi langkah yang bisa langsung kamu praktikkan saat mempersiapkan karier.",
                    'cover_image_url' => 'https://picsum.photos/seed/abislulus-artikel-'.($i + 1).'/800/450',
                    'status' => ArticleStatus::Published,
                    'published_at' => now()->subDays(5 + $i),
                ],
            );
        }

        HeroSection::query()->firstOrCreate(
            ['title' => 'Gabung Komunitas Belajar Karier'],
            [
                'super_admin_id' => $superAdmin->id,
                'subtitle' => 'Hero nonaktif: hanya terlihat di panel Super Admin, tidak tampil di landing.',
                'image_url' => '/images/placeholders/hero-1.svg',
                'target_url' => '/komunitas',
                'is_active' => false,
            ],
        );
    }
}
