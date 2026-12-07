<?php

namespace Database\Seeders;

use App\Enums\EventStatus;
use App\Enums\RegistrationStatus;
use App\Enums\UserRole;
use App\Models\CareerEvent;
use App\Models\LearningMaterial;
use App\Models\MaterialProgress;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Data demo riwayat user1. Fitur A1 (progres video) dan U3 (presensi) belum ada,
 * jadi kolomnya diisi langsung di sini agar halaman riwayat bisa dicoba.
 */
class ProfileHistorySeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            return;
        }

        $user = User::query()->where('role', UserRole::User)->orderBy('id')->first();
        if (! $user) {
            return;
        }

        $quiz = Quiz::query()->orderBy('id')->first();
        if ($quiz && ! $quiz->attempts()->where('user_id', $user->id)->exists()) {
            QuizAttempt::create([
                'user_id' => $user->id,
                'quiz_id' => $quiz->id,
                'score' => 80,
                'correct_count' => 4,
                'incorrect_count' => 1,
                'started_at' => now()->subMinutes(15),
                'completed_at' => now()->subMinutes(5),
            ]);
        }

        $this->seedLearningProgress($user, $quiz);
        $this->seedEventRegistrations($user);
    }

    /**
     * 1 materi selesai (materi kuis), 1 sedang ditonton, 1 materi yang kemudian dihapus admin.
     */
    private function seedLearningProgress(User $user, ?Quiz $quiz): void
    {
        $completed = $quiz?->material_id
            ? LearningMaterial::find($quiz->material_id)
            : LearningMaterial::query()->orderBy('id')->first();

        if ($completed) {
            $this->progress($user, $completed, $completed->duration_seconds ?? 600, true, now()->subMinutes(20));
        }

        $inProgress = LearningMaterial::query()
            ->whereNotNull('course_id')
            ->when($completed, fn ($query) => $query->whereKeyNot($completed->id))
            ->orderBy('id')
            ->first();

        if ($inProgress) {
            $this->progress($user, $inProgress, (int) round(($inProgress->duration_seconds ?? 600) * 0.4), false, now()->subHours(3));
        }

        $deleted = LearningMaterial::withTrashed()->firstOrCreate(
            ['title' => 'Materi Demo yang Sudah Dihapus'],
            [
                'admin_id' => User::query()->where('role', UserRole::Admin)->orderBy('id')->value('id') ?? $user->id,
                'description' => 'Materi contoh untuk memperlihatkan label "Konten sudah dihapus" di riwayat.',
                'video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
                'duration_seconds' => 480,
                'is_published' => true,
            ],
        );

        $this->progress($user, $deleted, 240, false, now()->subDays(2));

        if (! $deleted->trashed()) {
            $deleted->delete();
        }
    }

    private function progress(User $user, LearningMaterial $material, int $watched, bool $completed, $lastSeenAt): void
    {
        MaterialProgress::firstOrCreate(
            ['user_id' => $user->id, 'material_id' => $material->id],
            [
                'max_watched_seconds' => $watched,
                'duration_seconds' => $material->duration_seconds,
                'completed_at' => $completed ? $lastSeenAt : null,
                'last_seen_at' => $lastSeenAt,
            ],
        );
    }

    /**
     * Event mendatang (Belum berlangsung) + event yang sudah selesai dengan presensi lengkap (Hadir penuh).
     */
    private function seedEventRegistrations(User $user): void
    {
        $upcoming = CareerEvent::query()->where('start_at', '>', now())->orderBy('id')->first()
            ?? CareerEvent::query()->orderBy('id')->first();

        if ($upcoming) {
            $upcoming->registrations()->firstOrCreate(
                ['user_id' => $user->id],
                [
                    'status' => RegistrationStatus::Registered,
                    'registered_at' => now()->subDays(2),
                ],
            );
        }

        $finished = CareerEvent::query()
            ->where('status', EventStatus::Completed)
            ->where('end_at', '<', now())
            ->orderBy('id')
            ->first();

        if ($finished) {
            $finished->registrations()->firstOrCreate(
                ['user_id' => $user->id],
                [
                    'status' => RegistrationStatus::Registered,
                    'registered_at' => $finished->start_at->copy()->subDays(3),
                    'checked_in_at' => $finished->start_at->copy()->addMinutes(5),
                    'checked_out_at' => $finished->end_at->copy()->subMinutes(5),
                ],
            );
        }
    }
}
