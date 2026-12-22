<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class RatingQuestion extends Model
{
    use HasFactory;

    public const DEFAULT_QUESTION = 'Apakah anda merekomendasikan materi video pembelajaran ini untuk pengguna lain?';

    public const DEFAULT_MIN_QUIZ_SCORE = 70;

    /**
     * Skala Likert default 1–5 (1 = sangat tidak merekomendasikan, 5 = sangat merekomendasikan).
     *
     * @var list<array{score: int, label: string, is_top_recommendation: bool, sort_order: int}>
     */
    public const DEFAULT_OPTIONS = [
        ['score' => 1, 'label' => 'Sangat Tidak Merekomendasikan', 'is_top_recommendation' => false, 'sort_order' => 1],
        ['score' => 2, 'label' => 'Tidak Merekomendasikan', 'is_top_recommendation' => false, 'sort_order' => 2],
        ['score' => 3, 'label' => 'Netral', 'is_top_recommendation' => false, 'sort_order' => 3],
        ['score' => 4, 'label' => 'Merekomendasikan', 'is_top_recommendation' => false, 'sort_order' => 4],
        ['score' => 5, 'label' => 'Sangat Merekomendasikan', 'is_top_recommendation' => true, 'sort_order' => 5],
    ];

    protected $fillable = [
        'question_text',
        'min_quiz_score',
        'is_active',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'min_quiz_score' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function options(): HasMany
    {
        return $this->hasMany(RatingOption::class)
            ->orderBy('sort_order')
            ->orderBy('score')
            ->orderBy('id');
    }

    public function optionsWithTrashed(): HasMany
    {
        return $this->hasMany(RatingOption::class)
            ->withTrashed()
            ->orderBy('sort_order')
            ->orderBy('score')
            ->orderBy('id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Ambil konfigurasi pertanyaan rating aktif beserta opsinya.
     * Jika belum ada di database, otomatis membuat konfigurasi default Likert 1–5.
     */
    public static function activeConfig(): self
    {
        $question = static::query()
            ->where('is_active', true)
            ->with('options')
            ->orderBy('id')
            ->first();

        if ($question !== null) {
            return $question;
        }

        return static::ensureDefault()->load('options');
    }

    /**
     * Ambil opsi yang ditandai sebagai rekomendasi tertinggi ("Sangat Merekomendasikan").
     */
    public function topRecommendationOption(): ?RatingOption
    {
        $options = $this->relationLoaded('options') ? $this->options : $this->options()->get();

        return $options->firstWhere('is_top_recommendation', true)
            ?? $options->sortByDesc('score')->first();
    }

    /**
     * Skor ambang rekomendasi tertinggi dari konfigurasi aktif (default 5).
     * Dipakai sebagai fallback untuk data rating lama yang belum memiliki rating_option_id.
     */
    public static function topRecommendationScore(): int
    {
        $active = static::query()->where('is_active', true)->orderBy('id')->first();

        if ($active === null) {
            return 5;
        }

        $score = $active->options()
            ->where('is_top_recommendation', true)
            ->value('score');

        if ($score !== null) {
            return (int) $score;
        }

        $maxScore = $active->options()->max('score');

        return $maxScore !== null ? (int) $maxScore : 5;
    }

    /**
     * Pastikan konfigurasi default master rating tersedia (idempoten).
     */
    public static function ensureDefault(): self
    {
        return DB::transaction(function (): self {
            $existing = static::query()->where('is_active', true)->orderBy('id')->first();

            if ($existing !== null) {
                if (! $existing->options()->exists()) {
                    $existing->options()->createMany(self::DEFAULT_OPTIONS);
                }

                return $existing;
            }

            $question = static::create([
                'question_text' => self::DEFAULT_QUESTION,
                'min_quiz_score' => self::DEFAULT_MIN_QUIZ_SCORE,
                'is_active' => true,
            ]);

            $question->options()->createMany(self::DEFAULT_OPTIONS);

            return $question;
        });
    }
}
