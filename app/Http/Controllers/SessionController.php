<?php

namespace App\Http\Controllers;

use App\Http\Middleware\RequireCurrentAccess;
use App\Models\User;
use App\Rules\AccountPassword;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SessionController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $email = Str::lower($credentials['email']);
        if (! Auth::attempt([
            fn (Builder $query) => $query->whereRaw('lower(email) = ?', [$email]),
            'password' => $credentials['password'],
            'disabled_at' => null,
        ])) {
            throw ValidationException::withMessages(['email' => __('relay.invalid_credentials')]);
        }

        $request->session()->regenerate();
        $request->session()->put(RequireCurrentAccess::SESSION_KEY, $request->user()->access_version);

        return response()->json(['csrf' => $request->session()->token()])->header('Cache-Control', 'private, no-store');
    }

    public function destroy(Request $request): JsonResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['csrf' => $request->session()->token()])->header('Cache-Control', 'private, no-store');
    }

    public function changePassword(Request $request): JsonResponse
    {
        $fields = $request->validate([
            'current_password' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'min:12', 'confirmed', 'different:current_password', new AccountPassword],
        ]);

        $version = DB::transaction(function () use ($request, $fields) {
            $member = User::lockForUpdate()->findOrFail($request->user()->id);
            abort_if(
                $member->disabled_at !== null || $member->access_version !== (int) $request->session()->get(RequireCurrentAccess::SESSION_KEY, 0),
                409,
                __('relay.session_access_changed'),
            );
            if (! Hash::check($fields['current_password'], $member->password)) {
                throw ValidationException::withMessages(['current_password' => __('relay.current_password_invalid')]);
            }
            $member->replacePassword($fields['password']);

            return $member->access_version;
        }, 3);

        $request->session()->regenerate(true);
        $request->session()->put(RequireCurrentAccess::SESSION_KEY, $version);

        return response()->json(['csrf' => $request->session()->token()])->header('Cache-Control', 'no-store');
    }
}
