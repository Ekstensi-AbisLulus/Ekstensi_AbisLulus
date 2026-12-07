<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Progres menonton video materi per user (satu baris per user per materi).
 */
class MaterialProgress extends Model
{
    use HasFactory;

    protected $table = 'material_progress';

    protected $fillable = [
        'user_id',
        'material_id',
        'max_watched_seconds',
        'duration_seconds',
        'completed_at',
        'last_seen_at',
    ];

    protected function casts(): array
    {
        return [
            'max_watched_seconds' => 'integer',
            'duration_seconds' => 'integer',
            'completed_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Materi tetap terbaca walau sudah di-soft-delete (riwayat).
     */
    public function material(): BelongsTo
    {
        return $this->belongsTo(LearningMaterial::class, 'material_id')->withTrashed();
    }

    public function isCompleted(): bool
    {
        return $this->completed_at !== null;
    }

    /**
     * Persentase video yang sudah ditonton (0–100). Durasi diambil dari baris progres,
     * atau dari durasi materi yang diisi admin bila kosong. Fitur progres video (A1)
     * sebaiknya memakai helper ini agar angka di riwayat & pemutar sama.
     */
    public function percent(): int
    {
        if ($this->isCompleted()) {
            return 100;
        }

        $duration = $this->duration_seconds ?? $this->material?->duration_seconds;

        if (! $duration) {
            return 0;
        }

        return (int) min(100, round($this->max_watched_seconds / $duration * 100));
    }

    public function statusLabel(): string
    {
        return $this->isCompleted() ? 'Selesai' : 'Sedang ditonton';
    }
}
