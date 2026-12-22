<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\BrandingService;
use Illuminate\Http\JsonResponse;

class BrandingController extends Controller
{
    /**
     * Get public branding defaults.
     *
     * @unauthenticated
     */
    public function show(BrandingService $branding): JsonResponse
    {
        return response()->json([
            'data' => $branding->publicBranding(),
        ]);
    }
}
