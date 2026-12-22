<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ImpersonationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ImpersonationController extends Controller
{
    public function start(Request $request, User $user, ImpersonationService $impersonation): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        /** @var User $admin */
        $admin = $request->user();
        $impersonation->start($request, $admin, $user, (string) $validated['reason']);

        return redirect()->route('dashboard');
    }

    public function exit(Request $request, ImpersonationService $impersonation): RedirectResponse
    {
        $impersonation->end($request, 'manual');

        return redirect()->route('home');
    }
}
