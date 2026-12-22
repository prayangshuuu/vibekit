<?php

namespace App\Http\Controllers;

use App\Services\DemoInboxService;
use Illuminate\Http\JsonResponse;

class DemoInboxController extends Controller
{
    public function index(DemoInboxService $demoInbox): JsonResponse
    {
        if (! $demoInbox->isAvailable()) {
            abort(404);
        }

        return response()->json([
            'data' => $demoInbox->messages(),
        ]);
    }
}
