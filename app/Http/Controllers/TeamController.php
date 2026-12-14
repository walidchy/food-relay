<?php

namespace App\Http\Controllers;

use App\Http\Middleware\RequireCurrentAccess;
use App\Models\Invitation;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TeamController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $network = $this->organization($request, ['coordinator'])->network_id;
        $organizations = Organization::where('network_id', $network)->orderBy('name')->get([
            'id', 'name', 'kind', 'address', 'contact_name', 'contact_phone', 'handoff_instructions', 'contact_version',
        ]);
        $members = $this->members($network)->with('organization:id,name,kind')->orderBy('name')
            ->get(['id', 'name', 'email', 'organization_id', 'disabled_at'])
            ->map(fn (User $member) => [
                'id' => $member->id,
                'name' => $member->name,
                'email' => $member->email,
                'organization' => $member->organization->name,
                'role' => $member->organization->kind,
                'disabled' => $member->disabled_at !== null,
            ]);
        $invitations = $this->invitations($network)->with('organization:id,name,kind')->latest('id')->get()
            ->map(fn (Invitation $invitation) => [
                'id' => $invitation->id,
                'email' => $invitation->email,
                'organization' => $invitation->organization->name,
                'role' => $invitation->organization->kind,
                'status' => $invitation->status(),
                'expires_at' => $invitation->expires_at,
            ]);

        return response()->json([
            'current_member_id' => $request->user()->id,
            'organizations' => $organizations,
            'members' => $members,
            'invitations' => $invitations,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function createPartner(Request $request): JsonResponse
    {
        $network = $this->organization($request, ['coordinator'])->network_id;
        $fields = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'kind' => ['required', Rule::in(['donor', 'receiver'])],
        ]);

        $partner = DB::transaction(function () use ($request, $network, $fields) {
            $this->lockNetwork($request, $network);
            $organization = Organization::firstOrCreate(
                ['network_id' => $network, 'name' => $fields['name']],
                ['kind' => $fields['kind']],
            );
            abort_unless($organization->kind === $fields['kind'], 409, __('relay.partner_name_taken'));

            return $organization;
        }, 3);

        return response()->json(['id' => $partner->id], $partner->wasRecentlyCreated ? 201 : 200);
    }

    public function invite(Request $request): JsonResponse
    {
        $network = $this->organization($request, ['coordinator'])->network_id;
        $fields = $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'organization_id' => ['required', 'integer'],
        ]);
        $email = Str::lower(trim($fields['email']));
        $token = bin2hex(random_bytes(32));
        $invitation = DB::transaction(function () use ($request, $network, $fields, $email, $token) {
            $this->lockNetwork($request, $network);
            $organization = Organization::where('network_id', $network)->findOrFail($fields['organization_id']);
            if (User::whereRaw('lower(email) = ?', [$email])->exists()) {
                throw ValidationException::withMessages(['email' => __('relay.email_in_use')]);
            }
            $pending = $this->invitations($network)->where('email', $email)->whereNull('accepted_at')
                ->whereNull('revoked_at')->where('expires_at', '>', now())->exists();
            abort_if($pending, 409, __('relay.invitation_exists'));

            return Invitation::create([
                'organization_id' => $organization->id,
                'created_by' => $request->user()->id,
                'email' => $email,
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addHours(48),
            ]);
        }, 3);

        return response()->json([
            'id' => $invitation->id,
            'token' => $token,
            'expires_at' => $invitation->expires_at,
        ], 201)->header('Cache-Control', 'no-store');
    }

    public function updateContact(Request $request, int $id): JsonResponse
    {
        $network = $this->organization($request, ['coordinator'])->network_id;
        $data = $request->validate([
            'address' => ['present', 'nullable', 'string', 'max:255'],
            'contact_name' => ['present', 'nullable', 'string', 'max:120'],
            'contact_phone' => ['present', 'nullable', 'string', 'max:40', 'regex:/\A\+?(?:[(). -]*[0-9]){5,20}[(). -]*\z/'],
            'handoff_instructions' => ['present', 'nullable', 'string', 'max:500'],
            'version' => ['required', 'integer', 'between:0,2147483646'],
        ]);
        $version = (int) $data['version'];
        unset($data['version']);

        DB::transaction(function () use ($request, $network, $id, $data, $version) {
            $this->lockNetwork($request, $network);
            $partner = Organization::where('network_id', $network)->whereIn('kind', ['donor', 'receiver'])->findOrFail($id);
            if ($partner->contactDetails() === $data) {
                return;
            }
            abort_unless($partner->contact_version === $version, 409, __('relay.contact_changed'));
            $partner->update($data + ['contact_version' => $version + 1]);
        }, 3);

        return response()->json(['id' => $id]);
    }

    public function revoke(Request $request, int $id): JsonResponse
    {
        $network = $this->organization($request, ['coordinator'])->network_id;
        DB::transaction(function () use ($request, $network, $id) {
            $this->lockNetwork($request, $network);
            $invitation = $this->invitations($network)->lockForUpdate()->findOrFail($id);
            if ($invitation->revoked_at !== null) {
                return;
            }
            abort_unless($invitation->status() === 'pending', 409, __('relay.invitation_unavailable'));
            $invitation->update(['revoked_at' => now(), 'revoked_by' => $request->user()->id]);
        }, 3);

        return response()->json(['id' => $id]);
    }

    public function changeAccess(Request $request, int $id): JsonResponse
    {
        $network = $this->organization($request, ['coordinator'])->network_id;
        $request->validate(['enabled' => ['required', 'boolean']]);
        $enabled = $request->boolean('enabled');
        abort_if($id === $request->user()->id, 409, __('relay.change_own_access'));

        DB::transaction(function () use ($request, $network, $enabled, $id) {
            $this->lockNetwork($request, $network);
            $member = $this->members($network)->lockForUpdate()->findOrFail($id);
            if ($enabled === ($member->disabled_at === null)) {
                return;
            }
            $member->forceFill([
                'disabled_at' => $enabled ? null : now(),
                'access_version' => $member->access_version + ($enabled ? 0 : 1),
                'remember_token' => null,
            ])->save();
        }, 3);

        return response()->json(['id' => $id, 'enabled' => $enabled]);
    }

    private function members(int $network): Builder
    {
        return User::whereHas('organization', fn (Builder $query) => $query->where('network_id', $network));
    }

    private function invitations(int $network): Builder
    {
        return Invitation::whereHas('organization', fn (Builder $query) => $query->where('network_id', $network));
    }

    private function lockNetwork(Request $request, int $network): void
    {
        DB::table('networks')->where('id', $network)->lockForUpdate()->first();
        $member = $this->members($network)->findOrFail($request->user()->id);
        abort_if(
            $member->disabled_at !== null || $member->access_version !== (int) $request->session()->get(RequireCurrentAccess::SESSION_KEY, 0),
            403,
        );
    }
}
