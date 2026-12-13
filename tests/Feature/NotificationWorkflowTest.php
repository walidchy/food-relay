<?php

namespace Tests\Feature;

use App\Models\Donation;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class NotificationWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $coordinator;

    private User $teammate;

    private User $donor;

    private User $firstSite;

    private User $secondSite;

    private User $outsider;

    protected function setUp(): void
    {
        parent::setUp();
        $network = DB::table('networks')->insertGetId(['name' => 'Test network']);
        $foreign = DB::table('networks')->insertGetId(['name' => 'Foreign network']);
        $this->coordinator = $this->member($network, 'Coordination', 'coordinator');
        $this->teammate = User::factory()->create(['organization_id' => $this->coordinator->organization_id]);
        $this->donor = $this->member($network, 'Test market', 'donor');
        $this->firstSite = $this->member($network, 'First site', 'receiver');
        $this->secondSite = $this->member($network, 'Second site', 'receiver');
        $this->outsider = $this->member($foreign, 'Foreign desk', 'coordinator');
    }

    public function test_operational_notifications_follow_donation_and_delivery_access(): void
    {
        $this->travelTo(Carbon::parse('2026-12-13 12:00', 'Africa/Casablanca'));
        $this->getJson('/api/notifications')->assertUnauthorized();
        $id = $this->actingAs($this->donor)->postJson('/api/donations', [
            'request_id' => Str::uuid()->toString(), 'product' => 'Vegetables', 'unit' => 'crates', 'offered_quantity' => 40,
            'pickup_date' => '2026-12-14', 'pickup_address' => 'Private pickup address',
        ])->assertCreated()->json('id');
        $path = "/api/donations/{$id}";
        $this->getJson('/api/notifications')->assertOk()->assertJsonCount(0, 'notifications');

        $announced = $this->actingAs($this->coordinator)->getJson('/api/notifications')->assertOk()
            ->assertJsonPath('notifications.0.action', 'announced')->assertJsonPath('unread_count', 1)
            ->json('notifications.0.id');

        $this->actingAs($this->outsider)->getJson('/api/notifications')->assertOk()->assertJsonCount(0, 'notifications');
        $this->postJson("/api/notifications/{$announced}/read")->assertNotFound();

        $this->actingAs($this->coordinator)->postJson($path.'/pickup', [
            'date' => '2026-12-14', 'starts_at' => '09:15', 'ends_at' => '10:30', 'version' => 0,
        ])->assertOk();
        $this->postJson($path.'/collect', ['quantity' => 40])->assertOk();
        $this->actingAs($this->donor)->getJson('/api/notifications')->assertOk()
            ->assertJsonPath('notifications.0.action', 'collected')
            ->assertJsonPath('notifications.1.pickup.starts_at', '09:15')->assertJsonCount(2, 'notifications');

        $first = $this->actingAs($this->coordinator)->postJson($path.'/allocations', $this->assignment($this->firstSite, 25))
            ->assertCreated()->json('id');
        $second = $this->postJson($path.'/allocations', $this->assignment($this->secondSite, 15))->assertCreated()->json('id');
        $secondEvent = $this->actingAs($this->secondSite)->getJson('/api/notifications')->assertOk()
            ->assertJsonCount(1, 'notifications')->assertJsonPath('notifications.0.quantity', 15)
            ->json('notifications.0.id');
        $this->actingAs($this->firstSite)->postJson("/api/notifications/{$secondEvent}/read")->assertNotFound();
        $this->actingAs($this->coordinator)->postJson($path."/allocations/{$second}/cancel", ['note' => 'Private cancellation note.'])->assertOk();
        $this->actingAs($this->secondSite)->getJson('/api/notifications')->assertOk()->assertJsonCount(0, 'notifications');
        $this->postJson("/api/notifications/{$secondEvent}/read")->assertNotFound();

        $allocationPath = $path."/allocations/{$first}";
        $this->actingAs($this->coordinator)->postJson($allocationPath.'/dispatch', ['note' => 'Private handoff note.'])->assertOk();
        $inbox = $this->actingAs($this->firstSite)->getJson('/api/notifications')->assertOk()
            ->assertJsonPath('notifications.0.action', 'dispatched')->assertJsonPath('notifications.0.donation_id', $id)
            ->assertJsonCount(2, 'notifications');
        $this->assertStringNotContainsString('Private handoff note.', $inbox->getContent());
        $this->assertStringNotContainsString('Private pickup address', $inbox->getContent());

        $this->postJson($allocationPath.'/receive', ['quantity' => 23])->assertOk();
        $this->actingAs($this->coordinator)->getJson('/api/notifications')->assertOk()
            ->assertJsonPath('notifications.0.action', 'receipt_shortage')->assertJsonPath('notifications.0.shortage', 2)
            ->assertJsonPath('unread_count', 2);
        $this->travelBack();
    }

    public function test_read_state_is_personal_and_bulk_read_leaves_later_events_unread(): void
    {
        $donation = Donation::create([
            'network_id' => $this->donor->organization->network_id, 'donor_id' => $this->donor->organization_id,
            'request_id' => Str::uuid()->toString(), 'product' => 'Bread', 'unit' => 'boxes', 'offered_quantity' => 8,
            'pickup_address' => 'Demo', 'pickup_date' => '2026-12-14',
        ]);
        for ($index = 0; $index < 22; $index++) {
            $this->event($donation);
        }
        $firstPage = $this->actingAs($this->coordinator)->getJson('/api/notifications?unread=1')->assertOk()
            ->assertJsonCount(20, 'notifications')->assertJsonPath('unread_count', 22);
        $before = $firstPage->json('next_before');
        $through = $firstPage->json('latest_id');
        $this->getJson('/api/notifications?before='.$before)->assertOk()->assertJsonCount(2, 'notifications')
            ->assertJsonPath('next_before', null);

        $this->postJson("/api/notifications/{$through}/read")->assertOk()->assertJsonPath('unread_count', 21);
        $this->postJson("/api/notifications/{$through}/read")->assertOk()->assertJsonPath('unread_count', 21);
        $this->getJson('/api/notifications')->assertOk()->assertJsonPath('notifications.0.unread', false);
        $this->event($donation);
        $this->postJson('/api/notifications/read-all', ['through' => $through])->assertOk()->assertJsonPath('unread_count', 1);
        $this->postJson('/api/notifications/read-all', ['through' => $through])->assertOk()->assertJsonPath('unread_count', 1);
        $this->getJson('/api/notifications?unread=1')->assertOk()->assertJsonCount(1, 'notifications');

        $this->actingAs($this->teammate)->getJson('/api/notifications/unread')->assertOk()->assertJsonPath('unread_count', 23);
        $this->actingAs($this->outsider)->postJson('/api/notifications/read-all', ['through' => $through])
            ->assertOk()->assertJsonPath('unread_count', 0);
        $this->assertDatabaseCount('notification_reads', 22);
    }

    private function member(int $network, string $name, string $kind): User
    {
        $organization = Organization::create(['network_id' => $network, 'name' => $name, 'kind' => $kind]);

        return User::factory()->create(['organization_id' => $organization->id]);
    }

    private function assignment(User $receiver, int $quantity): array
    {
        return ['request_id' => Str::uuid()->toString(), 'receiver_id' => $receiver->organization_id, 'quantity' => $quantity];
    }

    private function event(Donation $donation): void
    {
        DB::table('donation_events')->insert([
            'donation_id' => $donation->id, 'user_id' => $this->donor->id, 'action' => 'announced',
            'details' => json_encode(['quantity' => 8]), 'created_at' => now(),
        ]);
    }
}
