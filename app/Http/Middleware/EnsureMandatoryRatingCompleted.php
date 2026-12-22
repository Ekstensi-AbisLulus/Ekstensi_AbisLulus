<?php

namespace App\Http\Middleware;

use App\Models\LearningMaterial;
use App\Models\LearningReview;
use App\Models\QuizAttempt;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Memastikan pengguna yang memiliki rating rekomendasi wajib belum diisi
 * tidak dapat melakukan aktivitas lain sebelum melengkapi & mengirim rating.
 */
class EnsureMandatoryRatingCompleted
{
    public const SESSION_KEY = 'mandatory_rating';

    public function handle(Request $request, Closure $next): Response
    {
        $pending = $request->session()->get(self::SESSION_KEY);

        if (! is_array($pending)) {
            return $next($request);
        }

        $user = $request->user();

        if (! $user || ! $user->isUser()) {
            $request->session()->forget(self::SESSION_KEY);

            return $next($request);
        }

        $materialId = (int) ($pending['material_id'] ?? 0);
        $attemptId = isset($pending['attempt_id']) ? (int) $pending['attempt_id'] : null;

        if ($materialId <= 0) {
            $request->session()->forget(self::SESSION_KEY);

            return $next($request);
        }

        $material = LearningMaterial::with('course')->find($materialId);

        // Lepas kunci bila materi sudah dihapus/tidak publik, sudah diberi rating, atau syarat tidak lagi berlaku.
        if (! $material || ! $material->isVisible()) {
            $request->session()->forget(self::SESSION_KEY);

            return $next($request);
        }

        $alreadyRated = LearningReview::query()
            ->where('user_id', $user->id)
            ->where('material_id', $material->id)
            ->exists();

        if ($alreadyRated || ! $user->ratingEligibility($material)['eligible']) {
            $request->session()->forget(self::SESSION_KEY);

            return $next($request);
        }

        if ($this->isAllowedWhilePending($request, $material)) {
            return $next($request);
        }

        $message = 'Harap lengkapi dan kirim rating rekomendasi materi terlebih dahulu sebelum melakukan aktivitas lain.';

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'redirect' => $this->redirectTarget($user->id, $material, $attemptId),
            ], 423);
        }

        return redirect()
            ->to($this->redirectTarget($user->id, $material, $attemptId))
            ->with('force_open_rating_modal', true)
            ->with('error', $message);
    }

    private function isAllowedWhilePending(Request $request, LearningMaterial $material): bool
    {
        $route = $request->route();
        $routeName = $route?->getName();

        if ($routeName === 'logout') {
            return true;
        }

        if (in_array($routeName, ['reviews.store', 'reviews.update', 'materials.show', 'materials.progress.update'], true)) {
            $routeMaterial = $route->parameter('material');
            $routeMaterialId = $routeMaterial instanceof LearningMaterial
                ? $routeMaterial->id
                : (int) $routeMaterial;

            return $routeMaterialId === $material->id;
        }

        if ($routeName === 'quizzes.result') {
            $routeAttempt = $route->parameter('attempt');

            if (! $routeAttempt instanceof QuizAttempt) {
                $routeAttempt = QuizAttempt::query()->find((int) $routeAttempt);
            }

            if ($routeAttempt === null) {
                return false;
            }

            $attemptMaterialId = $routeAttempt->quiz()->withTrashed()->value('material_id');

            return $routeAttempt->user_id === $request->user()?->id
                && (int) $attemptMaterialId === $material->id;
        }

        return false;
    }

    private function redirectTarget(int $userId, LearningMaterial $material, ?int $attemptId): string
    {
        if ($attemptId !== null) {
            $attempt = QuizAttempt::query()
                ->whereKey($attemptId)
                ->where('user_id', $userId)
                ->first();

            if ($attempt !== null) {
                return route('quizzes.result', $attempt);
            }
        }

        return route('materials.show', $material);
    }
}
