<?php

namespace Tests\Browser\Concerns;

use App\Enums\EventStatus;
use App\Enums\RegistrationStatus;
use App\Models\AnswerOption;
use App\Models\CareerEvent;
use App\Models\Course;
use App\Models\EventRegistration;
use App\Models\LearningMaterial;
use App\Models\MaterialProgress;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Support\Carbon;
use Laravel\Dusk\Browser;

/**
 * Pembuat data uji Sprint 2 (kursus, kuis, percobaan kuis, kegiatan, pendaftaran)
 * dan helper video untuk test Dusk.
 *
 * Question, AnswerOption, QuizAttempt, QuizAnswer, dan EventRegistration belum
 * punya factory, jadi dibuat lewat Model::create() di sini.
 *
 * Ingat (dusk.md aturan 14): server Dusk berjalan di proses lain, jadi semua
 * waktu dibuat relatif terhadap now() dengan jarak aman.
 */
trait BuildsSprint2Data
{
    /**
     * Tandai video materi sudah selesai ditonton (membuka kuis) tanpa memutar video.
     */
    protected function completeVideo(User $user, LearningMaterial $material): MaterialProgress
    {
        return MaterialProgress::factory()->completed()->create([
            'user_id' => $user->id,
            'material_id' => $material->id,
        ]);
    }

    /**
     * Pasang mock window.YT.Player agar logika real video-progress.js (rewind, restart,
     * anti-percepat > 1x, anti-skip maju, race condition ENDED) teruji deterministik di headless Chrome.
     * Panggil setelah visit() halaman materi.
     */
    protected function mountMockYoutubePlayer(Browser $browser, int $initialSeconds, int $durationSeconds): void
    {
        $browser->script(<<<JS
            (function () {
                window.__mockYtState = {
                    currentTime: {$initialSeconds},
                    duration: {$durationSeconds},
                    playbackRate: 1,
                };
                window.__mockYtHandlers = {};
                window.YT = {
                    PlayerState: { ENDED: 0, PLAYING: 1, PAUSED: 2, BUFFERING: 3 },
                    Player: function (iframeId, options) {
                        window.__mockYtHandlers = options?.events || {};
                        window.__mockYtPlayer = {
                            getCurrentTime: () => window.__mockYtState.currentTime,
                            getDuration: () => window.__mockYtState.duration,
                            getPlaybackRate: () => window.__mockYtState.playbackRate,
                            setPlaybackRate: (rate) => { window.__mockYtState.playbackRate = rate; },
                            seekTo: (sec) => { window.__mockYtState.currentTime = sec; },
                            playVideo: () => {},
                        };
                        window.__mockYtHandlers.onReady?.({ target: window.__mockYtPlayer });
                        return window.__mockYtPlayer;
                    },
                };
                if (typeof window.onYouTubeIframeAPIReady === 'function') {
                    window.onYouTubeIframeAPIReady();
                }
            })();
        JS);
    }

    /**
     * Kursus published berisi $count materi published (sort_order 1..N).
     *
     * @param  array<string, mixed>  $courseAttributes
     * @param  array<string, mixed>  $materialAttributes  dipakai untuk semua materi
     */
    protected function makeCourseWithMaterials(
        int $count = 3,
        array $courseAttributes = [],
        ?User $admin = null,
        array $materialAttributes = [],
    ): Course {
        $admin ??= User::factory()->admin()->create();

        $course = Course::factory()->create(['admin_id' => $admin->id] + $courseAttributes);

        foreach (range(1, $count) as $order) {
            LearningMaterial::factory()
                ->forCourse($course, $order)
                ->create($materialAttributes);
        }

        return $course->load('materials');
    }

