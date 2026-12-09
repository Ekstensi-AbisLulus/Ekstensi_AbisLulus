<?php

namespace App\Providers;

use App\Http\Middleware\EnsureMandatoryRatingCompleted;
use App\Models\TestimonialQuestion;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Tampilan pagination memakai Bootstrap 5 (bawaan Laravel = Tailwind).
        Paginator::useBootstrapFive();

        // Maks. 5 percobaan login per menit per kombinasi email + IP (PBI-02).
        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)
                ->by(Str::lower((string) $request->input('email')).'|'.$request->ip())
                ->response(fn () => back()
                    ->withErrors(['email' => 'Terlalu banyak percobaan login. Silakan coba lagi dalam 1 menit.'])
                    ->onlyInput('email'));
        });

        // Pop-up testimoni otomatis bagi role user dengan aktivitas selesai >= 5 (ulang tiap +3 bila ditunda).
        View::composer('layouts.app', function ($view): void {
            $user = auth()->user();

            if (! $user || ! $user->exists || ! $user->isUser() || ! Schema::hasTable('testimonials')) {
                $view->with('testimonialPrompt', null);

                return;
            }

            // Jalankan jumlah query tetap (konstan) agar tidak memengaruhi jumlah query halaman daftar/riwayat.
            $hasSubmitted = $user->testimonials()->exists();
            $completedCount = $user->completedActivityCount();
            $questionText = TestimonialQuestion::activeText();

            $hasMandatoryRatingPending = session()->has(EnsureMandatoryRatingCompleted::SESSION_KEY);
            $errors = session('errors');
            $hasContentError = $errors !== null && $errors->has('content');

            $shouldPrompt = ! $hasMandatoryRatingPending
                && ! $hasSubmitted
                && $completedCount >= User::TESTIMONIAL_MIN_ACTIVITIES
                && ($hasContentError || $user->shouldShowTestimonialPrompt($completedCount, $hasSubmitted));

            $view->with('testimonialPrompt', $shouldPrompt ? [
                'question_text' => $questionText,
                'completed_count' => $completedCount,
                'immediate' => $hasContentError,
                'dismiss_url' => route('testimonials.dismiss'),
            ] : null);
        });
    }
}
