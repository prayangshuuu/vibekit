<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Services\RuntimeSettingsService;
use App\Services\TurnstileService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    /**
     * Validate and create a newly registered user with normalized unique email.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function create(array $input): User
    {
        if (! app(RuntimeSettingsService::class)->flag('flag_registrations_enabled')) {
            throw ValidationException::withMessages(['email' => ['New sign-ups are currently closed.']]);
        }

        if (app()->bound('request')) {
            app(TurnstileService::class)->verifyIfEnabled(request(), 'register');
        }

        $normalized = User::normalizeEmail((string) ($input['email'] ?? ''));
        $input['email'] = $normalized;

        Validator::make($input, [
            'name' => ['required', 'string', 'max:120'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique(User::class, 'email_normalized'),
            ],
            'password' => $this->passwordRules(),
        ])->validate();

        return User::create([
            'name' => trim((string) $input['name']),
            'email' => $normalized,
            'email_normalized' => $normalized,
            'password' => Hash::make((string) $input['password']),
            'role' => 'user',
            'status' => 'active',
            'auth_revision' => 0,
        ]);
    }
}
