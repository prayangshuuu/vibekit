<?php

namespace App\Http\Controllers;

use App\Models\ReferralInvite;
use App\Services\ReferralService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ReferralRedirectController extends Controller
{
    public function trackCode(string $code, Request $request, ReferralService $referrals): RedirectResponse
    {
        $record = $referrals->recordClick($code);
        $response = redirect()->route('register');

        if ($record !== null && ! $request->hasCookie(ReferralService::CODE_COOKIE)) {
            $response->withCookie(cookie(
                name: ReferralService::CODE_COOKIE,
                value: $record->code,
                minutes: 60 * 24 * 30,
                httpOnly: true,
                sameSite: 'lax',
            ));
        }

        return $response;
    }

    public function acceptInvite(string $token): RedirectResponse
    {
        $invite = ReferralInvite::query()
            ->where('token_hash', hash('sha256', $token))
            ->first();

        if ($invite === null || $invite->status !== 'pending' || $invite->expires_at->isPast()) {
            abort(410, 'This referral invite has expired or is no longer valid.');
        }

        return redirect()->route('register')->withCookie(cookie(
            name: ReferralService::INVITE_COOKIE,
            value: $token,
            minutes: 60 * 24 * 7,
            httpOnly: true,
            sameSite: 'lax',
        ));
    }
}
