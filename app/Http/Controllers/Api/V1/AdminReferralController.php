<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ReferralLeaderboardRequest;
use App\Http\Requests\Api\V1\ReviewReferralRequest;
use App\Models\ReferralConversion;
use App\Models\User;
use App\Services\ReferralService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

class AdminReferralController extends Controller
{
    public function leaderboard(ReferralLeaderboardRequest $request, ReferralService $referrals): JsonResponse
    {
        $from = $request->query('from');
        $to = $request->query('to');

        $rows = $referrals->leaderboard(
            from: is_string($from) && $from !== '' ? Carbon::parse($from) : null,
            to: is_string($to) && $to !== '' ? Carbon::parse($to) : null,
        );

        return response()->json(['data' => $rows]);
    }

    public function review(ReviewReferralRequest $request, ReferralConversion $conversion, ReferralService $referrals): Response
    {
        $validated = $request->validated();

        /** @var User $admin */
        $admin = $request->user();

        $referrals->review(
            admin: $admin,
            conversion: $conversion,
            decision: (string) $validated['decision'],
            reason: (string) $validated['reason'],
            amountCents: (int) ($validated['amount_cents'] ?? 1000),
        );

        return response()->noContent();
    }
}
