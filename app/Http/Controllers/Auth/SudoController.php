<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\SudoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SudoController extends Controller
{
    public function show(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('auth/sudo', [
            'requiresTotp' => $user->hasEnrolledTotp(),
        ]);
    }

    public function store(Request $request, SudoService $sudo): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'password' => ['required', 'string'],
            'code' => ['nullable', 'string'],
        ]);

        $sudo->confirmWithPassword(
            $request,
            $user,
            (string) $validated['password'],
            is_string($validated['code'] ?? null) ? $validated['code'] : null,
        );

        return redirect()->intended('/dashboard');
    }
}
