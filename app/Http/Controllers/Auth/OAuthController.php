<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\OAuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class OAuthController extends Controller
{
    public function redirect(Request $request, string $provider, OAuthService $oauth): RedirectResponse
    {
        return $oauth->redirect($request, $provider, 'login');
    }

    public function linkRedirect(Request $request, string $provider, OAuthService $oauth): RedirectResponse
    {
        return $oauth->redirect($request, $provider, 'link');
    }

    public function callback(Request $request, string $provider, OAuthService $oauth): RedirectResponse
    {
        return $oauth->handleCallback($request, $provider);
    }

    public function unlink(Request $request, string $provider, OAuthService $oauth): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $oauth->unlink($user, $provider);

        return redirect('/security/mfa')->with('success', ucfirst($provider).' account unlinked.');
    }
}
