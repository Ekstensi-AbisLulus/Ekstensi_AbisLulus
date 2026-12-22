<?php

namespace App\Models;

use App\Enums\EventCategory;
use App\Enums\EventPlatform;
use App\Enums\EventStatus;
use App\Enums\RegistrationState;
use App\Enums\RegistrationStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

class CareerEvent extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * Link meeting bisa dibuka peserta mulai N menit sebelum kegiatan dimulai.
     */
    public const JOIN_OPENS_MINUTES_BEFORE = 15;

    protected $fillable = [
        'admin_id',
        'title',
        'description',
        'start_at',
        'end_at',
        'registration_closes_at',
        'meeting_url',
        'platform',
        'capacity',
        'checkin_code',
        'checkout_code',
        'checkin_window_minutes',
        'checkout_window_minutes',
        'status',
        'category',
        'thumbnail_url',
    ];

    /**
     * Kode presensi tersimpan ter-hash; cocokkan dengan Hash::check().
     */
    protected $hidden = [
        'checkin_code',
        'checkout_code',
        // Link meeting tidak boleh ikut ter-serialisasi ke halaman pengguna (PRD §7 F6).
        'meeting_url',
    ];

    protected function casts(): array
    {
        return [
            'start_at' => 'datetime',
            'end_at' => 'datetime',
            'registration_closes_at' => 'datetime',
            'capacity' => 'integer',
            'checkin_code' => 'hashed',
            'checkout_code' => 'hashed',
            'checkin_window_minutes' => 'integer',
            'checkout_window_minutes' => 'integer',
            'platform' => EventPlatform::class,
            'status' => EventStatus::class,
            'category' => EventCategory::class,
        ];
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(EventRegistration::class, 'event_id');
    }

    /**
     * Pendaftaran yang memakai kursi (semua kecuali yang dibatalkan).
     */
    public function activeRegistrations(): HasMany
    {
        return $this->registrations()->where('status', '!=', RegistrationStatus::Cancelled);
    }

    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'event_registrations', 'event_id', 'user_id')
            ->withPivot(['id', 'status', 'registered_at', 'joined_at', 'checked_in_at', 'checked_out_at', 'cancelled_at']);
    }

    public function scopePublished(Builder $query): void
    {
        $query->where('status', EventStatus::Published);
    }

    public function scopeUpcoming(Builder $query): void
    {
        $query->where('start_at', '>', now());
    }

    /**
     * Kegiatan published yang waktu selesainya sudah lewat. Hanya untuk tampilan;
     * status di database tidak diubah.
     */
    public function hasEnded(): bool
    {
        return $this->status === EventStatus::Published && ($this->end_at?->isPast() ?? false);
    }

    /**
     * Boleh dihapus bila draf/dibatalkan/selesai, sudah berakhir, atau tanpa pendaftar aktif.
     * Selain itu admin harus membatalkan kegiatan dulu agar peserta tahu (PBI-21).
     */
    public function isDeletable(int $activeCount): bool
    {
        return in_array($this->status, [EventStatus::Draft, EventStatus::Cancelled, EventStatus::Completed], true)
            || ($this->end_at?->isPast() ?? false)
            || $activeCount === 0;
    }

    /**
     * Sudah dimulai tetapi belum selesai.
     */
    public function isOngoing(): bool
    {
        return $this->start_at?->isPast() && $this->end_at?->isFuture();
    }

    public function startsToday(): bool
    {
        return (bool) $this->start_at?->isFuture() && $this->start_at->isToday();
    }

    public function startsTomorrow(): bool
    {
        return (bool) $this->start_at?->isTomorrow();
    }

    /**
     * Jumlah pendaftar aktif; memakai hasil withCount('activeRegistrations') bila sudah dimuat.
     */
    public function activeRegistrationCount(): int
    {
        return $this->active_registrations_count ?? $this->activeRegistrations()->count();
    }

    /**
     * Kondisi tombol pendaftaran untuk pengunjung ini. Satu sumber aturan untuk halaman
     * detail dan aksi daftar/batal. Urutan: kondisi kegiatan dulu, lalu peran, lalu kuota.
     */
    public function registrationState(?User $user): RegistrationState
    {
        if ($this->status === EventStatus::Cancelled) {
            return RegistrationState::Cancelled;
        }

        if ($this->status === EventStatus::Completed || ($this->end_at?->isPast() ?? false)) {
            return RegistrationState::Ended;
        }

        if ($this->start_at?->isPast()) {
            return RegistrationState::Started;
        }

        if ($user === null) {
            return RegistrationState::Guest;
        }

        if (! $user->isUser()) {
            return RegistrationState::NotAllowed;
        }

        if ($this->activeRegistrations()->where('user_id', $user->id)->exists()) {
            return RegistrationState::Registered;
        }

        if ($this->status !== EventStatus::Published || ($this->registration_closes_at?->isPast() ?? false)) {
            return RegistrationState::Closed;
        }

        if ($this->capacity !== null && $this->activeRegistrationCount() >= $this->capacity) {
            return RegistrationState::Full;
        }

        return RegistrationState::CanRegister;
    }

    public function joinOpensAt(): Carbon
    {
        return $this->start_at->copy()->subMinutes(self::JOIN_OPENS_MINUTES_BEFORE);
    }

    /**
     * Alasan peserta belum/tidak bisa membuka link meeting; null = boleh gabung.
     * Dipakai route events.join dan tombol "Gabung Sesi".
     */
    public function joinBlockReason(?EventRegistration $registration): ?string
    {
        if ($registration === null || $registration->status !== RegistrationStatus::Registered) {
            return 'Kamu belum terdaftar di kegiatan ini.';
        }

        if ($this->status === EventStatus::Cancelled) {
            return 'Kegiatan ini dibatalkan oleh penyelenggara.';
        }

        if ($this->status === EventStatus::Completed || $this->end_at->isPast()) {
            return 'Kegiatan sudah berakhir.';
        }

        if ($this->status !== EventStatus::Published) {
            return 'Kegiatan ini belum dapat diikuti.';
        }

        if ($this->joinOpensAt()->isFuture()) {
            return 'Link dapat dibuka '.self::JOIN_OPENS_MINUTES_BEFORE.' menit sebelum kegiatan dimulai (pukul '
                .$this->joinOpensAt()->format('H:i').' WIB).';
        }

        return null;
    }

    /**
     * Sisa kuota; null = tanpa batas. Hanya pendaftaran yang dibatalkan yang tidak dihitung
     * (peserta berstatus "absent" tetap memakai kursi karena tidak membatalkan).
     */
    protected function remainingSeats(): Attribute
    {
        return Attribute::get(function (): ?int {
            if ($this->capacity === null) {
                return null;
            }

            $taken = $this->registrations()
                ->whereIn('status', [RegistrationStatus::Registered, RegistrationStatus::Attended, RegistrationStatus::Absent])
                ->count();

            return max(0, $this->capacity - $taken);
        });
    }

    /**
     * URL tampilan sampul untuk path storage lokal maupun URL eksternal.
     */
    public function thumbnailSrc(): ?string
    {
        if (blank($this->thumbnail_url)) {
            return null;
        }

        if (static::isExternalPath($this->thumbnail_url)) {
            return $this->thumbnail_url;
        }

        return Storage::disk('public')->url($this->thumbnail_url);
    }

    /**
     * Hapus file sampul dari storage lokal bila bukan URL eksternal.
     */
    public function deleteStoredThumbnail(): void
    {
        if (blank($this->thumbnail_url) || static::isExternalPath($this->thumbnail_url)) {
            return;
        }

        if (Storage::disk('public')->exists($this->thumbnail_url)) {
            Storage::disk('public')->delete($this->thumbnail_url);
        }
    }

    private static function isExternalPath(string $path): bool
    {
        return str_starts_with($path, 'http://')
            || str_starts_with($path, 'https://')
            || str_starts_with($path, '/');
    }
}
