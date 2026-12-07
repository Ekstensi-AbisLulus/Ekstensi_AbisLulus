<?php

namespace Database\Factories;

use App\Models\Course;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Course>
 */
class CourseFactory extends Factory
{
    public function definition(): array
    {
        return [
            'admin_id' => User::factory()->admin(),
            'title' => 'Kelas '.rtrim(fake()->sentence(3), '.'),
            'description' => fake()->paragraph(2),
            'thumbnail_url' => 'https://picsum.photos/seed/'.fake()->unique()->word().'/640/360',
            'is_published' => true,
        ];
    }

    public function unpublished(): static
    {
        return $this->state(fn () => ['is_published' => false]);
    }
}
