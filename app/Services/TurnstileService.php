<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Throwable;

class TurnstileService
{
    private const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public function __construct(private readonly RuntimeSettingsService $settings) {}

    public function verifyIfEnabled(Request $request, string $expectedAction): void
    {
        if (! $this->settings->flag('flag_turnstile_enabled')) {
            return;
        }

        $token = $request->input('cf-turnstile-response');
        $secret = $this->settings->get('turnstile_secret_key');

        if (! is_string($token) || trim($token) === '' || ! is_string($secret) || $secret === '') {
            throw ValidationException::withMessages([
                'cf-turnstile-response' => ['Human verification is required.'],
            ]);
        }

        try {
            $response = Http::asForm()
                ->timeout(5)
                ->post(self::VERIFY_URL, [
                    'secret' => $secret,
                    'response' => $token,
                    'remoteip' => $request->ip(),
                ]);
        } catch (Throwable) {
            throw ValidationException::withMessages([
                'cf-turnstile-response' => ['Human verification failed. Please try again.'],
            ]);
        }

        if (! $response->successful()) {
            throw ValidationException::withMessages([
                'cf-turnstile-response' => ['Human verification failed. Please try again.'],
            ]);
        }

        $payload = $response->json();
        $expectedHost = parse_url((string) config('app.url'), PHP_URL_HOST);

        $isSuccess = ($payload['success'] ?? false) === true;
        $actionMatches = ($payload['action'] ?? null) === $expectedAction;
        $hostnameMatches = is_string($expectedHost) && ($payload['hostname'] ?? null) === $expectedHost;

        if (! $isSuccess || ! $actionMatches || ! $hostnameMatches) {
            throw ValidationException::withMessages([
                'cf-turnstile-response' => ['Human verification could not be validated.'],
            ]);
        }
    }
}
