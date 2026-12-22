<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SessionMetadataService
{
    public function recordLogin(Request $request, User $user, string $method = 'password'): void
    {
        $now = now();
        $opaqueId = $request->session()->get('opaque_id');
        if (! is_string($opaqueId) || $opaqueId === '') {
            $opaqueId = (string) Str::ulid();
            $request->session()->put('opaque_id', $opaqueId);
        }

        $request->session()->put([
            'auth_method' => $method,
            'auth_revision' => $user->auth_revision,
            'authenticated_at' => $now->toIso8601String(),
        ]);
        $request->session()->forget('sudo_at');

        if (config('session.driver') === 'database') {
            $sessionId = $request->session()->getId();
            DB::table(config('session.table', 'sessions'))
                ->where('id', $sessionId)
                ->update([
                    'opaque_id' => $opaqueId,
                    'auth_method' => $method,
                    'auth_revision' => $user->auth_revision,
                    'authenticated_at' => $now,
                    'sudo_at' => null,
                ]);
        }
    }
}
