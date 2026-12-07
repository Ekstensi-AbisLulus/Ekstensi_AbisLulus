<?php

namespace Database\Factories;

use App\Models\LearningMaterial;
use App\Models\MaterialProgress;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MaterialProgress>
 */
class MaterialProgressFactory extends Factory
{
    public function definition(): array
    {
        $duration = fake()->numberBetween(300, 1800);

        return [
            'user_id' => User::factory(),
            'material_id' => LearningMaterial::factory(),
            'max_watched_seconds' => fake()->numberBetween(0, $duration - 1),
            'duration_seconds' => $duration,
            'completed_at' => null,
            'last_seen_at' => now(),
        ];
    }

    public function completed(): static
    {
        return $this->state(fn (array $attributes) => [
            'max_watched_seconds' => $attributes['duration_seconds'] ?? 600,
            'completed_at' => now(),
        ]);
    }
}
