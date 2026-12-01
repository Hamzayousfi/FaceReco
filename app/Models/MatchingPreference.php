<?php

namespace App\Models;

use Database\Factories\MatchingPreferenceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $user_id
 * @property bool $is_discoverable
 * @property bool $hide_viewed
 * @property int|null $min_age
 * @property int|null $max_age
 * @property list<string>|null $countries
 */
#[Fillable(['is_discoverable', 'hide_viewed', 'min_age', 'max_age', 'countries'])]
class MatchingPreference extends Model
{
    /** @use HasFactory<MatchingPreferenceFactory> */
    use HasFactory, HasUuids;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_discoverable' => true,
        'hide_viewed' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_discoverable' => 'boolean',
            'hide_viewed' => 'boolean',
            'min_age' => 'integer',
            'max_age' => 'integer',
            'countries' => 'array',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
