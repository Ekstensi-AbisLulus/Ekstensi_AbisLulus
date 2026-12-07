<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuizAnswer extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'attempt_id',
        'question_id',
        'selected_option_id',
        'is_correct',
        'answered_at',
    ];

    protected function casts(): array
    {
        return [
            'is_correct' => 'boolean',
            'answered_at' => 'datetime',
        ];
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(QuizAttempt::class, 'attempt_id');
    }

    public function question(): BelongsTo
    {
        // Soal versi lama tetap terbaca untuk riwayat walau sudah di-soft-delete.
        return $this->belongsTo(Question::class)->withTrashed();
    }

    public function selectedOption(): BelongsTo
    {
        return $this->belongsTo(AnswerOption::class, 'selected_option_id');
    }
}
