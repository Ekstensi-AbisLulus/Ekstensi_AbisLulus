<?php

namespace App\Models;

use App\Enums\AttendanceStatus;
use App\Enums\RegistrationStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventRegistration extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'event_id',
        'status',
        'registered_at',
        'joined_at',
        'checked_in_at',
        'checked_out_at',
        'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => RegistrationStatus::class,
            'registered_at' => 'datetime',
            'joined_at' => 'datetime',
            'checked_in_at' => 'datetime',
            'checked_out_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /**
     * Status kehadiran untuk tampilan (riwayat, daftar peserta). Butuh relasi "event"
     * (withTrashed) untuk menentukan apakah kegiatan sudah selesai.
     */
    public function attendanceStatus(): AttendanceStatus
    {
        if ($this->status === RegistrationStatus::Cancelled) {
            return AttendanceStatus::Cancelled;
        }

        $checkedIn = $this->checked_in_at !== null;
        $checkedOut = $this->checked_out_at !== null;

        if (($checkedIn && $checkedOut) || $this->status === RegistrationStatus::Attended) {
            return AttendanceStatus::Full;
        }

        if ($checkedIn || $checkedOut) {
            return AttendanceStatus::Partial;
        }

        if ($this->status === RegistrationStatus::Absent || ($this->event?->end_at?->isPast() ?? false)) {
            return AttendanceStatus::Absent;
        }

        return AttendanceStatus::Upcoming;
    }

    /**
     * Pendaftaran yang dihitung "dihadiri": check-in & check-out lengkap, atau status attended.
     */
    public function scopeAttendedFully(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query
            ->where('status', RegistrationStatus::Attended)
            ->orWhere(fn (Builder $query) => $query
                ->where('status', '!=', RegistrationStatus::Cancelled)
                ->whereNotNull('checked_in_at')
                ->whereNotNull('checked_out_at')));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Event tetap terbaca walau sudah di-soft-delete (riwayat pendaftaran).
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(CareerEvent::class, 'event_id')->withTrashed();
    }
}
