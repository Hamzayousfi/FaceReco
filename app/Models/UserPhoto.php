<?php

namespace App\Models;

use App\Enums\PhotoStatus;
use Database\Factories\UserPhotoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $user_id
 * @property string $disk
 * @property string $path
 * @property string $thumbnail_path
 * @property string $mime_type
 * @property int $size_bytes
 * @property int $width
 * @property int $height
 * @property string $content_hash
 * @property bool $is_primary
 * @property PhotoStatus $status
 * @property string|null $failure_code
 * @property string|null $failure_message
 * @property float|null $quality_score
 * @property int $processing_attempts
 * @property Carbon|null $processed_at
 * @property Carbon|null $created_at
 * @property-read User $user
 * @property-read FaceEmbedding|null $embedding
 */
#[Fillable([
    'disk', 'path', 'thumbnail_path', 'mime_type', 'size_bytes', 'width', 'height', 'content_hash', 'is_primary',
    'status', 'failure_code', 'failure_message', 'quality_score', 'processing_attempts', 'processed_at',
])]
#[Hidden(['disk', 'path', 'thumbnail_path', 'content_hash'])]
class UserPhoto extends Model
{
    /** @use HasFactory<UserPhotoFactory> */
    use HasFactory, HasUuids;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'pending',
        'is_primary' => false,
        'processing_attempts' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'status' => PhotoStatus::class,
            'quality_score' => 'float',
            'processed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasOne<FaceEmbedding, $this> */
    public function embedding(): HasOne
    {
        return $this->hasOne(FaceEmbedding::class);
    }
}
