<?php

namespace Database\Factories;

use App\Enums\PhotoVisibility;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UserProfile>
 */
class UserProfileFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'display_name' => fake()->firstName(),
            'username' => fake()->unique()->lexify('user_??????????'),
            'date_of_birth' => fake()->dateTimeBetween('-60 years', '-19 years')->format('Y-m-d'),
            'gender' => null,
            'country' => fake()->randomElement(['DZ', 'FR', 'US', 'DE', 'GB', 'CA', 'ES', 'IT']),
            'city' => fake()->city(),
            'bio' => fake()->sentence(12),
            'interests' => fake()->randomElements(['music', 'travel', 'cooking', 'football', 'photography', 'reading', 'hiking'], 3),
            'languages' => fake()->randomElements(['English', 'French', 'Arabic', 'Spanish', 'German'], 2),
            'contact_method' => null,
            'contact_value' => null,
            'accepts_messages' => true,
            'photo_visibility' => PhotoVisibility::Matches,
            'field_visibility' => [],
            'completed_at' => now(),
        ];
    }

    public function incomplete(): static
    {
        return $this->state(['completed_at' => null]);
    }
}
