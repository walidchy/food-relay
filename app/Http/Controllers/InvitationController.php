<?php

namespace App\Http\Controllers;

use App\Http\Middleware\RequireCurrentAccess;
use App\Models\Invitation;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class InvitationController extends Controller
{
    public function preview(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/']]);
        $invitation = $this->pending($data['token'])->with('organization')->first();
        abort_unless($invitation, 410, __('relay.invitation_unavailable'));

        return response()->json([
            'email' => $invitation->email,
            'organization' => $invitation->organization->name,
            'role' => $invitation->organization->kind,
            'expires_at' => $invitation->expires_at,
        ])->header('Cache-Control', 'no-store');
    }

    public function accept(Request $request): JsonResponse
    {
        abort_if($request->user() !== null, 409, __('relay.invitation_sign_out'));
        $data = $request->validate([
            'token' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/'],
            'name' => ['required', 'string', 'max:120'],
            'password' => ['required', 'string', 'min:12', 'confirmed', function (string $attribute, mixed $value, Closure $fail) {
                if (is_string($value) && strlen($value) > 72) {
                    $fail(__('relay.password_bytes'));
                }
            }],
        ]);

        $member = DB::transaction(function () use ($data) {
            $invitation = $this->pending($data['token'])->lockForUpdate()->first();
            abort_unless($invitation, 410, __('relay.invitation_unavailable'));
            abort_if(User::whereRaw('lower(email) = ?', [$invitation->email])->exists(), 409, __('relay.email_in_use'));
            $member = User::firstOrCreate(['email' => $invitation->email], [
                'name' => $data['name'],
                'organization_id' => $invitation->organization_id,
                'password' => $data['password'],
            ]);
            abort_unless($member->wasRecentlyCreated, 409, __('relay.email_in_use'));
            $invitation->update(['accepted_at' => now()]);

            return $member;
        }, 3);

        Auth::login($member);
        $request->session()->regenerate();
        $request->session()->put(RequireCurrentAccess::SESSION_KEY, (int) $member->access_version);

        return response()->json(['csrf' => $request->session()->token()], 201)->header('Cache-Control', 'no-store');
    }

    private function pending(string $token): Builder
    {
        return Invitation::where('token_hash', hash('sha256', $token))
            ->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now());
    }
}
