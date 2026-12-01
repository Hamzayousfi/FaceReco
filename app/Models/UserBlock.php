<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $blocker_id
 * @property string $blocked_id
 * @property-read User $blocked
 */
#[Fillable(['blocker_id', 'blocked_id'])]
class UserBlock extends Model
{
    use HasUuids;

    /** @return BelongsTo<User, $this> */
    public function blocker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocker_id');
    }

    /** @return BelongsTo<User, $this> */
    public function blocked(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocked_id');
    }

    /**
     * Blocks in either direction between two users.
     *
     * @param  Builder<UserBlock>  $query
     */
    public function scopeBetween(Builder $query, string $firstUserId, string $secondUserId): void
    {
        $query->where(function (Builder $query) use ($firstUserId, $secondUserId): void {
            $query->where(['blocker_id' => $firstUserId, 'blocked_id' => $secondUserId])
                ->orWhere(fn (Builder $query) => $query->where(['blocker_id' => $secondUserId, 'blocked_id' => $firstUserId]));
        });
    }
}
