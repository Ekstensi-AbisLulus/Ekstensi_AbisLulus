<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Testimonial extends Model
{
    use HasFactory;

    /**
     * Batas maksimum testimoni yang boleh ditampilkan Super Admin di Landing Page.
     */
    public const MAX_LANDING_VISIBLE = 10;

    protected $fillable = [
        'user_id',
        'testimonial_question_id',
        'content',
        'rating',
        'is_visible',
    ];

    protected function casts(): array
    {
        return [
            'testimonial_question_id' => 'integer',
            'rating' => 'integer',
            'is_visible' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(TestimonialQuestion::class, 'testimonial_question_id');
    }

    public function scopeVisible(Builder $query): void
    {
        $query->where('is_visible', true);
    }
}
