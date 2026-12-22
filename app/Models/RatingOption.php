<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class RatingOption extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'rating_question_id',
        'score',
        'label',
        'is_top_recommendation',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'score' => 'integer',
            'is_top_recommendation' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(RatingQuestion::class, 'rating_question_id');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(LearningReview::class, 'rating_option_id');
    }
}