    /**
     * Kuis dengan $questions soal × $options opsi. Opsi pertama tiap soal adalah jawaban benar
     * (sama dengan QuizFactory::withQuestions()). Bila $material diberikan, kuis ditautkan
     * ke materi itu dan dibuat oleh pemilik materinya.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function makeQuizWithQuestions(
        int $questions = 5,
        int $options = 4,
        array $attributes = [],
        ?LearningMaterial $material = null,
    ): Quiz {
        if ($material) {
            $attributes += ['material_id' => $material->id, 'created_by' => $material->admin_id];
        }

        $quiz = Quiz::factory()->create($attributes);

        foreach (range(1, $questions) as $q) {
            $question = Question::create([
                'quiz_id' => $quiz->id,
                'question_text' => "Soal {$q}: ".rtrim(fake()->sentence(6), '.').'?',
                'sort_order' => $q,
            ]);

            foreach (range(1, $options) as $o) {
                AnswerOption::create([
                    'question_id' => $question->id,
                    'option_text' => "Opsi {$o} ".rtrim(fake()->words(2, true), '.'),
                    'is_correct' => $o === 1,
                    'sort_order' => $o,
                ]);
            }
        }

        return $quiz->load('questions.options');
    }

    /**
     * Percobaan kuis yang sudah selesai, lengkap dengan quiz_answers untuk setiap soal.
     * $correct soal pertama dijawab benar, sisanya salah (null = semua benar).
     * Skor dihitung dengan QuizAttempt::calculateScore(), sama seperti saat pengguna submit.
     */
    protected function makeAttempt(User $user, Quiz $quiz, ?int $correct = null, ?Carbon $completedAt = null): QuizAttempt
    {
        $completedAt ??= now();
        $questions = $quiz->questions()->with('options')->get();
        $correct = $correct === null ? $questions->count() : max(0, min($correct, $questions->count()));

        $attempt = QuizAttempt::create([
            'user_id' => $user->id,
            'quiz_id' => $quiz->id,
            'score' => 0,
            'correct_count' => 0,
            'incorrect_count' => 0,
            'started_at' => $completedAt->copy()->subMinutes(5),
            'completed_at' => $completedAt,
        ]);

        foreach ($questions->values() as $index => $question) {
            $answerCorrectly = $index < $correct;
            $option = $question->options->first(
                fn (AnswerOption $option) => (bool) $option->is_correct === $answerCorrectly
            );

            QuizAnswer::create([
                'attempt_id' => $attempt->id,
                'question_id' => $question->id,
                'selected_option_id' => $option?->id,
                'is_correct' => (bool) $option?->is_correct,
                'answered_at' => $completedAt,
            ]);
        }

        return $attempt->calculateScore()->load('answers');
    }

    /**
     * Kegiatan published yang mulai $startsInMinutes menit dari sekarang (negatif = sudah mulai/lewat)
     * dan berlangsung $durationMinutes menit. Atribut lain (capacity, registration_closes_at,
     * status, dll.) bisa diatur lewat $attributes.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function makeEvent(
        array $attributes = [],
        int $startsInMinutes = 1440,
        int $durationMinutes = 120,
        ?User $admin = null,
    ): CareerEvent {
        $start = now()->addMinutes($startsInMinutes)->startOfMinute();

        $defaults = [
            'status' => EventStatus::Published,
            'start_at' => $start,
            'end_at' => $start->copy()->addMinutes($durationMinutes),
        ];

        if ($admin) {
            $defaults['admin_id'] = $admin->id;
        }

        return CareerEvent::factory()->create($attributes + $defaults);
    }

    /**
     * Daftarkan pengguna ke kegiatan dengan status tertentu.
     * Status Cancelled otomatis mengisi cancelled_at; kolom lain (checked_in_at, checked_out_at,
     * joined_at, registered_at) bisa diatur lewat $attributes.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function registerUser(
        User $user,
        CareerEvent $event,
        RegistrationStatus|string $status = RegistrationStatus::Registered,
        array $attributes = [],
    ): EventRegistration {
        $status = $status instanceof RegistrationStatus ? $status : RegistrationStatus::from($status);

        $defaults = [
            'user_id' => $user->id,
            'event_id' => $event->id,
            'status' => $status,
            'registered_at' => now(),
        ];

        if ($status === RegistrationStatus::Cancelled) {
            $defaults['cancelled_at'] = now();
        }

        return EventRegistration::create($attributes + $defaults);
    }
}
