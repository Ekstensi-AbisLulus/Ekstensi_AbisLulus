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
