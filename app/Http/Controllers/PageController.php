<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\CareerEvent;
use App\Models\HeroSection;
use App\Models\LearningMaterial;
use App\Models\RatingQuestion;
use App\Models\Testimonial;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class PageController extends Controller
{
    public function home(): View
    {
        $heroSections = Schema::hasTable('hero_sections')
            ? HeroSection::active()->latest('id')->get()
            : collect();

        $latestArticles = Schema::hasTable('articles')
            ? Article::published()
                ->with('author')
                ->latest('published_at')
                ->latest('id')
                ->take(3)
                ->get()
            : collect();

        [$recommendedMaterials, $topRecommendationLabel] = $this->recommendedMaterials();

        $testimonials = Schema::hasTable('testimonials')
            ? Testimonial::visible()
                ->with('user.profile')
                ->latest('id')
                ->take(Testimonial::MAX_LANDING_VISIBLE)
                ->get()
            : collect();

        return view('landing', compact(
            'heroSections',
            'latestArticles',
            'recommendedMaterials',
            'topRecommendationLabel',
            'testimonials',
        ));
        $upcomingEvents = $this->upcomingEvents();

        return view('landing', compact('heroSections', 'latestArticles', 'popularMaterials', 'upcomingEvents'));
    }

    /**
     * Kegiatan published yang mulai dalam 14 hari ke depan, paling dekat dulu.
     *
     * @return Collection<int, CareerEvent>
     */
    private function upcomingEvents(int $limit = 3): Collection
    {
        if (! Schema::hasTable('career_events')) {
            return collect();
        }

        return CareerEvent::published()
            ->upcoming()
            ->where('start_at', '<=', now()->addDays(14))
            ->with('admin.profile')
            ->withCount('activeRegistrations')
            ->orderBy('start_at')
            ->orderBy('id')
            ->take($limit)
            ->get();
    }

    /**
     * Video pembelajaran di landing page berdasarkan rating rekomendasi pengguna (PBI-32):
     * 1. Jumlah pengguna memilih opsi rekomendasi tertinggi ("Sangat Merekomendasikan") terbanyak
     * 2. Rata-rata rating tertinggi
     * 3. Jumlah rating terbanyak, lalu terbaru.
     *
     * @return array{0: Collection<int, LearningMaterial>, 1: string}
     */
    private function recommendedMaterials(int $limit = 6): array
    {
        $topLabel = 'Sangat Merekomendasikan';
        $topScore = 5;

        if (! Schema::hasTable('learning_reviews')) {
            return [collect(), $topLabel];
        }

        if (Schema::hasTable('rating_questions') && Schema::hasTable('rating_options')) {
            $activeQuestion = RatingQuestion::query()
                ->where('is_active', true)
                ->with('options')
                ->orderBy('id')
                ->first();

            $topOption = $activeQuestion?->topRecommendationOption();

            if ($topOption !== null) {
                $topScore = $topOption->score;
                $topLabel = $topOption->label;
            }
        }

        $materials = LearningMaterial::recommendedOrder($topScore)
            ->with('course')
            ->take($limit)
            ->get();

        return [$materials, $topLabel];
    }

    public function about(): View
    {
        return view('pages.about');
    }
}
