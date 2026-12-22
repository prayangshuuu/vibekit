<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ReferralConversion;
use App\Models\User;
use App\Services\ReferralService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

class AdminReferralController extends Controller
{
    public function leaderboard(Request $request, ReferralService $referrals): JsonResponse
    {
        $from = $request->query('from');
        $to = $request->query('to');

        $rows = $referrals->leaderboard(
            from: is_string($from) && $from !== '' ? Carbon::parse($from) : null,
            to: is_string($to) && $to !== '' ? Carbon::parse($to) : null,
        );

        return response()->json(['data' => $rows]);
    }

    public function review(Request $request, ReferralConversion $conversion, ReferralService $referrals): Response
    {
        $validated = $request->validate([
            'decision' => ['required', 'string', 'in:approve,reject,reward'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'amount_cents' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
        ]);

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
