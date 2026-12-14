<?php

namespace Tests\Feature;

use App\Http\Middleware\RequireCurrentAccess;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TeamWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private int $network;

    private User $coordinator;

    private User $donor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->network = DB::table('networks')->insertGetId(['name' => 'Pilot network']);
        $this->coordinator = $this->member($this->network, 'Coordination', 'coordinator');
        $this->donor = $this->member($this->network, 'Market', 'donor');
    }

    public function test_coordinator_can_onboard_a_partner_with_a_single_use_invitation(): void
    {
        $this->actingAs($this->donor)->getJson('/api/team')->assertForbidden();
        $this->postJson('/api/team/organizations', ['name' => 'New site', 'kind' => 'receiver'])->assertForbidden();
        $this->actingAs($this->coordinator);
        $partner = ['name' => 'New site', 'kind' => 'receiver'];
        $organization = $this->postJson('/api/team/organizations', $partner)->assertCreated()->json('id');
        $this->postJson('/api/team/organizations', $partner)->assertOk()->assertJsonPath('id', $organization);
        $this->postJson('/api/team/organizations', array_replace($partner, ['kind' => 'donor']))->assertConflict();

        $invitation = ['email' => 'New.Member@example.test', 'organization_id' => $organization];
        $response = $this->postJson('/api/team/invitations', $invitation)->assertCreated();
        $token = $response->json('token');
        $id = $response->json('id');
        $this->assertDatabaseHas('invitations', ['id' => $id, 'token_hash' => hash('sha256', $token)]);
        $team = $this->getJson('/api/team')->assertOk()->assertJsonPath('invitations.0.status', 'pending');
        $team->assertJsonMissingPath('invitations.0.token_hash')->assertJsonMissingPath('invitations.0.token');
        $this->assertStringNotContainsString($token, $team->getContent());
        $this->postJson('/api/team/invitations', $invitation)->assertConflict();
        $this->postJson('/api/invitations/accept', ['token' => $token])->assertConflict();
        $this->postJson('/logout')->assertOk();

        $this->postJson('/api/invitations/preview', ['token' => $token])->assertOk()
            ->assertJsonPath('email', 'new.member@example.test')->assertJsonPath('role', 'receiver');
        $details = ['token' => $token, 'name' => 'New Member', 'password' => 'DemoOnlyPassword2026!', 'password_confirmation' => 'DemoOnlyPassword2026!'];
        $this->postJson('/api/invitations/accept', array_replace($details, ['password_confirmation' => 'Wrong']))
            ->assertUnprocessable();
        $this->postJson('/api/invitations/accept', $details)->assertCreated()->assertJsonStructure(['csrf']);
        $this->getJson('/api/workspace')->assertOk()->assertJsonPath('user.role', 'receiver')->assertJsonCount(0, 'donations');
        $this->getJson('/api/team')->assertForbidden();
        $this->postJson('/logout')->assertOk();
        $this->postJson('/api/invitations/preview', ['token' => $token])->assertGone();
        $this->postJson('/api/invitations/accept', $details)->assertGone();
        $this->actingAs($this->coordinator)->getJson('/api/team')->assertOk()->assertJsonPath('invitations.0.status', 'accepted');
        $this->postJson('/api/team/invitations', $invitation)->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_invitation_revocation_and_expiry_are_scoped_to_the_workspace(): void
    {
        $foreign = DB::table('networks')->insertGetId(['name' => 'Outside network']);
        $outsider = $this->member($foreign, 'Outside coordination', 'coordinator');
        $payload = ['email' => 'future@example.test', 'organization_id' => $this->donor->organization_id];
        $this->actingAs($outsider)->postJson('/api/team/invitations', $payload)->assertNotFound();
        $first = $this->actingAs($this->coordinator)->postJson('/api/team/invitations', $payload)->assertCreated()->json();
        $route = '/api/team/invitations/'.$first['id'].'/revoke';
        $this->actingAs($outsider)->postJson($route)->assertNotFound();
        $this->getJson('/api/team')->assertOk()->assertJsonCount(0, 'invitations');
        $this->actingAs($this->coordinator)->postJson($route)->assertOk();
        $this->postJson($route)->assertOk();
        $second = $this->postJson('/api/team/invitations', $payload)->assertCreated()->json();
        $this->postJson('/logout')->assertOk();
        $this->postJson('/api/invitations/preview', ['token' => $first['token']])->assertGone();
        $this->postJson('/api/invitations/preview', ['token' => $second['token']])->assertOk();
        $this->travel(49)->hours();
        $this->postJson('/api/invitations/preview', ['token' => $second['token']])->assertGone();
        $this->travelBack();
    }

    public function test_suspension_invalidates_existing_sessions_and_restoration_requires_a_new_login(): void
    {
        $foreign = DB::table('networks')->insertGetId(['name' => 'Outside network']);
        $outsider = $this->member($foreign, 'Outside coordination', 'coordinator');
        $path = '/api/team/members/'.$this->donor->id.'/access';
        $this->actingAs($outsider)->postJson($path, ['enabled' => false])->assertNotFound();
        $this->actingAs($this->coordinator)->postJson('/api/team/members/'.$this->coordinator->id.'/access', ['enabled' => false])
            ->assertConflict();
        $this->postJson($path, ['enabled' => '0'])->assertOk()->assertJsonPath('enabled', false);
        $this->postJson($path, ['enabled' => false])->assertOk();
        $this->assertSame(1, $this->donor->fresh()->access_version);

        $this->actingAs($this->donor->fresh())->withSession([RequireCurrentAccess::SESSION_KEY => 0])
            ->getJson('/api/workspace')->assertUnauthorized()->assertJsonStructure(['csrf']);
        $credentials = ['email' => $this->donor->email, 'password' => 'password'];
        $this->postJson('/login', $credentials)->assertUnprocessable();

        $this->actingAs($this->coordinator)->postJson($path, ['enabled' => true])->assertOk();
        $this->actingAs($this->donor->fresh())->withSession([RequireCurrentAccess::SESSION_KEY => 0])
            ->getJson('/api/workspace')->assertUnauthorized();
        $this->postJson('/login', $credentials)->assertOk();
        $this->getJson('/api/workspace')->assertOk()->assertJsonPath('user.role', 'donor');
    }

    public function test_operator_password_recovery_invalidates_the_previous_session(): void
    {
        $password = 'SyntheticRecovery2026!';
        $this->artisan('relay:password', ['email' => $this->donor->email])
            ->expectsQuestion('New password (12 characters minimum)', $password)
            ->expectsQuestion('Confirm new password', $password)
            ->assertSuccessful();
        $this->actingAs($this->donor->fresh())->withSession([RequireCurrentAccess::SESSION_KEY => 0])
            ->getJson('/api/workspace')->assertUnauthorized();
        $this->postJson('/login', ['email' => $this->donor->email, 'password' => 'password'])->assertUnprocessable();
        $this->postJson('/login', ['email' => $this->donor->email, 'password' => $password])->assertOk();
    }

    public function test_members_can_change_their_own_password_and_revoke_other_sessions(): void
    {
        $path = '/api/account/password';
        $password = 'SyntheticAccount2026!';
        $fields = ['current_password' => 'password', 'password' => $password, 'password_confirmation' => $password];
        $this->postJson($path, $fields)->assertUnauthorized();
        $this->actingAs($this->donor)->postJson($path, ['current_password' => 'incorrect'] + $fields)
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $tooLong = str_repeat('é', 37);
        $this->postJson($path, ['password' => $tooLong, 'password_confirmation' => $tooLong] + $fields)
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->postJson($path, $fields)->assertOk()->assertJsonStructure(['csrf'])
            ->assertSessionHas(RequireCurrentAccess::SESSION_KEY, 1);

        $member = $this->donor->fresh();
        $this->actingAs($member)->getJson('/api/workspace')->assertOk()->assertJsonPath('user.email', $member->email);
        $this->withSession([RequireCurrentAccess::SESSION_KEY => 0])->getJson('/api/workspace')->assertUnauthorized();
        $this->postJson('/login', ['email' => $member->email, 'password' => 'password'])->assertUnprocessable();
        $this->postJson('/login', ['email' => $member->email, 'password' => $password])->assertOk();
        $this->getJson('/api/workspace')->assertOk()->assertJsonPath('user.role', 'donor');
    }

    public function test_only_the_network_coordinator_can_update_partner_contact_details(): void
    {
        $foreign = DB::table('networks')->insertGetId(['name' => 'Outside network']);
        $outsider = $this->member($foreign, 'Outside coordination', 'coordinator');
        $path = '/api/team/organizations/'.$this->donor->organization_id.'/contact';
        $details = [
            'version' => 0, 'address' => 'Market loading bay', 'contact_name' => 'Market dispatcher',
            'contact_phone' => '+212 612 345 678', 'handoff_instructions' => 'Wait by the outer gate.',
        ];
        $this->actingAs($this->donor)->postJson($path, $details)->assertForbidden();
        $this->actingAs($outsider)->postJson($path, $details)->assertNotFound();
        $this->actingAs($this->coordinator)->postJson($path, ['contact_phone' => 'invalid'] + $details)
            ->assertUnprocessable()->assertJsonValidationErrors('contact_phone');
        $this->postJson($path, $details)->assertOk();
        $this->postJson($path, $details)->assertOk();
        $this->postJson($path, ['contact_name' => 'Different contact'] + $details)->assertConflict();
        $team = $this->getJson('/api/team')->assertOk();
        $partner = collect($team->json('organizations'))->firstWhere('id', $this->donor->organization_id);
        $this->assertSame('Market dispatcher', $partner['contact_name']);
        $this->assertSame(1, $partner['contact_version']);

        $this->postJson($path, [
            'version' => 1, 'address' => null, 'contact_name' => null, 'contact_phone' => null, 'handoff_instructions' => null,
        ])->assertOk();
        $this->assertDatabaseHas('organizations', ['id' => $this->donor->organization_id, 'contact_phone' => null, 'contact_version' => 2]);
    }

    private function member(int $network, string $name, string $role): User
    {
        $organization = Organization::create(['name' => $name, 'kind' => $role, 'network_id' => $network]);

        return User::factory()->create(['organization_id' => $organization->id]);
    }
}
