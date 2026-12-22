<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateMaterialProgressRequest;
use App\Models\LearningMaterial;
use App\Models\LearningReview;
use App\Models\MaterialProgress;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * A1: pelacakan progres menonton video materi & pencegahan skip di sisi server.
 */
class MaterialProgressController extends Controller
{
    /**
     * Kecepatan putar maksimal 1x (tidak dapat dipercepat) + buffer jeda jaringan/heartbeat (detik).
     */
    public const MAX_PLAYBACK_RATE = 1;

    public const HEARTBEAT_BUFFER_SECONDS = 10;

    /**
     * Proporsi minimal durasi video yang harus ditonton agar dianggap selesai.
     */
    public const COMPLETION_RATIO = 0.95;

    public function update(UpdateMaterialProgressRequest $request, LearningMaterial $material): JsonResponse
    {
        $material->load('course');
        abort_unless($material->isVisible(), 404);

        $user = $request->user();
        $reportedWatched = (int) $request->validated('watched_seconds');
        $reportedDuration = $request->validated('duration_seconds') !== null
            ? (int) $request->validated('duration_seconds')
            : null;
        $ended = $request->boolean('ended');

        $sessionKey = self::watchStartedSessionKey($material->id);
        $startedTimestamp = $request->session()->get($sessionKey);

        if (! is_numeric($startedTimestamp)) {
            $startedTimestamp = now()->timestamp;
            $request->session()->put($sessionKey, $startedTimestamp);
        }

        $result = DB::transaction(function () use (
            $user,
            $material,
            $reportedWatched,
            $reportedDuration,
            $ended,
            $startedTimestamp,
        ): array {
            $progress = MaterialProgress::query()
                ->where('user_id', $user->id)
                ->where('material_id', $material->id)
                ->lockForUpdate()
                ->first();

            $now = now();
            $effectiveDuration = $reportedDuration
                ?? $progress?->duration_seconds
                ?? $material->duration_seconds;

            if ($progress !== null && $progress->isCompleted()) {
                $progress->forceFill([
                    'duration_seconds' => $effectiveDuration,
                    'last_seen_at' => $now,
                ])->save();

                return ['progress' => $progress, 'skipped' => false, 'just_completed' => false];
            }

            $previousMax = (int) ($progress?->max_watched_seconds ?? 0);
            $referenceTimestamp = max((int) ($progress?->last_seen_at?->timestamp ?? 0), (int) $startedTimestamp);
            $elapsedRealSeconds = max(0, $now->timestamp - $referenceTimestamp);
            $maxAllowedAdvance = ($elapsedRealSeconds * self::MAX_PLAYBACK_RATE) + self::HEARTBEAT_BUFFER_SECONDS;
            $maxAllowedWatched = $previousMax + $maxAllowedAdvance;

            $boundedReport = $effectiveDuration !== null
                ? min($reportedWatched, $effectiveDuration)
                : $reportedWatched;

            $skipped = $boundedReport > $maxAllowedWatched;
            $acceptedWatched = max($previousMax, min($boundedReport, $maxAllowedWatched));

            $completedAt = null;
            if ($this->hasReachedCompletion($acceptedWatched, $effectiveDuration, $ended, $skipped)) {
                $completedAt = $now;
                if ($effectiveDuration !== null) {
                    $acceptedWatched = max($acceptedWatched, $effectiveDuration);
                }
            }

            if ($progress === null) {
                $progress = MaterialProgress::create([
                    'user_id' => $user->id,
                    'material_id' => $material->id,
                    'max_watched_seconds' => $acceptedWatched,
                    'duration_seconds' => $effectiveDuration,
                    'completed_at' => $completedAt,
                    'last_seen_at' => $now,
                ]);
            } else {
                $progress->update([
                    'max_watched_seconds' => $acceptedWatched,
                    'duration_seconds' => $effectiveDuration,
                    'completed_at' => $completedAt,
                    'last_seen_at' => $now,
                ]);
            }

            return [
                'progress' => $progress,
                'skipped' => $skipped,
                'just_completed' => $completedAt !== null,
            ];
        });

        /** @var MaterialProgress $progress */
        $progress = $result['progress'];
        $progress->setRelation('material', $material);

        $isCompleted = $progress->isCompleted();
        $hasActiveQuiz = $material->quizzes()->whereHas('questions')->exists();
        $alreadyRated = LearningReview::query()
            ->where('user_id', $user->id)
            ->where('material_id', $material->id)
            ->exists();
        $ratingUnlocked = $isCompleted && ! $hasActiveQuiz && ! $alreadyRated;
        $testimonialReady = $result['just_completed']
            && ! $ratingUnlocked
            && $user->shouldShowTestimonialPrompt();

        return response()->json([
            'max_watched_seconds' => $progress->max_watched_seconds,
            'duration_seconds' => $progress->duration_seconds ?? $material->duration_seconds,
            'percent' => $progress->percent(),
            'completed' => $isCompleted,
            'just_completed' => $result['just_completed'],
            'skipped' => $result['skipped'],
            'quiz_unlocked' => $isCompleted && $hasActiveQuiz,
            'rating_unlocked' => $ratingUnlocked,
            'testimonial_ready' => $testimonialReady,
        ]);
    }

    public static function watchStartedSessionKey(int $materialId): string
    {
        return "material_watch_started.{$materialId}";
    }

    private function hasReachedCompletion(int $acceptedWatched, ?int $duration, bool $ended, bool $skipped): bool
    {
        if ($skipped) {
            return false;
        }

        if ($duration !== null && $duration > 0) {
            $threshold = max(1, (int) floor($duration * self::COMPLETION_RATIO));

            if ($acceptedWatched >= $threshold) {
                return true;
            }

            return $ended && $acceptedWatched >= max(1, $duration - 3);
        }

        return $ended && $acceptedWatched >= 5;
    }
}
