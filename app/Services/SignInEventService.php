<?php

namespace App\Services;

use App\Models\SignInEvent;
use App\Models\User;
use App\Support\Api\ApiError;
use Illuminate\Http\Request;

class SignInEventService
{
    public function record(
        Request $request,
        ?User $user,
        string $method,
        string $status,
        ?string $reasonCode = null,
    ): SignInEvent {
        $ua = (string) $request->userAgent();

        return SignInEvent::query()->create([
            'user_id' => $user?->id,
            'occurred_at' => now(),
            'ip_address' => $request->ip(),
            'device' => $this->detectDevice($ua),
            'browser' => $this->detectBrowser($ua),
            'method' => $method,
            'status' => $status,
            'reason_code' => $reasonCode,
            'request_id' => ApiError::resolveRequestId($request),
        ]);
    }

    private function detectDevice(string $ua): string
    {
        $lower = strtolower($ua);
        if (str_contains($lower, 'mobile') || str_contains($lower, 'iphone') || str_contains($lower, 'android')) {
            return 'Mobile';
        }
        if (str_contains($lower, 'ipad') || str_contains($lower, 'tablet')) {
            return 'Tablet';
        }

        return 'Desktop';
    }

    private function detectBrowser(string $ua): string
    {
        return match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'Chrome/') => 'Chrome',
            str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Safari/') => 'Safari',
            default => 'Other',
        };
    }
}
