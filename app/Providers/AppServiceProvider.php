<?php

namespace App\Providers;

use App\Models\User;
use App\Services\RuntimeSettingsService;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\StringType;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        Scramble::ignoreDefaultRoutes();
        $this->app->singleton(RuntimeSettingsService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Queue::before(function (): void {
            app(RuntimeSettingsService::class)->refreshIfStale();
        });

        RateLimiter::for('api', function (Request $request): Limit {
            $key = $request->user()?->getAuthIdentifier() ?? $request->ip();

            return Limit::perMinute(60)->by((string) $key);
        });

        Gate::define('viewApiDocs', function (?User $user = null): bool {
            if (! app()->isProduction()) {
                return true;
            }

            return $user !== null && $user->isAdmin();
        });

        Scramble::configure()
            ->routes(fn (Route $route): bool => Str::startsWith($route->uri, 'api/v1'));

        Scramble::afterOpenApiGenerated(function (OpenApi $openApi): void {
            $openApi->secure(
                SecurityScheme::http('bearer', 'Sanctum scoped bearer token')
                    ->setDescription('Bearer token authentication or same-origin Sanctum session cookie (never both).')
            );

            $errorDetailType = (new ObjectType)
                ->addProperty('code', new StringType)
                ->addProperty('message', new StringType)
                ->addProperty('details', new ObjectType)
                ->addProperty('request_id', new StringType)
                ->setRequired(['code', 'message', 'details', 'request_id']);

            $errorEnvelope = (new ObjectType)
                ->addProperty('error', $errorDetailType)
                ->setRequired(['error']);

            $openApi->components->addSchema('ErrorResponse', Schema::fromType($errorEnvelope));
        });
    }
}
