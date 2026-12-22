<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ReferralConversion;
use App\Models\ReferralInvite;
use App\Models\User;
use App\Services\ReferralService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class ReferralController extends Controller
{
    public function me(Request $request, ReferralService $referrals): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $code = $referrals->getOrCreateCode($user);

        $conversions = ReferralConversion::query()->where('referrer_id', $user->id)->get();

        return response()->json([
            'data' => [
                'code' => $code->code,
                'url' => url('/r/'.$code->code),
                'clicks' => $code->clicks_count,
                'signups' => $conversions->count(),
                'qualified' => $conversions->whereIn('status', ['qualified', 'rewarded'])->count(),
                'rewarded' => $conversions->where('status', 'rewarded')->count(),
            ],
        ]);
    }

    public function invites(Request $request, ReferralService $referrals): JsonResponse
    {
        $referrals->ensureEnabled();

        /** @var User $user */
        $user = $request->user();

        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);
        $paginator = ReferralInvite::query()
            ->where('referrer_id', $user->id)
            ->orderByDesc('id')
            ->paginate($perPage);

        /** @var list<ReferralInvite> $items */
        $items = $paginator->items();

        return response()->json([
            'data' => array_map(static fn (ReferralInvite $invite): array => [
                'id' => (string) $invite->id,
                'email_masked' => $invite->email_masked,
                'status' => $invite->status,
                'created_at' => $invite->created_at !== null
                    ? Carbon::parse($invite->created_at)->toIso8601String()
                    : null,
                'expires_at' => Carbon::parse($invite->expires_at)->toIso8601String(),
            ], $items),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function sendInvite(Request $request, ReferralService $referrals): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $invite = $referrals->sendInvite($user, (string) $validated['email']);

        return response()->json([
            'data' => [
                'status' => 'accepted',
                'invite_id' => $invite !== null ? (string) $invite->id : null,
            ],
        ], 202);
    }
}
