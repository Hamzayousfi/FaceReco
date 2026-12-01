<?php

namespace Database\Factories;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'target_user_id' => User::factory(),
            'provider' => 'sandbox',
            'provider_reference' => 'sbx_'.Str::lower(Str::random(24)),
            'idempotency_key' => Str::lower(Str::random(48)),
            'amount_minor' => 100,
            'currency' => 'USD',
            'status' => PaymentStatus::Processing,
        ];
    }

    public function succeeded(): static
    {
        return $this->state(['status' => PaymentStatus::Succeeded, 'paid_at' => now()]);
    }
}
