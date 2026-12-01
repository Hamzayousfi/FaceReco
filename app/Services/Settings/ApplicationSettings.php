<?php

namespace App\Services\Settings;

use App\Models\ApplicationSetting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * Administrator-editable settings, falling back to configuration defaults.
 */
class ApplicationSettings
{
    private const string CACHE_KEY = 'application-settings';

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        /** @var array<string, mixed> */
        return Cache::rememberForever(self::CACHE_KEY, fn (): array => ApplicationSetting::query()->pluck('value', 'key')->all());
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->all()[$key] ?? $default;
    }

    public function set(string $key, mixed $value, ?User $actor = null): void
    {
        ApplicationSetting::query()->updateOrCreate(['key' => $key], ['value' => $value, 'updated_by' => $actor?->id]);

        Cache::forget(self::CACHE_KEY);
    }

    public function unlockPriceMinor(): int
    {
        return (int) $this->get('unlock_price_minor', config('facematch.unlock.default_price_minor'));
    }

    public function unlockCurrency(): string
    {
        return strtoupper((string) $this->get('unlock_currency', config('facematch.unlock.default_currency')));
    }

    /**
     * @return list<string>
     */
    public function supportedCurrencies(): array
    {
        /** @var list<string> $currencies */
        $currencies = $this->get('supported_currencies', [$this->unlockCurrency()]);

        return array_values(array_unique(array_map(strtoupper(...), $currencies)));
    }

    public function termsVersion(): string
    {
        return (string) $this->get('terms_version', config('facematch.legal.terms_version'));
    }

    public function privacyVersion(): string
    {
        return (string) $this->get('privacy_version', config('facematch.legal.privacy_version'));
    }

    public function consentPolicyVersion(): string
    {
        return (string) $this->get('consent_policy_version', config('facematch.consent.policy_version'));
    }

    /**
     * The unlock price formatted for display, e.g. "$1.00" style "1.00 USD".
     */
    public function formattedUnlockPrice(): string
    {
        return number_format($this->unlockPriceMinor() / 100, 2).' '.$this->unlockCurrency();
    }
}
