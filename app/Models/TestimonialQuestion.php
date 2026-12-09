<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class TestimonialQuestion extends Model
{
    use HasFactory;

    public const DEFAULT_QUESTION = 'Bagaimana kesan dan pengalamanmu mempersiapkan perjalanan karir dan pengembangan diri dengan AbisLulus?';

    protected $fillable = [
        'question_text',
        'is_active',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function testimonials(): HasMany
    {
        return $this->hasMany(Testimonial::class);
    }

    /**
     * Ambil teks pertanyaan testimoni aktif secara read-only (tanpa insert saat GET).
     */
    public static function activeText(): string
    {
        if (! Schema::hasTable('testimonial_questions')) {
            return self::DEFAULT_QUESTION;
        }

        $text = static::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->value('question_text');

        return is_string($text) && trim($text) !== '' ? $text : self::DEFAULT_QUESTION;
    }

    /**
     * Ambil konfigurasi pertanyaan testimoni aktif; buat default bila belum ada.
     */
    public static function activeConfig(): self
    {
        $question = static::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->first();

        if ($question !== null) {
            return $question;
        }

        return static::ensureDefault();
    }

    /**
     * Pastikan pertanyaan testimoni default tersedia di database (idempoten).
     */
    public static function ensureDefault(): self
    {
        return DB::transaction(function (): self {
            $existing = static::query()->where('is_active', true)->orderBy('id')->first();

            if ($existing !== null) {
                return $existing;
            }

            return static::create([
                'question_text' => self::DEFAULT_QUESTION,
                'is_active' => true,
            ]);
        });
    }
}
