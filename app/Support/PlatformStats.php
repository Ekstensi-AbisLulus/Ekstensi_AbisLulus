<?php

namespace App\Support;

use App\Enums\EventStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\CareerEvent;
use App\Models\Course;
use App\Models\LearningMaterial;
use App\Models\User;

class PlatformStats
{
    /**
     * Ringkasan angka empat kartu utama platform (dipakai ulang oleh Dashboard Super Admin & Admin).
     * Seluruh perhitungan memakai query agregat tanpa memuat semua baris ke memori.
     *
     * @return array{
     *     users: array{total: int, active: int, inactive: int},
     *     admins: array{total: int, active: int, inactive: int},
     *     elearning: array{total: int, published: int, draft: int, courses: int},
     *     events: array{total: int, upcoming: int, completed: int}
     * }
     */
    public static function summary(): array
    {
        $userRow = User::query()
            ->whereIn('role', [UserRole::User->value, UserRole::Admin->value])
            ->selectRaw('SUM(CASE WHEN role = ? THEN 1 ELSE 0 END) as users_total', [UserRole::User->value])
            ->selectRaw('SUM(CASE WHEN role = ? AND status = ? THEN 1 ELSE 0 END) as users_active', [
                UserRole::User->value,
                UserStatus::Active->value,
            ])
            ->selectRaw('SUM(CASE WHEN role = ? AND status = ? THEN 1 ELSE 0 END) as users_inactive', [
                UserRole::User->value,
                UserStatus::Inactive->value,
            ])
            ->selectRaw('SUM(CASE WHEN role = ? THEN 1 ELSE 0 END) as admins_total', [UserRole::Admin->value])
            ->selectRaw('SUM(CASE WHEN role = ? AND status = ? THEN 1 ELSE 0 END) as admins_active', [
                UserRole::Admin->value,
                UserStatus::Active->value,
            ])
            ->selectRaw('SUM(CASE WHEN role = ? AND status = ? THEN 1 ELSE 0 END) as admins_inactive', [
                UserRole::Admin->value,
                UserStatus::Inactive->value,
            ])
            ->first();

        $materialRow = LearningMaterial::query()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN is_published = 1 THEN 1 ELSE 0 END) as published')
            ->selectRaw('SUM(CASE WHEN is_published = 0 THEN 1 ELSE 0 END) as draft')
            ->first();

        $coursesTotal = Course::query()->count();

        $now = now()->toDateTimeString();

        $eventRow = CareerEvent::query()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN status = ? AND start_at > ? THEN 1 ELSE 0 END) as upcoming', [
                EventStatus::Published->value,
                $now,
            ])
            ->selectRaw('SUM(CASE WHEN end_at < ? AND status NOT IN (?, ?) THEN 1 ELSE 0 END) as completed', [
                $now,
                EventStatus::Cancelled->value,
                EventStatus::Draft->value,
            ])
            ->first();

        return [
            'users' => [
                'total' => (int) ($userRow?->users_total ?? 0),
                'active' => (int) ($userRow?->users_active ?? 0),
                'inactive' => (int) ($userRow?->users_inactive ?? 0),
            ],
            'admins' => [
                'total' => (int) ($userRow?->admins_total ?? 0),
                'active' => (int) ($userRow?->admins_active ?? 0),
                'inactive' => (int) ($userRow?->admins_inactive ?? 0),
            ],
            'elearning' => [
                'total' => (int) ($materialRow?->total ?? 0),
                'published' => (int) ($materialRow?->published ?? 0),
                'draft' => (int) ($materialRow?->draft ?? 0),
                'courses' => (int) $coursesTotal,
            ],
            'events' => [
                'total' => (int) ($eventRow?->total ?? 0),
                'upcoming' => (int) ($eventRow?->upcoming ?? 0),
                'completed' => (int) ($eventRow?->completed ?? 0),
            ],
        ];
    }
}
