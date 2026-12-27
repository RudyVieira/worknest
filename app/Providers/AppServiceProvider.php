<?php

namespace App\Providers;

use App\Demo\DemoSandbox;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Stripe\StripeClient;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(DemoSandbox::class);
        $this->app->bind(StripeClient::class, fn () => new StripeClient(config('services.stripe.secret')));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (config('demo.enabled')) {
            $this->app->make(DemoSandbox::class)->configure();
        }

        // Behind a reverse proxy (HTTPS), for example TRUSTED_PROXIES=* when only the proxy can reach the app
        if (config('app.trusted_proxies')) {
            TrustProxies::at(config('app.trusted_proxies'));
        }

        // The address is part of the key: all demo visitors share the same user identifiers
        RateLimiter::for('booking', fn (Request $request) => Limit::perMinute(10)->by($request->user()?->id.'|'.$request->ip()));
        RateLimiter::for('invoices', fn (Request $request) => Limit::perMinute(20)->by($request->user()?->id.'|'.$request->ip()));

        Password::defaults(fn () => $this->app->isProduction()
            ? Password::min(10)->letters()->numbers()->uncompromised()
            : Password::min(8));
    }
}
