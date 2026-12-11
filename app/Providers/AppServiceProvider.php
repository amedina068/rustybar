<?php

namespace App\Providers;

use Carbon\CarbonImmutable;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureApi();
        $this->configureUrls();
    }

    /**
     * Each generated URL uses APP_URL, never the Host header of the request.
     * Then a forged Host cannot change the links in the emails: the password
     * reset, the invitations and the login links.
     */
    protected function configureUrls(): void
    {
        $root = rtrim((string) config('app.url'), '/');

        if ($root === '') {
            return;
        }

        URL::forceRootUrl($root);
        URL::forceScheme((string) (parse_url($root, PHP_URL_SCHEME) ?: 'http'));
    }

    /**
     * The REST API allows 300 requests a minute for each user (the
     * RUSTYBAR_API_RATE_LIMIT setting). The OpenAPI document says that each
     * API route needs a bearer token.
     */
    protected function configureApi(): void
    {
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(max(1, (int) config('rustybar.api.rate_limit')))
            ->by((string) ($request->user()?->id ?: $request->ip())));

        Scramble::configure()->withDocumentTransformers(
            fn (OpenApi $openApi) => $openApi->secure(SecurityScheme::http('bearer'))
        );
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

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
}
