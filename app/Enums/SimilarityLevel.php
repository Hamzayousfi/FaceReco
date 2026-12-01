<?php

namespace App\Enums;

enum SimilarityLevel: string
{
    case VerySimilar = 'very_similar';
    case Similar = 'similar';
    case Moderate = 'moderate';

    /**
     * Map a cosine distance to a qualitative level using the configured
     * thresholds, or null when the faces are not similar enough to be a match.
     */
    public static function fromDistance(float $distance): ?self
    {
        /** @var array{very_similar: float, similar: float, moderate: float} $levels */
        $levels = config('facematch.matching.levels');

        return match (true) {
            $distance <= $levels['very_similar'] => self::VerySimilar,
            $distance <= $levels['similar'] => self::Similar,
            $distance <= $levels['moderate'] => self::Moderate,
            default => null,
        };
    }

    /**
     * The largest distance that still counts as a match.
     */
    public static function maximumDistance(): float
    {
        return (float) config('facematch.matching.levels.moderate');
    }

    public function label(): string
    {
        return match ($this) {
            self::VerySimilar => 'Very similar',
            self::Similar => 'Similar',
            self::Moderate => 'Moderate similarity',
        };
    }
}
