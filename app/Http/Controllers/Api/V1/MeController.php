<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ProfileResource;
use App\Models\User;
use App\Services\LegalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MeController extends Controller
{
    /**
     * Get the authenticated user's profile summary.
     */
    public function show(Request $request, LegalService $legal): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $legalCurrent = $legal->hasAcceptedCurrent($user);

        if (! $legalCurrent) {
            return response()->json([
                'data' => [
                    'id' => (string) $user->getKey(),
                    'legal_current' => false,
                ],
            ]);
        }

        return response()->json([
            'data' => ProfileResource::make($user),
        ]);
    }
}
