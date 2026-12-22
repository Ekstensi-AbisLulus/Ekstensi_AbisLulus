<?php

namespace App\Enums;

/**
 * Kondisi tombol pendaftaran kegiatan untuk seorang pengunjung (TAMPILAN, tidak disimpan).
 * Ditentukan oleh CareerEvent::registrationState().
 */
enum RegistrationState: string
{
    case Guest = 'guest';
    case NotAllowed = 'not_allowed';
    case CanRegister = 'can_register';
    case Registered = 'registered';
    case Full = 'full';
    case Closed = 'closed';
    case Started = 'started';
    case Ended = 'ended';
    case Cancelled = 'cancelled';

    /**
     * Teks tombol / badge.
     */
    public function label(): string
    {
        return match ($this) {
            self::Guest => 'Masuk untuk mendaftar',
            self::NotAllowed => 'Pendaftaran hanya untuk pengguna',
            self::CanRegister => 'Daftar',
            self::Registered => 'Terdaftar',
            self::Full => 'Kuota Penuh',
            self::Closed => 'Pendaftaran Ditutup',
            self::Started => 'Kegiatan Sudah Dimulai',
            self::Ended => 'Kegiatan Telah Berakhir',
            self::Cancelled => 'Kegiatan Dibatalkan',
        };
    }

    /**
     * Keterangan di bawah tombol; null bila tidak perlu.
     */
    public function reason(): ?string
    {
        return match ($this) {
            self::Guest => 'Masuk dengan akun pengguna untuk mendaftar kegiatan ini.',
            self::NotAllowed => 'Akun admin tidak dapat mendaftar kegiatan.',
            self::CanRegister => null,
            self::Registered => 'Kamu sudah terdaftar di kegiatan ini.',
            self::Full => 'Slot akan terbuka bila ada peserta yang membatalkan.',
            self::Closed => 'Batas waktu pendaftaran kegiatan ini sudah lewat.',
            self::Started => 'Pendaftaran ditutup karena kegiatan sudah dimulai.',
            self::Ended => 'Kegiatan ini sudah selesai dilaksanakan.',
            self::Cancelled => 'Kegiatan ini dibatalkan oleh penyelenggara.',
        };
    }

    /**
     * Pesan flash saat aksi daftar ditolak.
     */
    public function rejectionMessage(): string
    {
        return match ($this) {
            self::Guest => 'Masuk terlebih dahulu untuk mendaftar.',
            self::NotAllowed => 'Pendaftaran hanya untuk pengguna.',
            self::CanRegister => '',
            self::Registered => 'Kamu sudah terdaftar di kegiatan ini.',
            self::Full => 'Kuota kegiatan sudah penuh.',
            self::Closed => 'Pendaftaran kegiatan ini sudah ditutup.',
            self::Started => 'Kegiatan sudah dimulai, pendaftaran ditutup.',
            self::Ended => 'Kegiatan sudah berakhir.',
            self::Cancelled => 'Kegiatan ini dibatalkan oleh penyelenggara.',
        };
    }

    /**
     * Tombol nonaktif (pendaftaran tidak mungkin dilakukan).
     */
    public function isBlocked(): bool
    {
        return in_array($this, [self::Full, self::Closed, self::Started, self::Ended, self::Cancelled], true);
    }
}
