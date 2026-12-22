<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class LearningMaterial extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'admin_id',
        'course_id',
        'sort_order',
        'title',
        'description',
        'video_url',
        'duration_seconds',
        'thumbnail_url',
        'is_published',
    ];

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'sort_order' => 'integer',
            'duration_seconds' => 'integer',
        ];
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    /**
     * Kursus induk; null untuk materi lama yang belum dikaitkan ke kursus.
     */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /**
     * Kursus induk termasuk yang sudah di-soft-delete (untuk riwayat pengguna).
     */
    public function courseWithTrashed(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'course_id')->withTrashed();
    }

    public function progress(): HasMany
    {
        return $this->hasMany(MaterialProgress::class, 'material_id');
    }

    public function quizzes(): HasMany
    {
        return $this->hasMany(Quiz::class, 'material_id');
    }

    /**
     * Kuis materi termasuk yang sudah di-soft-delete (untuk riwayat pengguna).
     */
    public function quizzesWithTrashed(): HasMany
    {
        return $this->hasMany(Quiz::class, 'material_id')->withTrashed();
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(LearningReview::class, 'material_id');
    }

    public function scopePublished(Builder $query): void
    {
        $query->where('is_published', true);
    }

    /**
     * Materi yang boleh dilihat publik: published, dan bila punya kursus,
     * kursusnya published & belum terhapus. Materi lama tanpa kursus tetap tampil.
     */
    public function scopeVisible(Builder $query): void
    {
        $query->where('is_published', true)
            ->where(fn (Builder $query) => $query
                ->whereNull('course_id')
                ->orWhereHas('course', fn (Builder $course) => $course->where('is_published', true)));
    }

    /**
     * Hitung jumlah rating "Sangat Merekomendasikan" (opsi is_top_recommendation = true,
     * dengan fallback skor >= ambang tertinggi untuk data lama tanpa rating_option_id).
     */
    public function scopeWithTopRecommendationCount(Builder $query, ?int $fallbackTopScore = null): void
    {
        $topScore = $fallbackTopScore ?? RatingQuestion::topRecommendationScore();

        $query->withCount([
            'reviews as top_recommendations_count' => function (Builder $reviews) use ($topScore): void {
                $reviews->where(function (Builder $condition) use ($topScore): void {
                    $condition->whereHas('ratingOption', fn (Builder $option) => $option->withTrashed()->where('is_top_recommendation', true))
                        ->orWhere(fn (Builder $legacy) => $legacy->whereNull('rating_option_id')->where('rating', '>=', $topScore));
                });
            },
        ]);
    }

    /**
     * Urutan materi berdasarkan rekomendasi pengguna (PBI-32):
     * 1. Jumlah "Sangat Merekomendasikan" terbanyak
     * 2. Rata-rata rating tertinggi
     * 3. Jumlah total rating terbanyak
     * 4. Terbaru (id desc)
     */
    public function scopeRecommendedOrder(Builder $query, ?int $fallbackTopScore = null): void
    {
        $query->visible()
            ->has('reviews')
            ->withCount('reviews')
            ->withAvg('reviews', 'rating')
            ->withTopRecommendationCount($fallbackTopScore)
            ->orderByDesc('top_recommendations_count')
            ->orderByDesc('reviews_avg_rating')
            ->orderByDesc('reviews_count')
            ->latest('id');
    }

    /**
     * Versi per-objek dari scopeVisible (relasi course otomatis null bila kursus terhapus).
     */
    public function isVisible(): bool
    {
        if (! $this->is_published || $this->trashed()) {
            return false;
        }

        if ($this->course_id === null) {
            return true;
        }

        // Pakai relasi yang sudah di-eager-load (mis. di riwayat) agar tidak N+1.
        $course = $this->relationLoaded('courseWithTrashed') ? $this->courseWithTrashed : $this->course;

        return $course !== null && ! $course->trashed() && $course->is_published;
    }

    /**
     * Video sebelumnya & berikutnya yang terlihat di kursus yang sama
     * (urut sort_order, lalu id). Materi tanpa kursus tidak punya navigasi.
     *
     * @return array{previous: ?self, next: ?self}
     */
    public function courseNeighbors(): array
    {
        if ($this->course_id === null) {
            return ['previous' => null, 'next' => null];
        }

        $siblings = static::query()
            ->where('course_id', $this->course_id)
            ->where('is_published', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'title', 'sort_order']);

        $index = $siblings->search(fn (self $material) => $material->id === $this->id);

        if ($index === false) {
            return ['previous' => null, 'next' => null];
        }

        return [
            'previous' => $siblings->get($index - 1),
            'next' => $siblings->get($index + 1),
        ];
    }

    /**
     * Durasi video dalam format m:ss (mis. 12:05), null bila belum diisi.
     */
    public function durationLabel(): ?string
    {
        return static::formatDuration($this->duration_seconds);
    }

    public static function formatDuration(?int $seconds): ?string
    {
        if ($seconds === null) {
            return null;
        }

        return intdiv($seconds, 60).':'.str_pad((string) ($seconds % 60), 2, '0', STR_PAD_LEFT);
    }

    /**
     * Rata-rata rating (1 desimal), null bila belum ada ulasan.
     * Di halaman daftar, pakai withAvg('reviews', 'rating') agar tidak N+1.
     */
    protected function averageRating(): Attribute
    {
        return Attribute::get(function (): ?float {
            if (array_key_exists('reviews_avg_rating', $this->attributes)) {
                $avg = $this->attributes['reviews_avg_rating'];
            } elseif ($this->relationLoaded('reviews')) {
                $avg = $this->reviews->avg('rating');
            } else {
                $avg = $this->reviews()->avg('rating');
            }

            return $avg === null ? null : round((float) $avg, 1);
        });
    }

    /**
     * Jumlah ulasan. Di halaman daftar, pakai withCount('reviews') agar tidak N+1.
     */
    protected function reviewsCount(): Attribute
    {
        return Attribute::get(function (): int {
            if (array_key_exists('reviews_count', $this->attributes)) {
                return (int) $this->attributes['reviews_count'];
            }

            return $this->relationLoaded('reviews') ? $this->reviews->count() : $this->reviews()->count();
        });
    }

    /**
     * URL tampilan thumbnail untuk path storage lokal maupun URL eksternal.
     */
    public function thumbnailSrc(): ?string
    {
        if (blank($this->thumbnail_url)) {
            return null;
        }

        if (str_starts_with($this->thumbnail_url, 'http://')
            || str_starts_with($this->thumbnail_url, 'https://')
            || str_starts_with($this->thumbnail_url, '/')) {
            return $this->thumbnail_url;
        }

        return Storage::disk('public')->url($this->thumbnail_url);
    }

    /**
     * Hapus file thumbnail dari storage lokal bila bukan URL eksternal.
     */
    public function deleteStoredThumbnail(): void
    {
        if (blank($this->thumbnail_url)) {
            return;
        }

        if (str_starts_with($this->thumbnail_url, 'http://')
            || str_starts_with($this->thumbnail_url, 'https://')
            || str_starts_with($this->thumbnail_url, '/')) {
            return;
        }

        if (Storage::disk('public')->exists($this->thumbnail_url)) {
            Storage::disk('public')->delete($this->thumbnail_url);
        }
    }

    /**
     * Ekstrak ID video YouTube (11 karakter) dari video_url, null bila bukan URL YouTube.
     */
    public function youtubeVideoId(): ?string
    {
        if (blank($this->video_url)) {
            return null;
        }

        if (preg_match('~(?:youtube(?:-nocookie)?\.com/(?:watch\?.*v=|embed/|shorts/)|youtu\.be/)([A-Za-z0-9_-]{11})~i', trim($this->video_url), $matches)) {
            return $matches[1];
        }

        return null;
    }

    /**
     * Konversi video_url (YouTube / Google Drive) menjadi URL embed (PRD §6.1).
     */
    public function videoEmbedUrl(): ?string
    {
        if (blank($this->video_url)) {
            return null;
        }

        $url = trim($this->video_url);

        if ($youtubeId = $this->youtubeVideoId()) {
            return 'https://www.youtube.com/embed/'.$youtubeId;
        }

        // Google Drive: drive.google.com/file/d/ID/view -> /preview
        if (preg_match('~drive\.google\.com/file/d/([A-Za-z0-9_-]+)~i', $url, $matches)) {
            return 'https://drive.google.com/file/d/'.$matches[1].'/preview';
        }

        return $url;
    }
}
