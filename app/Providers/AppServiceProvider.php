<?php

namespace App\Providers;

use App\Contracts\GeminiClientInterface;
use App\Contracts\MalwareScanner;
use App\Enums\Module;
use App\Http\Middleware\EnsureModuleEnabled;
use App\Models\User;
use App\Services\ClamAvScanner;
use App\Services\DemoResetService;
use App\Services\GeminiHttpClient;
use App\Services\ReferralService;
use App\Services\RuntimeSettingsService;
use App\Support\PublicDemo;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\StringType;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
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
        $this->app->bind(GeminiClientInterface::class, GeminiHttpClient::class);
        $this->app->bind(MalwareScanner::class, fn (): ClamAvScanner => new ClamAvScanner(
            (string) config('vibekit.malware_scan.host'),
            (int) config('vibekit.malware_scan.port'),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        DemoResetService::register();

        // Without these, /up answers 200 while every page fails.
        Event::listen(DiagnosingHealth::class, function (): void {
            DB::select('SELECT 1');
            Cache::get('health');
        });

        Queue::before(function (): void {
            app(RuntimeSettingsService::class)->refreshIfStale();
        });

        Event::listen(Registered::class, function (Registered $event): void {
            if ($event->user instanceof User) {
                $req = request();
                $code = $req->cookie(ReferralService::CODE_COOKIE);
                $inviteToken = $req->cookie(ReferralService::INVITE_COOKIE);
                app(ReferralService::class)->attributeSignup(
                    referredUser: $event->user,
                    code: is_string($code) ? $code : null,
                    inviteToken: is_string($inviteToken) ? $inviteToken : null,
                );
            }
        });

        Event::listen(Verified::class, function (Verified $event): void {
            if ($event->user instanceof User) {
                app(ReferralService::class)->qualifyIfEligible($event->user);
            }
        });

        RateLimiter::for('api', function (Request $request): Limit {
            $key = $request->user()?->getAuthIdentifier() ?? $request->ip();

            return Limit::perMinute(60)->by((string) $key);
        });

        RateLimiter::for('auth-factor', function (Request $request): Limit {
            $key = $request->ip().'|'.($request->user()?->getAuthIdentifier() ?? 'guest');

            return Limit::perMinute(10)->by($key);
        });

        Gate::define('viewApiDocs', function (?User $user = null): bool {
            // The public demo links to the docs from its menu, and they only describe the API.
            if (! app()->isProduction() || PublicDemo::isEnabled()) {
                return true;
            }

            return $user !== null && $user->isAdmin();
        });

        Scramble::configure()
            ->routes(fn (Route $route): bool => Str::startsWith($route->uri, 'api/v1') && ! $this->hiddenFromDocs($route));

        Scramble::afterOpenApiGenerated(function (OpenApi $openApi): void {
            $openApi->secure(
                SecurityScheme::http('bearer', 'Sanctum scoped bearer token')
                    ->setDescription('Bearer token authentication or same-origin Sanctum session cookie (never both).')
            );

            $publicPaths = [
                '/v1/branding',
                '/v1/legal',
                '/v1/legal/{slug}',
                '/v1/faq',
                '/v1/faq/categories',
            ];

            foreach ($openApi->paths as $pathItem) {
                $normalizedPath = '/'.ltrim($pathItem->path, '/');
                if (in_array($normalizedPath, $publicPaths, true)) {
                    foreach ($pathItem->operations as $operation) {
                        $operation->security = [];
                    }
                }
            }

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

    /** The docs page leaves out modules that are off. The exported contract always lists every route. */
    private function hiddenFromDocs(Route $route): bool
    {
        if (! request()->is('docs/api*')) {
            return false;
        }

        foreach (Module::cases() as $module) {
            if (! $module->isOn() && in_array(EnsureModuleEnabled::class.':'.$module->value, (array) $route->getAction('middleware'), true)) {
                return true;
            }
        }

        return false;
    }
}
