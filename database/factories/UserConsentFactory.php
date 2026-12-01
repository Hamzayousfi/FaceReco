<?php

namespace Database\Factories;

use App\Enums\ConsentType;
use App\Models\User;
use App\Models\UserConsent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UserConsent>
 */
class UserConsentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => ConsentType::BiometricMatching,
            'policy_version' => config('facematch.consent.policy_version'),
            'granted_at' => now(),
            'withdrawn_at' => null,
        ];
    }
}
