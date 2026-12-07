<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\LearningMaterial;
use App\Models\MaterialProgress;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Data demo "Materi Populer" di landing page: beberapa user demo membuka materi
 * dengan jumlah berbeda agar urutan populer terlihat. Fitur A1 (progres video)
 * belum ada, jadi material_progress diisi langsung. Aman dijalankan ulang.
 */
class PopularMaterialSeeder extends Seeder
{
    /**
     * Jumlah user yang membuka materi ke-n (urut id materi yang tampil publik).
     */
    private const LEARNERS_PER_MATERIAL = [5, 4, 4, 3, 2, 2, 1];

    public function run(): void
    {
        if (app()->isProduction()) {
            return;
        }

        $users = User::query()->where('role', UserRole::User)->orderBy('id')->get();
        if ($users->isEmpty()) {
            return;
        }

        $materials = LearningMaterial::visible()
            ->orderBy('id')
            ->take(count(self::LEARNERS_PER_MATERIAL))
            ->get();

        foreach ($materials as $index => $material) {
            $learners = $users->take(self::LEARNERS_PER_MATERIAL[$index]);

            foreach ($learners->values() as $order => $user) {
                // Sebagian selesai ditonton, sebagian masih berjalan.
                $completed = ($index + $order) % 2 === 0;
                $duration = $material->duration_seconds ?? 600;
                $lastSeenAt = now()->subDays($index + $order)->subHours($order + 1);

                // firstOrCreate: progres user1 dari ProfileHistorySeeder tidak ditimpa.
                MaterialProgress::firstOrCreate(
                    ['user_id' => $user->id, 'material_id' => $material->id],
                    [
                        'max_watched_seconds' => $completed ? $duration : (int) round($duration * 0.5),
                        'duration_seconds' => $material->duration_seconds,
                        'completed_at' => $completed ? $lastSeenAt : null,
                        'last_seen_at' => $lastSeenAt,
                    ],
                );
            }
        }
    }
}
