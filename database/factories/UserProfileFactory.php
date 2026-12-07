<?php

namespace Database\Factories;

use App\Enums\EducationLevel;
use App\Enums\Gender;
use App\Enums\OrganizationType;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UserProfile>
 */
class UserProfileFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'phone' => '08'.fake()->numerify('##########'),
            'education_level' => fake()->randomElement(EducationLevel::cases()),
            'institution' => fake()->randomElement(['SMKN 1 Bandung', 'SMAN 3 Bandung', 'Telkom University', 'Universitas Padjadjaran']),
            'graduation_year' => fake()->numberBetween(2022, 2026),
            'bio' => fake()->sentence(12),
            'birth_date' => fake()->dateTimeBetween('-24 years', '-17 years')->format('Y-m-d'),
            'gender' => fake()->randomElement(Gender::cases()),
            'address' => fake()->city(),
            'linkedin_url' => null,
            'avatar_path' => null,
            'organization_type' => null,
            'organization_name' => null,
            'organization_description' => null,
            'instagram_url' => null,
            'website_url' => null,
            'join_url' => null,
        ];
    }

    /**
     * Profil admin yang mewakili organisasi/komunitas.
     */
    public function organization(OrganizationType $type = OrganizationType::Community): static
    {
        return $this->state(fn () => [
            'organization_type' => $type,
            'organization_name' => 'Komunitas '.fake()->city(),
            'organization_description' => fake()->sentence(15),
            'instagram_url' => 'https://instagram.com/'.fake()->userName(),
            'website_url' => 'https://'.fake()->domainName(),
            'join_url' => 'https://forms.gle/'.fake()->regexify('[A-Za-z0-9]{10}'),
        ]);
    }
}
