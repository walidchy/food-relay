<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class RequireCurrentAccess
{
    public const SESSION_KEY = 'relay_access_version';

    public function handle(Request $request, Closure $next): Response
    {
        $member = $request->user();
        if ($member->disabled_at === null && (int) $request->session()->get(self::SESSION_KEY, 0) === (int) $member->access_version) {
            return $next($request);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json([
            'message' => __('relay.session_access_changed'),
            'csrf' => $request->session()->token(),
        ], 401)->header('Cache-Control', 'no-store');
    }
}
