<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Course extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'admin_id',
        'title',
        'slug',
        'description',
        'thumbnail_url',
        'is_published',
    ];

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Course $course): void {
            if (blank($course->slug)) {
                $course->slug = static::uniqueSlug($course->title, $course->getKey());
            }
        });
    }

    /**
     * Slug dari judul; ditambah akhiran -2, -3, ... bila sudah dipakai.
     * Kursus yang sudah di-soft-delete ikut dicek karena index unik mencakupnya.
     */
    public static function uniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::limit(Str::slug($title), 200, '') ?: 'kursus';
        $slug = $base;
        $suffix = 2;

        while (static::withTrashed()
            ->where('slug', $slug)
            ->when($ignoreId, fn (Builder $query) => $query->whereKeyNot($ignoreId))
            ->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    public function materials(): HasMany
    {
        return $this->hasMany(LearningMaterial::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Materi yang boleh dilihat publik di kursus ini (published, belum terhapus), berurutan.
     */
    public function visibleMaterials(): HasMany
    {
        return $this->materials()->where('is_published', true);
    }

    public function scopePublished(Builder $query): void
    {
        $query->where('is_published', true);
    }

    /**
     * URL tampilan thumbnail untuk path storage lokal maupun URL eksternal.
     */
    public function thumbnailSrc(): ?string
    {
        if (blank($this->thumbnail_url)) {
            return null;
        }

        if (static::isExternalPath($this->thumbnail_url)) {
            return $this->thumbnail_url;
        }

        return Storage::disk('public')->url($this->thumbnail_url);
    }

    /**
     * Hapus file thumbnail dari storage lokal bila bukan URL eksternal.
     */
    public function deleteStoredThumbnail(): void
    {
        if (blank($this->thumbnail_url) || static::isExternalPath($this->thumbnail_url)) {
            return;
        }

        if (Storage::disk('public')->exists($this->thumbnail_url)) {
            Storage::disk('public')->delete($this->thumbnail_url);
        }
    }

    private static function isExternalPath(string $path): bool
    {
        return str_starts_with($path, 'http://')
            || str_starts_with($path, 'https://')
            || str_starts_with($path, '/');
    }
}
