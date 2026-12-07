<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class QuizAttempt extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'quiz_id',
        'score',
        'correct_count',
        'incorrect_count',
        'started_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'score' => 'decimal:2',
            'correct_count' => 'integer',
            'incorrect_count' => 'integer',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * Subquery "percobaan ke-N": jumlah percobaan selesai milik user yang sama pada kuis yang sama
     * dengan id <= baris ini. Dipakai lewat addSelect agar tidak N+1.
     */
    public static function attemptNumberSubquery(): Builder
    {
        return DB::table('quiz_attempts as previous')
            ->selectRaw('COUNT(*)')
            ->whereColumn('previous.user_id', 'quiz_attempts.user_id')
            ->whereColumn('previous.quiz_id', 'quiz_attempts.quiz_id')
            ->whereColumn('previous.id', '<=', 'quiz_attempts.id')
            ->whereNotNull('previous.completed_at');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Kuis tetap terbaca walau sudah di-soft-delete (riwayat attempt).
     */
    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class)->withTrashed();
    }

    public function answers(): HasMany
    {
        return $this->hasMany(QuizAnswer::class, 'attempt_id');
    }

    /**
     * Hitung & simpan skor dari jawaban tersimpan: score = benar / total soal × 100.
     * Soal yang tidak dijawab dihitung salah.
     */
    public function calculateScore(): static
    {
        $total = Question::where('quiz_id', $this->quiz_id)->count();
        $correct = $this->answers()->where('is_correct', true)->count();

        $this->forceFill([
            'correct_count' => $correct,
            'incorrect_count' => max(0, $total - $correct),
            'score' => $total > 0 ? round($correct / $total * 100, 2) : 0,
            'completed_at' => $this->completed_at ?? now(),
        ])->save();

        return $this;
    }
}
