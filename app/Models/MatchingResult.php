<?php

namespace App\Models;

use App\Enums\SimilarityLevel;
use Database\Factories\MatchingResultFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $user_id
 * @property string $matched_user_id
 * @property string $matched_photo_id
 * @property float $distance
 * @property SimilarityLevel $level
 * @property string $model_version
 * @property Carbon|null $viewed_at
 * @property Carbon $computed_at
 * @property-read User $user
 * @property-read User $matchedUser
 * @property-read UserPhoto $matchedPhoto
 */
#[Fillable(['user_id', 'matched_user_id', 'matched_photo_id', 'distance', 'level', 'model_version', 'viewed_at', 'computed_at'])]
class MatchingResult extends Model
{
    /** @use HasFactory<MatchingResultFactory> */
    use HasFactory, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'distance' => 'float',
            'level' => SimilarityLevel::class,
            'viewed_at' => 'datetime',
            'computed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function matchedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'matched_user_id');
    }

    /** @return BelongsTo<UserPhoto, $this> */
    public function matchedPhoto(): BelongsTo
    {
        return $this->belongsTo(UserPhoto::class, 'matched_photo_id');
    }
}
