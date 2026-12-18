<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\CareerEvent;
use App\Models\HeroSection;
use App\Models\LearningMaterial;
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

        $popularMaterials = $this->popularMaterials();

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
     * Materi paling banyak dipilih pengguna = jumlah user unik yang membuka materi
     * (baris material_progress, UNIQUE user+materi). Seri: rating lalu terbaru.
     *
     * @return Collection<int, LearningMaterial>
     */
    private function popularMaterials(int $limit = 6): Collection
    {
        if (! Schema::hasTable('material_progress')) {
            return collect();
        }

        return LearningMaterial::visible()
            ->with('course')
            ->withCount(['progress as learners_count', 'reviews'])
            ->withAvg('reviews', 'rating')
            ->has('progress')
            ->orderByDesc('learners_count')
            ->orderByDesc('reviews_avg_rating')
            ->latest('id')
            ->take($limit)
            ->get();
    }

    public function about(): View
    {
        return view('pages.about');
    }
}
