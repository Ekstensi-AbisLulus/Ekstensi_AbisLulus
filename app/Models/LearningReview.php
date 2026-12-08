<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LearningReview extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'material_id',
        'rating',
        'rating_option_id',
        'review_text',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'rating_option_id' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Opsi rating yang dipilih (tetap terbaca walau opsi sudah di-soft-delete oleh Super Admin).
     */
    public function ratingOption(): BelongsTo
    {
        return $this->belongsTo(RatingOption::class, 'rating_option_id')->withTrashed();
    }

    /**
     * Materi tetap terbaca walau sudah di-soft-delete (riwayat ulasan).
     */
    public function material(): BelongsTo
    {
        return $this->belongsTo(LearningMaterial::class, 'material_id')->withTrashed();
    }
}
