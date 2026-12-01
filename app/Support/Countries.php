<?php

namespace App\Support;

use ResourceBundle;

/**
 * ISO 3166-1 alpha-2 countries with English names, read from ICU data.
 */
class Countries
{
    private const array NON_COUNTRIES = ['AC', 'CP', 'CQ', 'DG', 'EA', 'EU', 'EZ', 'IC', 'QO', 'TA', 'UN', 'XA', 'XB', 'ZZ'];

    /** @var array<string, string>|null */
    private static ?array $countries = null;

    /**
     * @return array<string, string> Country names keyed by code, sorted by name.
     */
    public static function all(): array
    {
        if (self::$countries !== null) {
            return self::$countries;
        }

        $countries = [];
        $bundle = ResourceBundle::create('en', 'ICUDATA-region');

        foreach ($bundle?->get('Countries') ?? [] as $code => $name) {
            $code = (string) $code;

            if (preg_match('/^[A-Z]{2}$/', $code) === 1 && ! in_array($code, self::NON_COUNTRIES, true)) {
                $countries[$code] = (string) $name;
            }
        }

        asort($countries);

        return self::$countries = $countries;
    }

    /**
     * @return list<string>
     */
    public static function codes(): array
    {
        return array_keys(self::all());
    }

    public static function name(?string $code): ?string
    {
        return $code === null ? null : (self::all()[$code] ?? $code);
    }

    /**
     * @return list<array{code: string, name: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (string $code, string $name): array => ['code' => $code, 'name' => $name],
            array_keys(self::all()),
            array_values(self::all()),
        );
    }
}
