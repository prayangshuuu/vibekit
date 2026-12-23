<?php

namespace App\Http\Controllers\Auth;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserTotpCredential;
use App\Services\SessionMetadataService;
use App\Services\SignInEventService;
use App\Support\PublicDemo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

class DemoLoginController extends Controller
{
    public function __construct(
        private readonly SessionMetadataService $sessionMetadata,
        private readonly SignInEventService $signInEvents,
    ) {}

    public static function isEnabled(): bool
    {
        if (PublicDemo::isEnabled()) {
            return true;
        }

        if (app()->isProduction()) {
            return false;
        }

        if (! app()->environment('local', 'testing')) {
            return false;
        }

        return (bool) config('vibekit.demo_mode', false);
    }

    public function store(Request $request): RedirectResponse
    {
        if (! self::isEnabled()) {
            abort(404);
        }

        $validated = $request->validate([
            'role' => ['required', 'string', 'in:user,admin'],
        ]);

        $role = (string) $validated['role'];

        $user = DB::transaction(function () use ($role): User {
            $isAdmin = $role === UserRole::Admin->value;
            $email = $isAdmin
                ? (string) config('vibekit.demo.admin_email', 'demo.admin@vibekit.local')
                : (string) config('vibekit.demo.user_email', 'demo.user@vibekit.local');
            $password = (string) config('vibekit.demo.password', 'password');

            $user = User::query()->where('email_normalized', $email)->first() ?? new User;
            $roleValue = $isAdmin ? UserRole::Admin->value : UserRole::User->value;
            $isPublic = PublicDemo::isEnabled();

            // On a public site nobody may know the password, or they could pass the identity checks of this account.
            // It is kept between sign-ins, because changing it signs out everyone else who is trying the demo.
            $passwordHash = match (true) {
                ! $isPublic => Hash::make($password),
                $user->exists && $user->role === $roleValue => $user->password,
                default => Hash::make(Str::random(64)),
            };

            $user->forceFill([
                'name' => $isAdmin ? 'Demo Admin' : 'Demo User',
                'email' => $email,
                'email_normalized' => $email,
                'password' => $passwordHash,
                'role' => $roleValue,
                'status' => 'active',
                'email_verified_at' => $user->email_verified_at ?? now(),
                'two_factor_confirmed_at' => $isAdmin ? ($user->two_factor_confirmed_at ?? now()) : null,
            ])->save();

            if ($isAdmin) {
                UserTotpCredential::query()->updateOrCreate(
                    ['user_id' => $user->id],
                    [
                        'secret_ciphertext' => Crypt::encryptString($isPublic ? (new Google2FA)->generateSecretKey() : 'JBSWY3DPEHPK3PXP'),
                        'confirmed_at' => now(),
                    ],
                );
            }

            return $user;
        });

        $request->session()->regenerate();
        Auth::guard('web')->login($user);

        $this->sessionMetadata->recordLogin($request, $user, 'demo');
        $this->signInEvents->record($request, $user, 'demo', 'succeeded');

        return redirect($role === UserRole::Admin->value ? '/admin' : '/dashboard');
    }
}
