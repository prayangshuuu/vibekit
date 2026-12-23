<?php

namespace App\Http\Middleware;

use App\Enums\Module;
use App\Models\ImpersonationSession;
use App\Services\BrandingService;
use App\Services\ImpersonationService;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    public function __construct(
        private readonly BrandingService $branding,
        private readonly ImpersonationService $impersonation,
    ) {}

    /**
     * Determines the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $impersonationSession = $this->impersonation->activeForRequest($request);
        $effectiveUser = $impersonationSession instanceof ImpersonationSession
            ? $impersonationSession->targetUser
            : $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'branding' => $this->branding->publicBranding(),
            'modules' => Module::states(),
            'auth' => [
                'user' => $effectiveUser,
                'real_user_id' => $request->user()?->getKey(),
            ],
            'impersonation' => $impersonationSession instanceof ImpersonationSession
                ? [
                    'active' => true,
                    'target_name' => $impersonationSession->targetUser?->name,
                    'target_email' => $impersonationSession->targetUser?->email,
                    'expires_at' => $impersonationSession->expires_at->toIso8601String(),
                ]
                : null,
            'flash' => [
                'success' => fn (): mixed => $request->session()->get('success'),
                'error' => fn (): mixed => $request->session()->get('error'),
                'info' => fn (): mixed => $request->session()->get('info'),
            ],
        ];
    }
}
