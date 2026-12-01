<?php

namespace Database\Factories;

use App\Models\MatchingPreference;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MatchingPreference>
 */
class MatchingPreferenceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'is_discoverable' => true,
            'hide_viewed' => false,
        ];
    }
}
