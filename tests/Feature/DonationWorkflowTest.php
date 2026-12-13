<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class DonationWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $coordinator;

    private User $donor;

    private User $firstSite;

    private User $secondSite;

    protected function setUp(): void
    {
        parent::setUp();
        $network = DB::table('networks')->insertGetId(['name' => 'Test network']);
        $this->coordinator = $this->member($network, 'Coordination', 'coordinator');
        $this->donor = $this->member($network, 'Market', 'donor');
        $this->firstSite = $this->member($network, 'First site', 'receiver');
        $this->secondSite = $this->member($network, 'Second site', 'receiver');
    }

    public function test_the_full_relay_tracks_and_resolves_a_shortage(): void
    {
        $data = $this->announcement();
        $id = $this->actingAs($this->donor)->postJson('/api/donations', $data)->assertCreated()->json('id');
        $this->postJson('/api/donations', $data)->assertOk()->assertJsonPath('id', $id);
        $this->assertDatabaseCount('donations', 1);
        $path = "/api/donations/{$id}";
        $first = $this->allocation($this->firstSite, 25);

        $this->postJson($path.'/collect', ['quantity' => 40])->assertForbidden();
        $this->actingAs($this->coordinator)->postJson($path.'/allocations', $first)->assertConflict();
        $this->postJson($path.'/collect', ['quantity' => 40])->assertOk();
        $this->postJson($path.'/collect', ['quantity' => 40])->assertOk();
        $this->postJson($path.'/collect', ['quantity' => 39])->assertConflict();
        $allocationOne = $this->postJson($path.'/allocations', $first)->assertCreated()->json('id');
        $this->postJson($path.'/allocations', $first)->assertOk()->assertJsonPath('id', $allocationOne);
        $this->postJson($path.'/allocations', $this->allocation($this->secondSite, 16))
            ->assertUnprocessable()->assertJsonValidationErrors('quantity');
        $allocationTwo = $this->postJson($path.'/allocations', $this->allocation($this->secondSite, 15))->assertCreated()->json('id');

        $this->actingAs($this->firstSite)->getJson($path)->assertOk()
            ->assertJsonCount(1, 'allocations')->assertJsonMissingPath('collected_quantity')->assertJsonMissingPath('pickup_address');
        $this->postJson($path."/allocations/{$allocationTwo}/receive", ['quantity' => 15])->assertNotFound();
        $this->postJson($path."/allocations/{$allocationOne}/receive", ['quantity' => 26])
            ->assertUnprocessable()->assertJsonValidationErrors('quantity');
        $this->postJson($path."/allocations/{$allocationOne}/receive", ['quantity' => 25])->assertOk();
        $this->postJson($path."/allocations/{$allocationOne}/receive", ['quantity' => 25])->assertOk();

        $this->actingAs($this->secondSite)->postJson($path."/allocations/{$allocationTwo}/receive", [
            'quantity' => 13, 'note' => 'Two crates missing.',
        ])->assertOk();
        $resolution = ['resolution' => 'returned', 'note' => 'The two crates were returned to the donor.'];
        $this->postJson($path."/allocations/{$allocationTwo}/resolve", $resolution)->assertForbidden();

        $this->actingAs($this->coordinator)->getJson($path)->assertOk()
            ->assertJsonPath('status', 'shortage')->assertJsonPath('shortage', 2)->assertJsonPath('received', 38);
        $this->postJson($path."/allocations/{$allocationTwo}/resolve", $resolution)->assertOk();
        $this->postJson($path."/allocations/{$allocationTwo}/resolve", $resolution)->assertOk();
        $this->getJson($path)->assertOk()->assertJsonPath('status', 'closed')->assertJsonPath('shortage', 0)
            ->assertJsonPath('received', 38)->assertJsonPath('events.0.action', 'resolved')->assertJsonCount(7, 'events');
    }

    public function test_workspace_members_can_only_see_and_modify_their_own_records(): void
    {
        $this->getJson('/api/workspace')->assertUnauthorized();
        $id = $this->actingAs($this->donor)->postJson('/api/donations', $this->announcement())->assertCreated()->json('id');
        $path = "/api/donations/{$id}";
        $otherDonor = $this->member($this->donor->organization->network_id, 'Other market', 'donor');
        $this->actingAs($otherDonor)->getJson($path)->assertNotFound();
        $this->getJson('/api/workspace')->assertOk()->assertJsonCount(0, 'donations');

        $externalNetwork = DB::table('networks')->insertGetId(['name' => 'Other workspace']);
        $externalCoordinator = $this->member($externalNetwork, 'External office', 'coordinator');
        $externalReceiver = $this->member($externalNetwork, 'External site', 'receiver');
        $this->actingAs($externalCoordinator)->postJson($path.'/collect', ['quantity' => 40])->assertNotFound();
        $this->getJson($path)->assertNotFound();
        $this->actingAs($this->coordinator)->postJson($path.'/collect', ['quantity' => 40])->assertOk();
        $this->postJson($path.'/allocations', $this->allocation($externalReceiver, 40))
            ->assertUnprocessable()->assertJsonValidationErrors('receiver_id');
        $this->actingAs($this->firstSite)->getJson($path)->assertNotFound();
    }

    public function test_csv_export_is_scoped_date_filtered_and_spreadsheet_safe(): void
    {
        $this->actingAs($this->donor)->postJson('/api/donations', $this->announcement([
            'product' => '=marked-text', 'pickup_date' => '2026-12-13',
        ]))->assertCreated();
        $this->postJson('/api/donations', $this->announcement([
            'product' => 'Other date marker', 'pickup_date' => '2026-12-14',
        ]))->assertCreated();
        $this->getJson('/api/donations/export')->assertForbidden();

        $export = $this->actingAs($this->coordinator)->get('/api/donations/export?from=2026-12-13&to=2026-12-13');
        $export->assertOk()->assertDownload('food-relay-donations.csv');
        $csv = $export->streamedContent();
        $this->assertStringContainsString("'=marked-text", $csv);
        $this->assertStringNotContainsString('Other date marker', $csv);
    }

    public function test_login_and_logout_use_the_existing_member_account(): void
    {
        $this->postJson('/login', ['email' => $this->coordinator->email, 'password' => 'wrong password'])
            ->assertUnprocessable();
        $this->postJson('/login', ['email' => $this->coordinator->email, 'password' => 'password'])
            ->assertOk()->assertJsonStructure(['csrf']);
        $this->getJson('/api/workspace')->assertOk()->assertJsonPath('user.role', 'coordinator');
        $this->postJson('/logout')->assertOk()->assertJsonStructure(['csrf']);
        $this->getJson('/api/workspace')->assertUnauthorized();
    }

    public function test_api_validation_uses_the_requested_language(): void
    {
        $credentials = ['email' => $this->coordinator->email, 'password' => 'wrong password'];

        $this->postJson('/login', $credentials, ['Accept-Language' => 'fr-MA, en;q=0.8'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'L’adresse e-mail ou le mot de passe est incorrect.');

        $this->postJson('/login', $credentials, ['Accept-Language' => 'en'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'The email or password is incorrect.');

        $this->actingAs($this->donor)->postJson('/api/donations', $this->announcement(['product' => '']), ['Accept-Language' => 'fr'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.product.0', 'Le champ produit est obligatoire.');

        $id = $this->postJson('/api/donations', $this->announcement())->assertCreated()->json('id');
        $this->actingAs($this->coordinator)->postJson("/api/donations/{$id}/collect", ['quantity' => 1])->assertOk();
        $this->postJson("/api/donations/{$id}/allocations", $this->allocation($this->firstSite, 2), ['Accept-Language' => 'fr'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.quantity.0', 'Il reste 1 caisse à attribuer.');
    }

    private function announcement(array $overrides = []): array
    {
        return $overrides + [
            'request_id' => Str::uuid()->toString(), 'product' => 'Vegetables', 'offered_quantity' => 40,
            'unit' => 'crates', 'pickup_date' => '2026-12-13', 'pickup_address' => 'Fictional pickup point',
        ];
    }

    private function allocation(User $receiver, int $quantity): array
    {
        return ['request_id' => Str::uuid()->toString(), 'receiver_id' => $receiver->organization_id, 'quantity' => $quantity];
    }

    private function member(int $network, string $name, string $role): User
    {
        $organization = Organization::create(['name' => $name, 'kind' => $role, 'network_id' => $network]);

        return User::factory()->create(['organization_id' => $organization->id]);
    }
}
