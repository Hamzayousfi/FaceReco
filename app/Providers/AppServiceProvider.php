<?php

namespace App\Providers;

use App\Contracts\FaceAnalysisClient;
use App\Contracts\PaymentGatewayInterface;
use App\Models\User;
use App\Services\Ai\HttpFaceAnalysisClient;
use App\Services\Payments\PaymentGatewayManager;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(FaceAnalysisClient::class, HttpFaceAnalysisClient::class);
        $this->app->singleton(PaymentGatewayManager::class);
        $this->app->bind(PaymentGatewayInterface::class, fn ($app) => $app->make(PaymentGatewayManager::class)->default());
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureTrustedProxies();
        $this->configureAuthorization();
        $this->configureRateLimiting();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        Model::preventLazyLoading(! app()->isProduction());
        Model::preventSilentlyDiscardingAttributes(! app()->isProduction());

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    protected function configureTrustedProxies(): void
    {
        $proxies = (string) config('facematch.trusted_proxies');

        if ($proxies !== '') {
            TrustProxies::at($proxies === '*' ? '*' : array_map(trim(...), explode(',', $proxies)));
        }
    }

    protected function configureAuthorization(): void
    {
        Gate::define('access-admin', fn (User $user): bool => $user->isAdministrator() && ! $user->isSuspended());
    }

    /**
     * Per-user limits that slow down scraping, spam and abuse.
     */
    protected function configureRateLimiting(): void
    {
        $byUser = fn (Request $request): string => (string) ($request->user()?->getAuthIdentifier() ?? $request->ip());

        RateLimiter::for('uploads', fn (Request $request) => Limit::perHour((int) config('facematch.photos.uploads_per_hour'))->by($byUser($request)));
        RateLimiter::for('matches', fn (Request $request) => Limit::perMinute((int) config('facematch.abuse.match_views_per_minute'))->by($byUser($request)));
        RateLimiter::for('unlocks', fn (Request $request) => Limit::perHour((int) config('facematch.abuse.unlock_attempts_per_hour'))->by($byUser($request)));
        RateLimiter::for('messages', fn (Request $request) => Limit::perMinute((int) config('facematch.messaging.messages_per_minute'))->by($byUser($request)));
        RateLimiter::for('reports', fn (Request $request) => Limit::perDay((int) config('facematch.abuse.reports_per_day'))->by($byUser($request)));
        RateLimiter::for('webhooks', fn (Request $request) => Limit::perMinute(600)->by((string) $request->ip()));
    }
}
