<?php

namespace Tests\Feature;

use App\Models\Donation;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class DonationIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_donation_index_paginates_and_filters_with_network_and_receiver_scopes(): void
    {
        $network = DB::table('networks')->insertGetId(['name' => 'Local network']);
        $external = DB::table('networks')->insertGetId(['name' => 'External network']);
        $office = $this->organization($network, 'Coordination', 'coordinator');
        $donor = $this->organization($network, 'Marché Atlas', 'donor');
        $site = $this->organization($network, 'Site One', 'receiver');
        $otherSite = $this->organization($network, 'Site Two', 'receiver');
        $outsideDonor = $this->organization($external, 'Marché extérieur', 'donor');
        $items = collect(range(1, 25))->map(fn (int $index) => $this->createDonation($donor, "Café {$index}"));
        $this->createDonation($outsideDonor, 'Café private');
        $pending = $this->createDonation($donor, 'Légumes', 10);
        $this->delivery($pending, $site);
        $this->delivery($pending, $otherSite);

        $this->actingAs(User::factory()->create(['organization_id' => $office->id]));
        $this->getJson('/api/donations?page=1')->assertOk()->assertJsonCount(10, 'donations')
            ->assertJsonPath('total', 26)->assertJsonPath('pages', 3)->assertJsonPath('donations.0.id', $pending->id);
        $this->getJson('/api/donations?page=2&q=cafe%20marche')->assertOk()->assertJsonCount(10, 'donations')
            ->assertJsonPath('matched', 25)->assertJsonPath('donations.0.id', $items[14]->id);
        $this->getJson('/api/donations?page=99&status=announced')->assertOk()
            ->assertJsonPath('page', 3)->assertJsonCount(5, 'donations');
        $reference = 'FR-'.str_pad((string) $items[0]->id, 4, '0', STR_PAD_LEFT);
        $this->getJson('/api/donations?q='.$reference)->assertOk()->assertJsonPath('matched', 1);

        $this->actingAs(User::factory()->create(['organization_id' => $site->id]))
            ->getJson('/api/donations?status=pending')->assertOk()->assertJsonCount(1, 'donations')
            ->assertJsonPath('donations.0.assigned', 5)->assertJsonMissingPath('donations.0.collected_quantity');
        $this->getJson('/api/donations?q=cafe')->assertOk()->assertJsonPath('matched', 0);
    }

    public function test_compact_workspace_preserves_role_counters_and_only_keeps_actionable_work(): void
    {
        $network = DB::table('networks')->insertGetId(['name' => 'Local network']);
        $office = $this->organization($network, 'Coordination', 'coordinator');
        $donor = $this->organization($network, 'Market', 'donor');
        $site = $this->organization($network, 'Receiving site', 'receiver');
        $this->createDonation($donor, 'Draft');
        $closed = $this->createDonation($donor, 'Completed', 5);
        $this->delivery($closed, $site, ['received_quantity' => 5, 'received_at' => now()]);
        $unallocated = $this->createDonation($donor, 'Needs allocation', 10);
        $this->delivery($unallocated, $site, ['received_quantity' => 5, 'received_at' => now()]);
        $pending = $this->createDonation($donor, 'In transit', 5);
        $this->delivery($pending, $site);
        $shortage = $this->createDonation($donor, 'Shortage', 5);
        $this->delivery($shortage, $site, ['received_quantity' => 3, 'received_at' => now()]);

        $this->actingAs(User::factory()->create(['organization_id' => $office->id]))
            ->getJson('/api/workspace?summary=1')->assertOk()->assertJsonCount(0, 'donations')
            ->assertJsonPath('dashboard.donations', 5)->assertJsonCount(1, 'pickups')
            ->assertJsonCount(1, 'dispatches')->assertJsonPath('dispatches.0.donation_id', $pending->id)
            ->assertJsonCount(1, 'discrepancies')->assertJsonPath('discrepancies.0.donation_id', $shortage->id);
        $this->actingAs(User::factory()->create(['organization_id' => $donor->id]))
            ->getJson('/api/workspace?summary=1')->assertOk()->assertJsonPath('dashboard', [
                'donations' => 5, 'awaiting_pickup_or_dispatch' => 1, 'awaiting_receipt' => 1, 'closed' => 1,
            ])->assertJsonCount(0, 'dispatches');
        $this->actingAs(User::factory()->create(['organization_id' => $site->id]))
            ->getJson('/api/workspace?summary=1')->assertOk()->assertJsonPath('dashboard', [
                'donations' => 4, 'awaiting_pickup_or_dispatch' => 0, 'awaiting_receipt' => 1, 'closed' => 2,
            ])->assertJsonCount(0, 'discrepancies');
    }

    private function organization(int $network, string $name, string $kind): Organization
    {
        return Organization::create(['network_id' => $network, 'name' => $name, 'kind' => $kind]);
    }

    private function createDonation(Organization $donor, string $product, ?int $collected = null): Donation
    {
        return Donation::create([
            'network_id' => $donor->network_id, 'donor_id' => $donor->id, 'request_id' => (string) Str::uuid(),
            'product' => $product, 'unit' => 'crates', 'offered_quantity' => 10, 'collected_quantity' => $collected,
            'pickup_date' => now()->toDateString(), 'pickup_address' => 'Fictional pickup',
        ]);
    }

    private function delivery(Donation $donation, Organization $site, array $attributes = []): void
    {
        $donation->allocations()->create($attributes + [
            'request_id' => (string) Str::uuid(), 'receiver_id' => $site->id, 'quantity' => 5, 'dispatch_required' => false,
        ]);
    }
}
