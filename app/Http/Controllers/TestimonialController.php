<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTestimonialRequest;
use App\Models\Testimonial;
use App\Models\TestimonialQuestion;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TestimonialController extends Controller
{
    public function store(StoreTestimonialRequest $request): RedirectResponse
    {
        Gate::authorize('create', Testimonial::class);

        $user = $request->user();

        if ($user->testimonials()->exists()) {
            return redirect()
                ->back()
                ->with('error', 'Kamu sudah pernah mengirim testimoni. Testimoni hanya dapat diisi satu kali.');
        }

        $completedCount = $user->completedActivityCount();

        if ($completedCount < User::TESTIMONIAL_MIN_ACTIVITIES) {
            return redirect()
                ->back()
                ->with('error', 'Diperlukan minimal '.User::TESTIMONIAL_MIN_ACTIVITIES.' riwayat aktivitas (E-Learning, kuis, atau kegiatan) untuk mengirim testimoni.');
        }

        $question = TestimonialQuestion::activeConfig();

        Testimonial::create([
            'user_id' => $user->id,
            'testimonial_question_id' => $question->id,
            'content' => $request->validated('content'),
            'rating' => null,
            'is_visible' => false,
        ]);

        $user->update(['testimonial_prompt_dismissed_at_count' => null]);

        return redirect()
            ->back()
            ->with('success', 'Terima kasih! Testimonimu berhasil dikirim dan menunggu kurasi Super Admin.');
    }

    public function update(): RedirectResponse
    {
        abort(403, 'Testimoni hanya dapat diisi satu kali dan tidak dapat diubah.');
    }

    /**
     * Catat penundaan pop-up testimoni agar baru muncul kembali setelah +3 aktivitas selesai.
     */
    public function dismiss(Request $request): JsonResponse|RedirectResponse
    {
        Gate::authorize('create', Testimonial::class);

        $user = $request->user();
        $completedCount = $user->completedActivityCount();

        $user->update([
            'testimonial_prompt_dismissed_at_count' => $completedCount,
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'dismissed_at_count' => $completedCount,
                'next_prompt_at_count' => $completedCount + User::TESTIMONIAL_REPROMPT_STEP,
            ]);
        }

        return redirect()->back();
    }
}
