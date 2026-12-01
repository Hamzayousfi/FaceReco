<?php

namespace App\Models;

use App\Casts\Vector;
use Database\Factories\FaceEmbeddingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Biometric data: the embedding is never serialized, logged or shown in any UI.
 *
 * @property string $id
 * @property string $user_id
 * @property string $user_photo_id
 * @property list<float> $embedding
 * @property string $model_version
 * @property float|null $quality_score
 * @property bool $is_searchable
 * @property-read User $user
 * @property-read UserPhoto $photo
 */
#[Fillable(['user_id', 'user_photo_id', 'embedding', 'model_version', 'quality_score', 'is_searchable'])]
#[Hidden(['embedding'])]
class FaceEmbedding extends Model
{
    /** @use HasFactory<FaceEmbeddingFactory> */
    use HasFactory, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'embedding' => Vector::class,
            'quality_score' => 'float',
            'is_searchable' => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<UserPhoto, $this> */
    public function photo(): BelongsTo
    {
        return $this->belongsTo(UserPhoto::class, 'user_photo_id');
    }
}
