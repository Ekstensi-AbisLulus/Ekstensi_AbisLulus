<?php

namespace App\Http\Controllers;

use App\Models\Article;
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

        return view('landing', compact('heroSections', 'latestArticles', 'popularMaterials'));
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
