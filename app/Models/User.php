<?php

namespace App\Models;

use App\Enums\OrganizationType;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Notifications\ResetPasswordNotification;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'status',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Default sama dengan default kolom di DB.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'role' => 'user',
        'status' => 'active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'status' => UserStatus::class,
        ];
    }

    public function isUser(): bool
    {
        return $this->role === UserRole::User;
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === UserRole::SuperAdmin;
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }

    /**
     * Huruf pertama nama, dipakai sebagai avatar default.
     */
    public function initial(): string
    {
        return mb_strtoupper(mb_substr($this->name ?? '', 0, 1)) ?: '?';
    }

    /**
     * URL foto profil, null bila belum mengunggah foto.
     */
    public function avatarUrl(): ?string
    {
        // Model yang belum tersimpan (mis. preview layout) tidak punya profil di DB.
        if (! $this->exists && ! $this->relationLoaded('profile')) {
            return null;
        }

        return $this->profile?->avatar_url;
    }

    /**
     * Nama pengunggah konten untuk tampilan publik: nama organisasi/komunitas admin bila diisi,
     * selain itu nama admin. Eager load "profile" (mis. with('admin.profile')) di halaman daftar.
     */
    public function displayUploaderName(): string
    {
        $organization = trim((string) $this->profile?->organization_name);

        return $organization !== '' ? $organization : (string) $this->name;
    }

    /**
     * Admin aktif yang profilnya berjenis Komunitas (halaman publik /komunitas).
     */
    public function scopeCommunities(Builder $query): void
    {
        $query->where('role', UserRole::Admin)
            ->where('status', UserStatus::Active)
            ->whereHas('profile', fn (Builder $profile) => $profile->where('organization_type', OrganizationType::Community));
    }

    /**
     * Versi per-objek dari scopeCommunities (pakai relasi profile yang sudah di-load).
     */
    public function isCommunity(): bool
    {
        return $this->isAdmin()
            && $this->isActive()
            && $this->profile?->organization_type === OrganizationType::Community;
    }

    /**
     * Nama route tujuan setelah login (PBI-02).
     */
    public function homeRoute(): string
    {
        return match ($this->role) {
            UserRole::SuperAdmin => 'super-admin.dashboard',
            UserRole::Admin => 'admin.dashboard',
            default => 'home',
        };
    }

    /**
     * Kirim email reset password berbahasa Indonesia (PBI-03).
     */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    public function profile(): HasOne
    {
        return $this->hasOne(UserProfile::class);
    }

    public function materials(): HasMany
    {
        return $this->hasMany(LearningMaterial::class, 'admin_id');
    }

    public function courses(): HasMany
    {
        return $this->hasMany(Course::class, 'admin_id');
    }

    public function quizzes(): HasMany
    {
        return $this->hasMany(Quiz::class, 'created_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(CareerEvent::class, 'admin_id');
    }

    public function quizAttempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(LearningReview::class);
    }

    public function materialProgress(): HasMany
    {
        return $this->hasMany(MaterialProgress::class);
    }

    /**
     * Video materi sudah selesai ditonton (syarat membuka kuis; diisi fitur progres video A1).
     */
    public function hasCompletedMaterial(LearningMaterial $material): bool
    {
        return $this->materialProgress()
            ->where('material_id', $material->id)
            ->whereNotNull('completed_at')
            ->exists();
    }

    /**
     * Periksa kelayakan pengguna untuk memberi rating rekomendasi pada materi:
     * 1. Akun harus ber-role user.
     * 2. Video materi wajib selesai ditonton hingga akhir.
     * 3. Bila materi memiliki kuis aktif (dengan soal), pengguna wajib menyelesaikan kuis
     *    dengan skor minimal sesuai konfigurasi Master Rating (min_quiz_score).
     *
     * @return array{
     *     eligible: bool,
     *     video_completed: bool,
     *     has_quiz: bool,
     *     quiz_completed: bool,
     *     quiz_passed: bool,
     *     best_score: ?float,
     *     min_quiz_score: int,
     *     reason: ?string,
     * }
     */
    public function ratingEligibility(LearningMaterial $material, ?RatingQuestion $config = null): array
    {
        $config ??= RatingQuestion::activeConfig();
        $minScore = (int) ($config->min_quiz_score ?? RatingQuestion::DEFAULT_MIN_QUIZ_SCORE);

        if (! $this->isUser()) {
            return [
                'eligible' => false,
                'video_completed' => false,
                'has_quiz' => false,
                'quiz_completed' => false,
                'quiz_passed' => false,
                'best_score' => null,
                'min_quiz_score' => $minScore,
                'reason' => 'Rating materi hanya dapat diisi oleh akun Pengguna.',
            ];
        }

        $videoCompleted = $this->hasCompletedMaterial($material);

        $activeQuizIds = $material->quizzes()
            ->whereHas('questions')
            ->pluck('id');

        $hasQuiz = $activeQuizIds->isNotEmpty();

        $bestScoreRaw = $hasQuiz
            ? $this->quizAttempts()
                ->whereIn('quiz_id', $activeQuizIds)
                ->whereNotNull('completed_at')
                ->max('score')
            : null;

        $quizCompleted = ! $hasQuiz || $bestScoreRaw !== null;
        $bestScore = $bestScoreRaw !== null ? (float) $bestScoreRaw : null;
        $quizPassed = ! $hasQuiz || ($bestScore !== null && $bestScore >= $minScore);

        if (! $videoCompleted) {
            $reason = $hasQuiz
                ? "Tonton video hingga selesai dan selesaikan kuis dengan skor minimal {$minScore} untuk membuka form rating."
                : 'Tonton video hingga selesai untuk membuka form rating.';

            return [
                'eligible' => false,
                'video_completed' => false,
                'has_quiz' => $hasQuiz,
                'quiz_completed' => $quizCompleted,
                'quiz_passed' => $quizPassed,
                'best_score' => $bestScore,
                'min_quiz_score' => $minScore,
                'reason' => $reason,
            ];
        }

        if ($hasQuiz && ! $quizCompleted) {
            return [
                'eligible' => false,
                'video_completed' => true,
                'has_quiz' => true,
                'quiz_completed' => false,
                'quiz_passed' => false,
                'best_score' => null,
                'min_quiz_score' => $minScore,
                'reason' => "Selesaikan kuis dengan skor minimal {$minScore} untuk membuka form rating.",
            ];
        }

        if ($hasQuiz && ! $quizPassed) {
            $formattedBest = rtrim(rtrim(number_format((float) $bestScore, 2, ',', '.'), '0'), ',');

            return [
                'eligible' => false,
                'video_completed' => true,
                'has_quiz' => true,
                'quiz_completed' => true,
                'quiz_passed' => false,
                'best_score' => $bestScore,
                'min_quiz_score' => $minScore,
                'reason' => "Skor kuis tertinggimu ({$formattedBest}) belum mencapai batas minimal {$minScore}. Ulangi kuis untuk membuka form rating.",
            ];
        }

        return [
            'eligible' => true,
            'video_completed' => true,
            'has_quiz' => $hasQuiz,
            'quiz_completed' => $quizCompleted,
            'quiz_passed' => $quizPassed,
            'best_score' => $bestScore,
            'min_quiz_score' => $minScore,
            'reason' => null,
        ];
    }

    public function eventRegistrations(): HasMany
    {
        return $this->hasMany(EventRegistration::class);
    }

    public function registeredEvents(): BelongsToMany
    {
        // withTrashed: event yang di-soft-delete tetap muncul di riwayat pendaftaran.
        return $this->belongsToMany(CareerEvent::class, 'event_registrations', 'user_id', 'event_id')
            ->withPivot(['id', 'status', 'registered_at', 'joined_at', 'checked_in_at', 'checked_out_at', 'cancelled_at'])
            ->withTrashed();
    }

    public function articles(): HasMany
    {
        return $this->hasMany(Article::class, 'super_admin_id');
    }

    public function heroSections(): HasMany
    {
        return $this->hasMany(HeroSection::class, 'super_admin_id');
    }

    public function testimonials(): HasMany
    {
        return $this->hasMany(Testimonial::class);
    }
}
