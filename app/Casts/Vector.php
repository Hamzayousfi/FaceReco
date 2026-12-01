<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Casts a pgvector column to and from a list of floats.
 *
 * @implements CastsAttributes<list<float>|null, list<float>|null>
 */
class Vector implements CastsAttributes
{
    /**
     * @param  array<string, mixed>  $attributes
     * @return list<float>|null
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?array
    {
        if ($value === null) {
            return null;
        }

        return array_map(floatval(...), explode(',', trim((string) $value, '[]')));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : self::toLiteral($value);
    }

    /**
     * Build the pgvector text literal for a list of floats.
     *
     * @param  array<int, mixed>  $values
     */
    public static function toLiteral(array $values): string
    {
        foreach ($values as $component) {
            if (! (is_int($component) || is_float($component)) || ! is_finite((float) $component)) {
                throw new InvalidArgumentException('Vector components must be finite numbers.');
            }
        }

        return '['.implode(',', array_map(fn (float|int $component): string => rtrim(rtrim(sprintf('%.9F', $component), '0'), '.'), $values)).']';
    }
}
