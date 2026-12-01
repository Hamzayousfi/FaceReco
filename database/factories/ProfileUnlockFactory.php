<?php

namespace Database\Factories;

use App\Enums\UnlockStatus;
use App\Models\Payment;
use App\Models\ProfileUnlock;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProfileUnlock>
 */
class ProfileUnlockFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'target_user_id' => User::factory(),
            'payment_id' => fn (array $attributes) => Payment::factory()->succeeded()->create([
                'user_id' => $attributes['user_id'],
                'target_user_id' => $attributes['target_user_id'],
            ])->id,
            'amount_minor' => 100,
            'currency' => 'USD',
            'status' => UnlockStatus::Active,
        ];
    }
}
