<?php

namespace App\Enums;

/**
 * Status kehadiran peserta kegiatan untuk TAMPILAN (dihitung dari kolom event_registrations,
 * tidak disimpan di database). Dipakai riwayat pengguna; fitur presensi (U3) sebaiknya
 * memakai EventRegistration::attendanceStatus() agar aturannya satu sumber.
 */
enum AttendanceStatus: string
{
    use HasValues;

    case Full = 'full';
    case Partial = 'partial';
    case Absent = 'absent';
    case Cancelled = 'cancelled';
    case Upcoming = 'upcoming';

    public function label(): string
    {
        return match ($this) {
            self::Full => 'Hadir penuh',
            self::Partial => 'Tidak lengkap',
            self::Absent => 'Tidak hadir',
            self::Cancelled => 'Dibatalkan',
            self::Upcoming => 'Belum berlangsung',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Full => 'text-bg-success',
            self::Partial => 'text-bg-warning',
            self::Absent => 'text-bg-danger',
            self::Cancelled => 'text-bg-secondary',
            self::Upcoming => 'text-bg-light border',
        };
    }
}
