<?php

namespace Database\Factories;

use App\Enums\SimilarityLevel;
use App\Models\MatchingResult;
use App\Models\User;
use App\Models\UserPhoto;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MatchingResult>
 */
class MatchingResultFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'matched_user_id' => User::factory(),
            'matched_photo_id' => fn (array $attributes) => UserPhoto::factory()->primary()->create(['user_id' => $attributes['matched_user_id']])->id,
            'distance' => 0.4,
            'level' => SimilarityLevel::VerySimilar,
            'model_version' => config('facematch.embedding.model_version'),
            'computed_at' => now(),
        ];
    }
}
