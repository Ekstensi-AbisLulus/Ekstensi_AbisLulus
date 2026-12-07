<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Soal kuis. Soal yang sudah pernah dijawab tidak dihapus permanen (soft delete, PBI-16).
 */
class Question extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'quiz_id',
        'question_text',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
        ];
    }

    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }

    public function options(): HasMany
    {
        return $this->hasMany(AnswerOption::class)->orderBy('sort_order');
    }

    public function answers(): HasMany
    {
        return $this->hasMany(QuizAnswer::class);
    }

    public function correctOption(): HasOne
    {
        return $this->hasOne(AnswerOption::class)->where('is_correct', true);
    }
}
