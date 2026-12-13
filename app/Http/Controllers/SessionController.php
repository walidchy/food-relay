<?php

namespace App\Http\Controllers;

use App\Http\Middleware\RequireCurrentAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class SessionController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        if (! Auth::attempt($credentials + ['disabled_at' => null])) {
            throw ValidationException::withMessages(['email' => __('relay.invalid_credentials')]);
        }

        $request->session()->regenerate();
        $request->session()->put(RequireCurrentAccess::SESSION_KEY, $request->user()->access_version);

        return response()->json(['csrf' => $request->session()->token()]);
    }

    public function destroy(Request $request): JsonResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['csrf' => $request->session()->token()]);
    }
}
