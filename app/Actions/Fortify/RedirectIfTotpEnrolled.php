<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Services\PendingLoginService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RedirectIfTotpEnrolled
{
    public function __construct(private readonly PendingLoginService $pendingLogin) {}

    /**
     * Intercept authenticated users with enrolled TOTP before session issuance completes.
     *
     * @param  callable(Request): mixed  $next
     */
    public function handle(Request $request, callable $next): mixed
    {
        $response = $next($request);

        $user = Auth::guard('web')->user();
        if ($user instanceof User && $user->hasEnrolledTotp()) {
            $remember = $request->boolean('remember');
            Auth::guard('web')->logout();

            return $this->pendingLogin->completeOrChallenge($request, $user, 'password', $remember);
        }

        return $response;
    }
}
