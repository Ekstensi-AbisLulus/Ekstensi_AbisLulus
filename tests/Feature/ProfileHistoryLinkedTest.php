<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\EventStatus;
use App\Enums\RegistrationStatus;
use App\Models\CareerEvent;
use App\Models\Course;
use App\Models\EventRegistration;
use App\Models\LearningMaterial;
use App\Models\MaterialProgress;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Riwayat user yang terhubung ke progres video (material_progress), kuis (quiz_attempts),
 * dan presensi kegiatan (event_registrations). Data diisi lewat factory karena
 * A1/F2/U3 belum ada; riwayat hanya membaca kolom-kolom P0.
 */
class ProfileHistoryLinkedTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_learning_history_shows_progress_grouped_by_course_with_latest_quiz_status(): void
    {
        $user = User::factory()->create();
        $course = Course::factory()->create(['title' => 'Kelas Persiapan Kerja']);
        $done = LearningMaterial::factory()->forCourse($course, 1)->create(['title' => 'Materi Selesai Ditonton', 'duration_seconds' => 600]);
        $watching = LearningMaterial::factory()->forCourse($course, 2)->create(['title' => 'Materi Setengah Jalan', 'duration_seconds' => 800]);
        $loose = LearningMaterial::factory()->create(['title' => 'Materi Lepas Tanpa Kelas']);

        MaterialProgress::factory()->completed()->create(['user_id' => $user->id, 'material_id' => $done->id, 'duration_seconds' => 600, 'last_seen_at' => now()->subHour()]);
        MaterialProgress::factory()->create(['user_id' => $user->id, 'material_id' => $watching->id, 'max_watched_seconds' => 200, 'duration_seconds' => 800, 'last_seen_at' => now()->subHours(2)]);
        MaterialProgress::factory()->create(['user_id' => $user->id, 'material_id' => $loose->id, 'last_seen_at' => now()->subDay()]);

        $quiz = Quiz::factory()->create(['material_id' => $done->id, 'title' => 'Kuis Materi Selesai']);
        $this->attempt($user, $quiz, 75);

        $response = $this->actingAs($user)->get(route('profile.history.elearning'))->assertOk();

        $response->assertSeeInOrder(['Kelas Persiapan Kerja', 'Materi Selesai Ditonton', 'Materi Setengah Jalan', 'Materi tanpa kursus', 'Materi Lepas Tanpa Kelas'])
            ->assertSee('100%')
            ->assertSee('25%')
            ->assertSee('Selesai')
            ->assertSee('Sedang ditonton')
            ->assertSee('class="badge text-bg-success">75</span>', false)
            ->assertSee('Kuis Materi Selesai')
            ->assertSee('Belum dikerjakan')
            ->assertSee(route('materials.show', $done))
            ->assertSee(route('materials.show', $watching))
            ->assertSee('Lanjutkan')
            ->assertDontSee('Konten sudah dihapus');
    }

    public function test_material_progress_percent_helper(): void
    {
        $material = LearningMaterial::factory()->create(['duration_seconds' => 1000]);

        $this->assertSame(100, MaterialProgress::factory()->completed()->make(['material_id' => $material->id])->percent());
        $this->assertSame(30, MaterialProgress::factory()->make(['material_id' => $material->id, 'max_watched_seconds' => 300, 'duration_seconds' => null])->percent());
        $this->assertSame(50, MaterialProgress::factory()->make(['material_id' => $material->id, 'max_watched_seconds' => 100, 'duration_seconds' => 200])->percent());
        $this->assertSame(100, MaterialProgress::factory()->make(['material_id' => $material->id, 'max_watched_seconds' => 500, 'duration_seconds' => 200])->percent());

        $material->update(['duration_seconds' => null]);
        $this->assertSame(0, MaterialProgress::factory()->make(['material_id' => $material->id, 'max_watched_seconds' => 100, 'duration_seconds' => null])->percent());
    }

    public function test_deleted_material_course_and_quiz_still_shown_with_label_and_without_link(): void
    {
        $user = User::factory()->create();
        $course = Course::factory()->create(['title' => 'Kelas Yang Dihapus']);
        $inDeletedCourse = LearningMaterial::factory()->forCourse($course)->create(['title' => 'Materi Dalam Kelas Terhapus']);
        $deletedMaterial = LearningMaterial::factory()->create(['title' => 'Materi Yang Dihapus']);
        $quiz = Quiz::factory()->create(['material_id' => $deletedMaterial->id, 'title' => 'Kuis Yang Dihapus']);

        MaterialProgress::factory()->create(['user_id' => $user->id, 'material_id' => $inDeletedCourse->id]);
        MaterialProgress::factory()->create(['user_id' => $user->id, 'material_id' => $deletedMaterial->id]);
        $this->attempt($user, $quiz, 55);

        $course->delete();
        $deletedMaterial->delete();
        $quiz->delete();

        $html = $this->actingAs($user)->get(route('profile.history.elearning'))
            ->assertOk()
            ->assertSee('Kelas Yang Dihapus')
            ->assertSee('Materi Dalam Kelas Terhapus')
            ->assertSee('Materi Yang Dihapus')
            ->assertSee('Kuis Yang Dihapus')
            ->assertSee('class="badge text-bg-warning">55</span>', false)
            ->assertDontSee(route('materials.show', $inDeletedCourse))
            ->assertDontSee(route('materials.show', $deletedMaterial))
            ->assertDontSee('Lanjutkan')
            ->getContent();

        // Kursus, materi, dan kuis yang terhapus masing-masing diberi label.
        $this->assertSame(3, substr_count($html, 'Konten sudah dihapus'));
    }

    public function test_deleted_event_still_shown_with_label_and_without_meeting_link(): void
    {
        $user = User::factory()->create();
        $event = $this->event('Webinar Yang Dihapus', now()->addDays(2));
        $event->registrations()->create(['user_id' => $user->id, 'status' => RegistrationStatus::Registered, 'registered_at' => now()]);
        $event->delete();

        $this->actingAs($user)->get(route('profile.history.events'))
            ->assertOk()
            ->assertSee('Webinar Yang Dihapus')
            ->assertSee('Konten sudah dihapus')
            ->assertDontSee('Buka Link')
            ->assertDontSee($event->meeting_url);
    }

    public function test_event_history_shows_registration_and_all_attendance_states(): void
    {
        $user = User::factory()->create();
        $past = now()->subDays(3);
        $future = now()->addDays(3);

        $cases = [
            ['Event Hadir Penuh', $past, ['status' => RegistrationStatus::Registered, 'checked_in_at' => $past, 'checked_out_at' => $past->copy()->addHour()], AttendanceStatus::Full],
            ['Event Status Hadir', $past, ['status' => RegistrationStatus::Attended], AttendanceStatus::Full],
            ['Event Tidak Lengkap', $past, ['status' => RegistrationStatus::Registered, 'checked_in_at' => $past], AttendanceStatus::Partial],
            ['Event Tidak Hadir', $past, ['status' => RegistrationStatus::Registered], AttendanceStatus::Absent],
            ['Event Status Absen', $past, ['status' => RegistrationStatus::Absent], AttendanceStatus::Absent],
            ['Event Dibatalkan', $future, ['status' => RegistrationStatus::Cancelled, 'cancelled_at' => now()], AttendanceStatus::Cancelled],
            ['Event Mendatang', $future, ['status' => RegistrationStatus::Registered], AttendanceStatus::Upcoming],
        ];

        foreach ($cases as [$title, $start, $attributes, $expected]) {
            $registration = $this->event($title, $start)->registrations()->create(
                ['user_id' => $user->id, 'registered_at' => now()->subWeek()] + $attributes,
            );
            $this->assertSame($expected, $registration->fresh()->attendanceStatus(), $title);
        }

        $response = $this->actingAs($user)->get(route('profile.history.events'))
            ->assertOk()
            ->assertSee('Pendaftaran')
            ->assertSee('Kehadiran');

        foreach (AttendanceStatus::cases() as $status) {
            $response->assertSee('dusk="attendance-status">'.$status->label().'</span>', false);
        }

        // Hanya event mendatang dengan status terdaftar yang punya tautan meeting.
        $this->assertSame(1, substr_count($response->getContent(), 'dusk="meeting-link"'));
    }

    public function test_summary_counts_only_own_activity_including_deleted_content(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $materials = LearningMaterial::factory()->count(3)->create();
        MaterialProgress::factory()->completed()->create(['user_id' => $user->id, 'material_id' => $materials[0]->id]);
        MaterialProgress::factory()->completed()->create(['user_id' => $user->id, 'material_id' => $materials[1]->id]);
        MaterialProgress::factory()->create(['user_id' => $user->id, 'material_id' => $materials[2]->id]);
        MaterialProgress::factory()->completed()->create(['user_id' => $other->id, 'material_id' => $materials[2]->id]);
        $materials[1]->delete();

        // Kuis tanpa materi / materi belum ditonton tidak tampil di daftar, tapi tetap dihitung.
        $quizA = Quiz::factory()->create(['material_id' => $materials[0]->id]);
        $quizB = Quiz::factory()->create();
        $this->attempt($user, $quizA, 60);
        $this->attempt($user, $quizA, 90);
        $this->attempt($user, $quizB, 75);
        QuizAttempt::create(['user_id' => $user->id, 'quiz_id' => $quizB->id, 'score' => 0, 'started_at' => now()]);
        $this->attempt($other, $quizA, 10);

        $past = now()->subDays(2);
        $this->event('Hadir 1', $past)->registrations()->create(['user_id' => $user->id, 'status' => RegistrationStatus::Registered, 'registered_at' => $past, 'checked_in_at' => $past, 'checked_out_at' => $past]);
        $this->event('Hadir 2', $past)->registrations()->create(['user_id' => $user->id, 'status' => RegistrationStatus::Attended, 'registered_at' => $past]);
        $this->event('Setengah', $past)->registrations()->create(['user_id' => $user->id, 'status' => RegistrationStatus::Registered, 'registered_at' => $past, 'checked_in_at' => $past]);
        $this->event('Milik Lain', $past)->registrations()->create(['user_id' => $other->id, 'status' => RegistrationStatus::Attended, 'registered_at' => $past]);

        foreach (['profile.history.elearning', 'profile.history.events'] as $route) {
            $this->actingAs($user)->get(route($route))
                ->assertOk()
                ->assertSee('dusk="summary-materials-completed">2</div>', false)
                ->assertSee('dusk="summary-quizzes-done">2</div>', false)
                ->assertSee('dusk="summary-average-score">75</div>', false)
                ->assertSee('dusk="summary-events-attended">2</div>', false);
        }
    }

    public function test_summary_shows_dash_when_no_quiz_attempts(): void
    {
        $this->actingAs(User::factory()->create())->get(route('profile.history.elearning'))
            ->assertOk()
            ->assertSee('dusk="summary-average-score">—</div>', false)
            ->assertSee('dusk="summary-materials-completed">0</div>', false);
    }

    public function test_user_only_sees_own_progress_and_registrations(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $shared = LearningMaterial::factory()->create(['title' => 'Materi Bersama']);
        $otherOnly = LearningMaterial::factory()->create(['title' => 'Materi Hanya Orang Lain']);
        $quiz = Quiz::factory()->create(['material_id' => $shared->id]);

        MaterialProgress::factory()->create(['user_id' => $user->id, 'material_id' => $shared->id]);
        MaterialProgress::factory()->completed()->create(['user_id' => $other->id, 'material_id' => $shared->id]);
        MaterialProgress::factory()->create(['user_id' => $other->id, 'material_id' => $otherOnly->id]);
        $this->attempt($other, $quiz, 30);

        $this->event('Event Orang Lain', now()->addDay())->registrations()->create(['user_id' => $other->id, 'status' => RegistrationStatus::Registered, 'registered_at' => now()]);

        $this->actingAs($user)->get(route('profile.history.elearning'))
            ->assertOk()
            ->assertSee('Materi Bersama')
            ->assertSee('Sedang ditonton')
            ->assertSee('Belum dikerjakan')
            ->assertDontSee('Materi Hanya Orang Lain')
            ->assertDontSee('class="badge text-bg-danger">30</span>', false);

        $this->get(route('profile.history.events'))
            ->assertOk()
            ->assertDontSee('Event Orang Lain')
            ->assertSee('Belum ada riwayat aktivitas');
    }

    public function test_learning_history_can_be_searched_by_course_title(): void
    {
        $user = User::factory()->create();
        $course = Course::factory()->create(['title' => 'Kelas Public Speaking']);
        $inCourse = LearningMaterial::factory()->forCourse($course)->create(['title' => 'Intonasi Suara']);
        $other = LearningMaterial::factory()->create(['title' => 'Menyusun Portofolio']);
        MaterialProgress::factory()->create(['user_id' => $user->id, 'material_id' => $inCourse->id]);
        MaterialProgress::factory()->create(['user_id' => $user->id, 'material_id' => $other->id]);
        $course->delete();

        $this->actingAs($user)->get(route('profile.history.elearning', ['q' => 'public speaking']))
            ->assertOk()
            ->assertSee('Intonasi Suara')
            ->assertDontSee('Menyusun Portofolio');
    }

    public function test_history_pages_have_no_n_plus_one_queries(): void
    {
        $user = User::factory()->create();

        $seed = function (int $count) use ($user): void {
            for ($i = 0; $i < $count; $i++) {
                $course = Course::factory()->create();
                $material = LearningMaterial::factory()->forCourse($course)->create();
                $quiz = Quiz::factory()->create(['material_id' => $material->id]);
                MaterialProgress::factory()->create(['user_id' => $user->id, 'material_id' => $material->id]);
                $this->attempt($user, $quiz, 70);
                $this->event('Event '.$i.'-'.$count, now()->addDays($i + 1))->registrations()->create([
                    'user_id' => $user->id,
                    'status' => RegistrationStatus::Registered,
                    'registered_at' => now(),
                ]);
            }
        };

        $countQueries = function (string $route) use ($user): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($user)->get(route($route))->assertOk();
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };

        $seed(2);
        $learningSmall = $countQueries('profile.history.elearning');
        $eventsSmall = $countQueries('profile.history.events');

        $seed(8);
        $this->assertSame($learningSmall, $countQueries('profile.history.elearning'), 'Jumlah query E-Learning harus tetap walau baris bertambah');
        $this->assertSame($eventsSmall, $countQueries('profile.history.events'), 'Jumlah query Kegiatan harus tetap walau baris bertambah');
    }

    private function attempt(User $user, Quiz $quiz, float $score): QuizAttempt
    {
        static $offset = 0;
        $offset++;

        return QuizAttempt::create([
            'user_id' => $user->id,
            'quiz_id' => $quiz->id,
            'score' => $score,
            'correct_count' => 1,
            'incorrect_count' => 1,
            'started_at' => now()->subMinutes(100 - $offset),
            'completed_at' => now()->subMinutes(90 - $offset),
        ]);
    }

    private function event(string $title, $start): CareerEvent
    {
        return CareerEvent::factory()->create([
            'title' => $title,
            'start_at' => $start,
            'end_at' => $start->copy()->addHours(2),
            'status' => EventStatus::Published,
        ]);
    }
}
