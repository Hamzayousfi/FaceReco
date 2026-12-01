<?php

namespace Database\Factories;

use App\Models\FaceEmbedding;
use App\Models\UserPhoto;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FaceEmbedding>
 */
class FaceEmbeddingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_photo_id' => UserPhoto::factory()->primary(),
            'user_id' => fn (array $attributes): string => UserPhoto::query()->whereKey($attributes['user_photo_id'])->valueOrFail('user_id'),
            'embedding' => self::unitVector(),
            'model_version' => config('facematch.embedding.model_version'),
            'quality_score' => 0.9,
            'is_searchable' => false,
        ];
    }

    /**
     * A unit vector at a chosen cosine similarity to the first basis vector,
     * for building embeddings with exactly known distances.
     *
     * @return list<float>
     */
    public static function unitVector(float $cosineToBase = 1.0, int $axis = 1): array
    {
        $vector = array_fill(0, (int) config('facematch.embedding.dimensions'), 0.0);
        $vector[0] = $cosineToBase;
        $vector[$axis] = sqrt(max(0.0, 1.0 - $cosineToBase ** 2));

        return array_values($vector);
    }
}
