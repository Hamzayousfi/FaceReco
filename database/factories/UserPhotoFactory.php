<?php

namespace Database\Factories;

use App\Enums\PhotoStatus;
use App\Models\User;
use App\Models\UserPhoto;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<UserPhoto>
 */
class UserPhotoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = (string) Str::uuid();

        return [
            'user_id' => User::factory(),
            'disk' => config('facematch.photos.disk'),
            'path' => "photos/factory/{$name}.jpg",
            'thumbnail_path' => "photos/factory/{$name}_thumb.jpg",
            'mime_type' => 'image/jpeg',
            'size_bytes' => 120_000,
            'width' => 800,
            'height' => 1000,
            'content_hash' => hash('sha256', $name),
            'is_primary' => false,
            'status' => PhotoStatus::Pending,
        ];
    }

    public function processed(): static
    {
        return $this->state(['status' => PhotoStatus::Processed, 'processed_at' => now(), 'quality_score' => 0.9]);
    }

    public function primary(): static
    {
        return $this->processed()->state(['is_primary' => true]);
    }
}
