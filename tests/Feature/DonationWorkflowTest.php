<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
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
        $firstPath = $path."/allocations/{$allocationOne}";
        $secondPath = $path."/allocations/{$allocationTwo}";
        $this->getJson($path)->assertOk()->assertJsonPath('status', 'ready_dispatch')
            ->assertJsonPath('awaiting_dispatch', 2)->assertJsonPath('pending', 0);
        $this->getJson('/api/workspace')->assertOk()->assertJsonCount(2, 'dispatches')
            ->assertJsonPath('dispatches.0.awaiting_dispatch', true);

        $this->actingAs($this->firstSite)->getJson($path)->assertOk()
            ->assertJsonCount(1, 'allocations')->assertJsonMissingPath('collected_quantity')->assertJsonMissingPath('pickup_address')
            ->assertJsonPath('allocations.0.awaiting_dispatch', true);
        $this->getJson('/api/workspace')->assertOk()->assertJsonCount(0, 'dispatches');
        $this->postJson($firstPath.'/receive', ['quantity' => 25])->assertConflict();
        $this->postJson($firstPath.'/dispatch')->assertForbidden();
        $this->postJson($firstPath.'/cancel', ['note' => 'Attempt to cancel'])->assertForbidden();
        $this->postJson($secondPath.'/receive', ['quantity' => 15])->assertNotFound();

        $handoff = ['note' => 'Use the side entrance.'];
        $this->actingAs($this->coordinator)->postJson($firstPath.'/dispatch', $handoff)->assertOk();
        $this->postJson($firstPath.'/dispatch', $handoff)->assertOk();
        $this->postJson($firstPath.'/dispatch', ['note' => 'Different instructions.'])->assertConflict();
        $this->postJson($firstPath.'/cancel', ['note' => 'Already left.'])->assertConflict();
        $this->postJson($secondPath.'/dispatch')->assertOk();
        $this->getJson($path)->assertOk()->assertJsonPath('status', 'in_transit')
            ->assertJsonPath('awaiting_dispatch', 0)->assertJsonPath('pending', 2);
        $this->actingAs($this->firstSite)->getJson($path)->assertOk()
            ->assertJsonPath('allocations.0.dispatch_note', $handoff['note'])
            ->assertJsonPath('allocations.0.awaiting_dispatch', false);
        $this->postJson($firstPath.'/receive', ['quantity' => 26])
            ->assertUnprocessable()->assertJsonValidationErrors('quantity');
        $this->postJson($firstPath.'/receive', ['quantity' => 25])->assertOk();
        $this->postJson($firstPath.'/receive', ['quantity' => 25])->assertOk();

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
            ->assertJsonPath('received', 38)->assertJsonPath('events.0.action', 'resolved')->assertJsonCount(9, 'events');
    }

    public function test_best_before_date_is_optional_validated_and_preserved_in_donation_edits(): void
    {
        $this->actingAs($this->donor)->postJson('/api/donations', $this->announcement([
            'best_before_date' => 'not-a-date',
        ]))->assertUnprocessable()->assertJsonValidationErrors('best_before_date');

        $announcement = $this->announcement(['best_before_date' => '2026-12-20']);
        $id = $this->postJson('/api/donations', $announcement)->assertCreated()->json('id');
        $path = "/api/donations/{$id}";

        $this->getJson($path)->assertOk()->assertJsonPath('best_before_date', '2026-12-20');
        $this->getJson('/api/workspace')->assertOk()
            ->assertJsonPath('donations.0.best_before_date', '2026-12-20');

        $edit = array_replace($announcement, ['best_before_date' => '2026-12-22', 'version' => 0]);
        $this->patchJson($path, $edit)->assertOk();
        $this->actingAs($this->coordinator)->getJson($path)->assertOk()->assertJsonPath('best_before_date', '2026-12-22')
            ->assertJsonPath('events.0.edited_fields', ['best_before_date']);
        $this->getJson('/api/donations?q=Vegetables')->assertOk()
            ->assertJsonPath('donations.0.best_before_date', '2026-12-22');
    }

    public function test_pre_collection_edits_keep_the_original_announcement_and_protect_the_pickup_plan(): void
    {
        $this->travelTo(Carbon::parse('2026-12-15 10:00:00', 'UTC'));
        $announcement = $this->announcement(['pickup_date' => '2026-12-16']);
        $id = $this->actingAs($this->donor)->postJson('/api/donations', $announcement)->assertCreated()->json('id');
        $path = "/api/donations/{$id}";
        $edit = ['product' => 'Winter vegetables', 'version' => 0] + $announcement;
        $this->actingAs($this->firstSite)->patchJson($path, $edit)->assertForbidden();
        $this->actingAs($this->coordinator)->postJson($path.'/pickup', [
            'date' => '2026-12-16', 'starts_at' => '09:00', 'ends_at' => '10:30', 'version' => 0,
        ])->assertOk();
        $this->actingAs($this->donor)->patchJson($path, $edit)->assertOk();
        $this->patchJson($path, $edit)->assertOk();
        $this->patchJson($path, ['offered_quantity' => 42] + $edit)->assertConflict();
        $this->getJson($path)->assertOk()->assertJsonPath('product', 'Winter vegetables')
            ->assertJsonPath('pickup.confirmed', true)->assertJsonPath('pickup.version', 1)->assertJsonPath('details_version', 1);

        $edit = ['pickup_address' => 'North loading gate', 'version' => 1] + $edit;
        $this->patchJson($path, $edit)->assertOk();
        $this->postJson('/api/donations', $announcement)->assertOk()->assertJsonPath('id', $id);
        $this->postJson('/api/donations', ['product' => $edit['product']] + $announcement)->assertConflict();
        $this->actingAs($this->coordinator)->getJson($path)->assertOk()->assertJsonPath('pickup.confirmed', false)
            ->assertJsonPath('pickup.version', 2)->assertJsonPath('pickup_address', 'North loading gate')
            ->assertJsonPath('events.0.edited_fields', ['pickup_address'])->assertJsonPath('events.0.pickup_reset', true);
        $this->getJson('/api/notifications')->assertOk()->assertJsonPath('notifications.0.action', 'donation_edited');
        $this->postJson($path.'/pickup', ['date' => '2026-12-16', 'version' => 1])->assertConflict();
        $collection = ['quantity' => 40, 'details_version' => 0, 'pickup_version' => 1];
        $this->postJson($path.'/collect', $collection)->assertConflict();
        $this->postJson($path.'/pickup', ['date' => '2026-12-16', 'version' => 2])->assertOk();
        $this->postJson($path.'/collect', ['details_version' => 2, 'pickup_version' => 2] + $collection)->assertConflict();
        $this->postJson($path.'/collect', ['details_version' => 2, 'pickup_version' => 3] + $collection)->assertOk();
        $this->postJson($path.'/collect', ['details_version' => 2, 'pickup_version' => 3] + $collection)->assertOk();
        $this->patchJson($path, ['unit' => 'kg', 'version' => 2] + $edit)->assertConflict();
    }

    public function test_dispatch_deadlines_prioritize_overdue_receipts_until_the_site_confirms(): void
    {
        $departure = Carbon::parse('2026-12-14 10:00', 'UTC');
        $this->travelTo($departure);
        config(['relay.receipt_window_hours' => 5]);
        $id = $this->actingAs($this->donor)->postJson('/api/donations', $this->announcement())->assertCreated()->json('id');
        $path = "/api/donations/{$id}";
        $this->actingAs($this->coordinator)->postJson($path.'/collect', ['quantity' => 40])->assertOk();
        $first = $this->postJson($path.'/allocations', $this->allocation($this->firstSite, 10))->assertCreated()->json('id');
        $second = $this->postJson($path.'/allocations', $this->allocation($this->secondSite, 20))->assertCreated()->json('id');
        $waiting = $this->postJson($path.'/allocations', $this->allocation($this->firstSite, 10))->assertCreated()->json('id');
        $firstPath = $path."/allocations/{$first}";
        $firstDeadline = $departure->copy()->addHours(3);
        $secondDeadline = $departure->copy()->addHours(5);
        $payload = ['receipt_hours' => 3, 'note' => 'Use the side entrance.'];

        $this->postJson($firstPath.'/dispatch', ['receipt_hours' => 0])->assertUnprocessable()->assertJsonValidationErrors('receipt_hours');
        $this->postJson($path."/allocations/{$second}/dispatch")->assertOk();
        $this->postJson($firstPath.'/dispatch', $payload)->assertOk();
        $this->postJson($firstPath.'/dispatch', $payload)->assertOk();
        $this->postJson($firstPath.'/dispatch', ['receipt_hours' => 4] + $payload)->assertConflict();

        config(['relay.receipt_window_hours' => 2]);
        $this->travelTo($firstDeadline->copy()->subSecond());
        $this->getJson('/api/workspace')->assertOk()
            ->assertJsonPath('dispatches.0.id', $first)
            ->assertJsonPath('dispatches.0.receipt_due_at', $firstDeadline->toJSON())
            ->assertJsonPath('dispatches.0.receipt_overdue', false)
            ->assertJsonPath('dispatches.1.id', $second)
            ->assertJsonPath('dispatches.1.receipt_due_at', $secondDeadline->toJSON())
            ->assertJsonPath('dispatches.2.id', $waiting)->assertJsonPath('dispatches.2.receipt_due_at', null);

        $this->travelTo($firstDeadline);
        $this->getJson('/api/workspace')->assertOk()->assertJsonPath('dispatches.0.receipt_overdue', true)
            ->assertJsonPath('dispatches.1.receipt_overdue', false);
        $this->actingAs($this->secondSite)->getJson($path)->assertOk()->assertJsonCount(1, 'allocations')
            ->assertJsonPath('allocations.0.receipt_due_at', $secondDeadline->toJSON())
            ->assertJsonPath('allocations.0.receipt_overdue', false);
        $this->getJson('/api/workspace')->assertOk()->assertJsonCount(0, 'dispatches');

        $this->actingAs($this->firstSite)->postJson($firstPath.'/receive', ['quantity' => 10])->assertOk();
        $allocations = collect($this->getJson($path)->assertOk()->json('allocations'));
        $receipt = $allocations->firstWhere('id', $first);
        $this->assertSame($firstDeadline->toJSON(), $receipt['receipt_due_at']);
        $this->assertFalse($receipt['receipt_overdue']);
        $this->actingAs($this->coordinator)->getJson('/api/workspace')->assertOk()->assertJsonCount(2, 'dispatches')
            ->assertJsonPath('dispatches.0.id', $second);

        DB::table('allocations')->where('id', $second)->update(['receipt_due_at' => null]);
        $this->getJson('/api/workspace')->assertOk()
            ->assertJsonPath('dispatches.0.receipt_due_at', $departure->copy()->addHours(2)->toJSON())
            ->assertJsonPath('dispatches.0.receipt_overdue', true);
    }

    public function test_coordinators_can_log_and_schedule_private_receipt_follow_ups(): void
    {
        $this->travelTo(Carbon::parse('2026-12-15 10:00:00', 'UTC'));
        $id = $this->actingAs($this->donor)->postJson('/api/donations', $this->announcement())->assertCreated()->json('id');
        $path = "/api/donations/{$id}";
        $this->actingAs($this->coordinator)->postJson($path.'/collect', ['quantity' => 40])->assertOk();
        $allocation = $this->postJson($path.'/allocations', $this->allocation($this->firstSite, 40))->assertCreated()->json('id');
        $delivery = $path."/allocations/{$allocation}";
        $followUps = $delivery.'/follow-ups';
        $first = ['request_id' => (string) Str::uuid(), 'note' => 'Spoke to the receiving team.', 'check_in_hours' => 2];

        $this->postJson($followUps, $first)->assertConflict();
        $this->postJson($delivery.'/dispatch', ['receipt_hours' => 8])->assertOk();
        $deadline = now()->addHours(8)->toJSON();
        $this->postJson($followUps, ['check_in_hours' => 169] + $first)->assertUnprocessable()->assertJsonValidationErrors('check_in_hours');
        $this->postJson($followUps, ['note' => '  '] + $first)->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->actingAs($this->firstSite)->postJson($followUps, $first)->assertForbidden();
        $network = DB::table('networks')->insertGetId(['name' => 'Other network']);
        $otherCoordinator = $this->member($network, 'Other coordination', 'coordinator');
        $this->actingAs($otherCoordinator)->postJson($followUps, $first)->assertNotFound();

        $nextCheck = now()->addHours(2);
        $this->actingAs($this->coordinator)->postJson($followUps, $first)->assertOk();
        $this->postJson($followUps, $first)->assertOk();
        $this->postJson($followUps, ['note' => 'A conflicting retry.'] + $first)->assertConflict();
        $this->getJson('/api/workspace')->assertOk()->assertJsonPath('dispatches.0.follow_up.note', $first['note'])
            ->assertJsonPath('dispatches.0.follow_up.name', $this->coordinator->name)
            ->assertJsonPath('dispatches.0.follow_up.next_check_at', $nextCheck->toJSON())
            ->assertJsonPath('dispatches.0.follow_up.due', false);

        $this->travelTo($nextCheck);
        $this->getJson('/api/workspace')->assertOk()->assertJsonPath('dispatches.0.follow_up.due', true)
            ->assertJsonPath('dispatches.0.receipt_due_at', $deadline)->assertJsonPath('dispatches.0.receipt_overdue', false);
        $second = ['request_id' => (string) Str::uuid(), 'note' => 'The site will submit its receipt shortly.'];
        $this->postJson($followUps, $second)->assertOk();
        $this->getJson('/api/workspace')->assertOk()->assertJsonPath('dispatches.0.follow_up.note', $second['note'])
            ->assertJsonPath('dispatches.0.follow_up.next_check_at', null)->assertJsonPath('dispatches.0.follow_up.due', false);
        $this->getJson($path)->assertOk()->assertJsonPath('events.0.action', 'receipt_followed_up')
            ->assertJsonPath('events.0.receiver', 'First site')->assertJsonPath('events.0.reason', $second['note'])
            ->assertJsonPath('events.1.reason', $first['note'])->assertJsonPath('events.1.next_check_at', $nextCheck->toJSON());
        $this->actingAs($this->firstSite)->getJson($path)->assertOk()->assertJsonCount(0, 'events')->assertDontSee($first['note']);
        $this->getJson('/api/notifications')->assertOk()->assertJsonMissing(['action' => 'receipt_followed_up']);
        $this->postJson($delivery.'/receive', ['quantity' => 40])->assertOk();

        $this->actingAs($this->coordinator)->getJson('/api/workspace')->assertOk()->assertJsonCount(0, 'dispatches');
        $this->postJson($followUps, $first)->assertOk();
        $this->postJson($followUps, ['request_id' => (string) Str::uuid()] + $first)->assertConflict();
        $this->assertSame(2, DB::table('donation_events')->where('action', 'receipt_followed_up')->count());
    }

    public function test_discrepancy_queue_tracks_partial_resolutions_and_keeps_each_outcome(): void
    {
        $id = $this->actingAs($this->donor)->postJson('/api/donations', $this->announcement())->assertCreated()->json('id');
        $path = "/api/donations/{$id}";
        $this->actingAs($this->coordinator)->postJson($path.'/collect', ['quantity' => 40])->assertOk();
        $first = $this->postJson($path.'/allocations', $this->allocation($this->firstSite, 25))->assertCreated()->json('id');
        $second = $this->postJson($path.'/allocations', $this->allocation($this->secondSite, 15))->assertCreated()->json('id');
        $firstPath = $path."/allocations/{$first}";
        $secondPath = $path."/allocations/{$second}";
        $this->postJson($firstPath.'/dispatch')->assertOk();
        $this->postJson($secondPath.'/dispatch')->assertOk();
        $this->actingAs($this->firstSite)->postJson($firstPath.'/receive', ['quantity' => 25])->assertOk();
        $this->actingAs($this->secondSite)->postJson($secondPath.'/receive', ['quantity' => 13])->assertOk();

        $returned = ['resolution' => 'returned', 'note' => 'One crate went back to the donor.', 'quantity' => 1];
        $damaged = [
            'resolution' => 'damaged', 'note' => 'One crate was damaged during transport.',
            'quantity' => 1, 'request_id' => Str::uuid()->toString(),
        ];
        $this->postJson($secondPath.'/resolve', $damaged)->assertForbidden();
        $this->getJson('/api/workspace')->assertOk()->assertJsonCount(0, 'discrepancies');

        $otherNetwork = DB::table('networks')->insertGetId(['name' => 'Other network']);
        $this->actingAs($this->member($otherNetwork, 'Other coordinator', 'coordinator'))
            ->getJson('/api/workspace')->assertOk()->assertJsonCount(0, 'discrepancies');
        $this->postJson($secondPath.'/resolve', $damaged)->assertNotFound();

        $this->actingAs($this->coordinator)->getJson('/api/workspace')->assertOk()
            ->assertJsonCount(1, 'discrepancies')->assertJsonPath('discrepancies.0.id', $second)
            ->assertJsonPath('discrepancies.0.donation_id', $id)->assertJsonPath('discrepancies.0.unresolved_quantity', 2);
        $this->postJson($secondPath.'/resolve', $returned)->assertUnprocessable()->assertJsonValidationErrors('request_id');
        $returned['request_id'] = Str::uuid()->toString();
        $this->postJson($secondPath.'/resolve', $returned)->assertOk();
        $this->postJson($secondPath.'/resolve', $returned)->assertOk();
        $this->postJson($secondPath.'/resolve', ['quantity' => 2] + $returned)->assertConflict();
        $this->postJson($secondPath.'/resolve', ['quantity' => 2] + $damaged)
            ->assertUnprocessable()->assertJsonValidationErrors('quantity');
        $this->assertDatabaseCount('discrepancy_resolutions', 1);
        $this->getJson('/api/workspace')->assertOk()
            ->assertJsonPath('discrepancies.0.resolved_quantity', 1)->assertJsonPath('discrepancies.0.unresolved_quantity', 1);
        $detail = $this->getJson($path)->assertOk()->assertJsonPath('status', 'shortage')->assertJsonPath('shortage', 1)
            ->assertJsonPath('events.0.action', 'resolution_recorded');
        $delivery = collect($detail->json('allocations'))->firstWhere('id', $second);
        $this->assertNull($delivery['resolved_at']);
        $this->assertSame(1, $delivery['unresolved_quantity']);
        $this->getJson('/api/donations/report?from=2026-12-13&to=2026-12-13')->assertOk()
            ->assertJsonPath('units.0.unresolved', 1)->assertJsonPath('units.0.received', 38);

        $this->actingAs($this->donor)->getJson($path)->assertOk()->assertJsonPath('shortage', 1)->assertJsonMissingPath('allocations');
        $this->actingAs($this->firstSite)->getJson($path)->assertOk()->assertJsonCount(0, 'allocations.0.resolutions');
        $this->actingAs($this->secondSite)->getJson($path)->assertOk()->assertJsonCount(1, 'allocations')
            ->assertJsonPath('allocations.0.resolutions.0.note', $returned['note']);
        $this->getJson('/api/notifications')->assertOk()
            ->assertJsonPath('notifications.0.action', 'resolution_recorded')->assertJsonPath('notifications.0.quantity', 1);

        $this->actingAs($this->coordinator)->postJson($secondPath.'/resolve', $damaged)->assertOk();
        $this->postJson($secondPath.'/resolve', $damaged)->assertOk();
        $this->postJson($secondPath.'/resolve', $returned)->assertOk();
        $this->assertDatabaseCount('discrepancy_resolutions', 2);
        $this->getJson('/api/workspace')->assertOk()->assertJsonCount(0, 'discrepancies');
        $detail = $this->getJson($path)->assertOk()->assertJsonPath('status', 'closed')->assertJsonPath('shortage', 0)
            ->assertJsonPath('received', 38)->assertJsonPath('events.0.action', 'resolved')->assertJsonCount(10, 'events');
        $delivery = collect($detail->json('allocations'))->firstWhere('id', $second);
        $this->assertSame(2, $delivery['resolved_quantity']);
        $this->assertNull($delivery['resolution']);
        $this->assertSame(['returned', 'damaged'], array_column($delivery['resolutions'], 'outcome'));
    }

    public function test_coordinator_can_account_for_food_that_could_not_be_allocated(): void
    {
        $id = $this->actingAs($this->donor)->postJson('/api/donations', $this->announcement())->assertCreated()->json('id');
        $path = "/api/donations/{$id}";
        $outcome = [
            'quantity' => 10, 'outcome' => 'returned', 'note' => 'Donor took the remaining stock back.',
            'request_id' => Str::uuid()->toString(),
        ];
        $this->postJson($path.'/account-unallocated', $outcome)->assertForbidden();
        $this->actingAs($this->coordinator)->postJson($path.'/account-unallocated', $outcome)->assertConflict();
        $this->postJson($path.'/collect', ['quantity' => 40])->assertOk();
        $allocation = $this->postJson($path.'/allocations', $this->allocation($this->firstSite, 25))->assertCreated()->json('id');
        $correction = ['quantity' => 35, 'version' => 0, 'note' => 'Five crates were still with the donor at collection.'];
        $this->postJson($path.'/collect/correct', ['quantity' => 24] + $correction)
            ->assertUnprocessable()->assertJsonValidationErrors('quantity');
        $this->postJson($path.'/collect/correct', $correction)->assertOk();
        $this->postJson($path.'/collect/correct', $correction)->assertOk();
        $this->postJson($path.'/collect/correct', ['quantity' => 36] + $correction)->assertConflict();
        $this->postJson($path.'/account-unallocated', ['quantity' => 11] + $outcome)
            ->assertUnprocessable()->assertJsonValidationErrors('quantity');
        $this->postJson($path.'/account-unallocated', $outcome)->assertOk();
        $this->postJson($path.'/account-unallocated', $outcome)->assertOk();
        $this->postJson($path.'/account-unallocated', ['note' => 'Different explanation.'] + $outcome)->assertConflict();
        $this->postJson($path.'/allocations', $this->allocation($this->secondSite, 1))
            ->assertUnprocessable()->assertJsonValidationErrors('quantity');
        $this->postJson($path.'/collect/correct', ['quantity' => 34, 'version' => 1] + $correction)
            ->assertUnprocessable()->assertJsonValidationErrors('quantity');
        $this->getJson($path)->assertOk()->assertJsonPath('unassigned', 0)->assertJsonPath('unallocated_accounted', 10)
            ->assertJsonPath('events.0.outcome', 'returned')->assertJsonPath('events.0.reason', $outcome['note'])
            ->assertJsonPath('events.1.previous_quantity', 40)->assertJsonPath('events.1.quantity', 35)
            ->assertJsonCount(5, 'events');
        $delivery = $path."/allocations/{$allocation}";
        $this->postJson($delivery.'/dispatch')->assertOk();
        $this->actingAs($this->firstSite)->postJson($delivery.'/receive', ['quantity' => 25])->assertOk();
        $this->getJson($path)->assertOk()->assertJsonMissingPath('unallocated_accounted');
        $this->actingAs($this->coordinator)->getJson($path)->assertOk()->assertJsonPath('status', 'closed')
            ->assertJsonPath('received', 25)->assertJsonPath('collected_quantity', 35);
        $this->getJson('/api/donations/report?from=2026-12-13&to=2026-12-13')->assertOk()
            ->assertJsonPath('units.0.unallocated_accounted', 10)->assertJsonPath('units.0.received', 25);
        $csv = $this->get('/api/donations/export')->assertOk()->streamedContent();
        $csvRows = array_map(fn ($line) => str_getcsv($line, escape: ''), explode("\n", trim($csv)));
        $this->assertSame('Unallocated quantity accounted for', $csvRows[0][13]);
        $this->assertSame('10', $csvRows[1][13]);
    }

    public function test_receipt_corrections_update_the_queue_and_preserve_the_original_note(): void
    {
        $id = $this->actingAs($this->donor)->postJson('/api/donations', $this->announcement())->assertCreated()->json('id');
        $path = "/api/donations/{$id}";
        $this->actingAs($this->coordinator)->postJson($path.'/collect', ['quantity' => 40])->assertOk();
        $allocation = $this->postJson($path.'/allocations', $this->allocation($this->firstSite, 40))->assertCreated()->json('id');
        $delivery = $path."/allocations/{$allocation}";
        $correction = ['quantity' => 40, 'version' => 0, 'note' => 'A second count confirmed the four crates.'];
        $this->postJson($delivery.'/receive/correct', $correction)->assertConflict();
        $this->postJson($delivery.'/dispatch')->assertOk();
        $this->actingAs($this->firstSite)->postJson($delivery.'/receive', ['quantity' => 36, 'note' => 'Four might be missing.'])->assertOk();
        $this->postJson($delivery.'/receive/correct', $correction)->assertForbidden();
        $this->actingAs($this->coordinator)->postJson($delivery.'/receive/correct', ['quantity' => 41] + $correction)
            ->assertUnprocessable()->assertJsonValidationErrors('quantity');
        $this->postJson($delivery.'/receive/correct', $correction)->assertOk();
        $this->postJson($delivery.'/receive/correct', $correction)->assertOk();
        $this->postJson($delivery.'/receive/correct', ['quantity' => 39] + $correction)->assertConflict();
        $this->getJson('/api/workspace')->assertOk()->assertJsonCount(0, 'discrepancies');
        $this->getJson($path)->assertOk()->assertJsonPath('status', 'closed')->assertJsonPath('received', 40)
            ->assertJsonPath('events.0.previous_quantity', 36)->assertJsonPath('events.0.quantity', 40)
            ->assertJsonPath('events.0.reason', $correction['note'])->assertJsonCount(6, 'events');
        $this->actingAs($this->firstSite)->getJson($path)->assertOk()->assertJsonPath('allocations.0.receipt_note', 'Four might be missing.')
            ->assertJsonPath('allocations.0.receipt_correction_note', $correction['note']);
        $this->getJson('/api/notifications')->assertOk()->assertJsonPath('notifications.0.action', 'receipt_corrected');

        $this->actingAs($this->coordinator)->postJson($delivery.'/receive/correct', ['quantity' => 38, 'version' => 1] + $correction)->assertOk();
        $this->getJson('/api/workspace')->assertOk()->assertJsonPath('discrepancies.0.unresolved_quantity', 2);
        $this->postJson($delivery.'/resolve', [
            'quantity' => 1, 'resolution' => 'damaged', 'note' => 'One crate was damaged.',
            'request_id' => Str::uuid()->toString(),
        ])->assertOk();
        $this->postJson($delivery.'/receive/correct', ['quantity' => 39, 'version' => 2] + $correction)->assertConflict();
        $this->getJson('/api/workspace')->assertOk()->assertJsonPath('discrepancies.0.unresolved_quantity', 1);
    }

    public function test_canceling_an_uncollected_donation_preserves_history_and_removes_it_from_the_pickup_queue(): void
    {
        $this->actingAs($this->donor);
        $id = $this->postJson('/api/donations', $this->announcement())->assertCreated()->json('id');
        $path = "/api/donations/{$id}";
        $note = ['note' => 'The donation is no longer available.'];
        $this->actingAs($this->firstSite)->postJson($path.'/cancel', $note)->assertForbidden();
        $this->actingAs($this->donor)->postJson($path.'/cancel', $note)->assertOk();
        $this->postJson($path.'/cancel', $note)->assertOk();
        $this->postJson($path.'/cancel', ['note' => 'Different explanation.'])->assertConflict();
        $this->getJson($path)->assertOk()->assertJsonPath('status', 'cancelled')->assertJsonPath('cancellation_note', $note['note']);

        $this->actingAs($this->coordinator)->getJson('/api/workspace')->assertOk()->assertJsonCount(0, 'pickups');
        $this->postJson($path.'/collect', ['quantity' => 40])->assertConflict();
        $this->postJson($path.'/pickup', ['date' => '2026-12-19', 'version' => 0])->assertConflict();
        $this->postJson($path.'/allocations', $this->allocation($this->secondSite, 40))->assertConflict();
        $this->getJson($path)->assertOk()
            ->assertJsonPath('events.0.action', 'donation_cancelled')->assertJsonCount(2, 'events');
    }

    public function test_pickup_planner_tracks_rescheduling_permissions_and_the_local_clock(): void
    {
        $this->travelTo(Carbon::parse('2026-12-13 12:00', 'Africa/Casablanca'));
        $offered = $this->announcement(['product' => 'Planned pickup']);
        $id = $this->actingAs($this->donor)->postJson('/api/donations', $offered)->assertCreated()->json('id');
        $late = $this->postJson('/api/donations', $this->announcement(['pickup_date' => '2026-12-12']))->assertCreated()->json('id');
        $path = "/api/donations/{$id}";
        $plan = ['date' => '2026-12-13', 'starts_at' => '13:00', 'ends_at' => '14:00', 'version' => 0];

        $this->getJson('/api/workspace')->assertOk()->assertJsonCount(0, 'pickups');
        $this->postJson($path.'/pickup', $plan)->assertForbidden();
        $this->actingAs($this->coordinator)->getJson('/api/workspace')->assertOk()
            ->assertJsonPath('pickup_timezone', 'Africa/Casablanca')->assertJsonPath('pickup_today', '2026-12-13')
            ->assertJsonPath('pickups.0.id', $late)->assertJsonPath('pickups.0.phase', 'overdue')
            ->assertJsonPath('pickups.1.id', $id)->assertJsonPath('pickups.1.phase', 'today');

        $this->postJson($path.'/pickup', array_replace($plan, ['ends_at' => null]))
            ->assertUnprocessable()->assertJsonValidationErrors('ends_at');
        $this->postJson($path.'/pickup', array_replace($plan, ['ends_at' => '12:45']))
            ->assertUnprocessable()->assertJsonValidationErrors('ends_at');
        $this->postJson($path.'/pickup', array_replace($plan, ['starts_at' => '10:00', 'ends_at' => '11:00']))
            ->assertUnprocessable()->assertJsonValidationErrors('ends_at');
        $this->postJson($path.'/pickup', array_replace($plan, ['date' => '2026-12-12']))
            ->assertUnprocessable()->assertJsonValidationErrors('date');
        $this->postJson($path.'/pickup', $plan)->assertOk();
        $this->postJson($path.'/pickup', $plan)->assertOk();

        $this->travelTo(Carbon::parse('2026-12-13 14:01', 'Africa/Casablanca'));
        $this->getJson('/api/workspace')->assertOk()->assertJsonPath('pickups.1.phase', 'overdue');
        $moved = array_replace($plan, ['date' => '2026-12-14', 'starts_at' => null, 'ends_at' => null]);
        $this->postJson($path.'/pickup', $moved)->assertConflict();
        $this->postJson($path.'/pickup', array_replace($moved, ['version' => 1]))->assertOk();
        $this->getJson($path)->assertOk()->assertJsonPath('pickup.version', 2)
            ->assertJsonPath('requested_pickup_date', '2026-12-13')
            ->assertJsonPath('pickup.date', '2026-12-14')->assertJsonPath('pickup.confirmed', true)
            ->assertJsonPath('events.0.pickup.date', '2026-12-14')->assertJsonCount(3, 'events');
        $this->getJson('/api/workspace')->assertOk()->assertJsonPath('pickups.1.phase', 'upcoming');
        $this->assertStringContainsString('Planned pickup', $this->get('/api/donations/export?from=2026-12-14')->streamedContent());
        $this->assertStringNotContainsString('Planned pickup', $this->get('/api/donations/export?to=2026-12-13')->streamedContent());

        $this->actingAs($this->donor)->getJson($path)->assertOk()->assertJsonPath('pickup_date', '2026-12-14');
        $this->postJson('/api/donations', $offered)->assertOk()->assertJsonPath('id', $id);
        $this->actingAs($this->coordinator)->postJson($path.'/collect', ['quantity' => 38])->assertOk();
        $this->postJson($path.'/pickup', array_replace($moved, ['date' => '2026-12-15', 'version' => 2]))->assertConflict();
        $this->getJson('/api/workspace')->assertOk()->assertJsonCount(1, 'pickups');
        $this->travelBack();
    }

    public function test_cancelling_an_unshipped_delivery_releases_the_quantity_and_keeps_audit_history(): void
    {
        $id = $this->actingAs($this->donor)->postJson('/api/donations', $this->announcement())->assertCreated()->json('id');
        $path = "/api/donations/{$id}";
        $this->actingAs($this->coordinator)->postJson($path.'/collect', ['quantity' => 40])->assertOk();
        $original = $this->allocation($this->firstSite, 40);
        $allocationId = $this->postJson($path.'/allocations', $original)->assertCreated()->json('id');
        $allocationPath = $path."/allocations/{$allocationId}";

        $outsideId = DB::table('networks')->insertGetId(['name' => 'External dispatch team']);
        $outside = $this->member($outsideId, 'External coordinator', 'coordinator');
        $this->actingAs($outside)->getJson('/api/workspace')->assertOk()->assertJsonCount(0, 'dispatches');
        $this->postJson($allocationPath.'/dispatch')->assertNotFound();
        $this->postJson($allocationPath.'/cancel', ['note' => 'Wrong receiving site.'])->assertNotFound();

        $reason = ['note' => 'Wrong receiving site.'];
        $this->actingAs($this->coordinator)->postJson($allocationPath.'/cancel', $reason)->assertOk();
        $this->postJson($allocationPath.'/cancel', $reason)->assertOk();
        $this->postJson($allocationPath.'/cancel', ['note' => 'Different reason.'])->assertConflict();
        $this->postJson($allocationPath.'/dispatch')->assertConflict();
        $this->postJson($allocationPath.'/receive', ['quantity' => 40])->assertNotFound();
        $this->postJson($path.'/allocations', $original)->assertOk()->assertJsonPath('id', $allocationId);
        $this->getJson($path)->assertOk()->assertJsonPath('assigned', 0)->assertJsonPath('unassigned', 40)
            ->assertJsonPath('allocations.0.cancellation_note', $reason['note'])
            ->assertJsonPath('events.0.action', 'cancelled')->assertJsonCount(4, 'events');
        $this->getJson('/api/workspace')->assertOk()->assertJsonCount(0, 'dispatches');
        $this->postJson($path.'/allocations', $this->allocation($this->secondSite, 40))->assertCreated();
        $this->actingAs($this->firstSite)->getJson($path)->assertNotFound();
        $this->actingAs($this->secondSite)->getJson($path)->assertOk()->assertJsonCount(1, 'allocations');
    }

    public function test_a_legacy_allocation_can_still_receive_without_a_departure_timestamp(): void
    {
        $id = $this->actingAs($this->donor)->postJson('/api/donations', $this->announcement())->assertCreated()->json('id');
        $path = "/api/donations/{$id}";
        $this->actingAs($this->coordinator)->postJson($path.'/collect', ['quantity' => 40])->assertOk();
        $allocation = DB::table('allocations')->insertGetId($this->allocation($this->firstSite, 40) + ['donation_id' => $id]);

        $this->actingAs($this->firstSite)->getJson($path)->assertOk()
            ->assertJsonPath('allocations.0.dispatched_at', null)->assertJsonPath('pending', 1);
        $this->postJson($path."/allocations/{$allocation}/receive", ['quantity' => 40])->assertOk();
        $this->getJson($path)->assertOk()->assertJsonPath('status', 'closed');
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
        $login = $this->postJson('/login', ['email' => Str::upper($this->coordinator->email), 'password' => 'password'])
            ->assertOk()->assertJsonStructure(['csrf']);
        $this->assertStringContainsString('no-store', $login->headers->get('Cache-Control'));
        $this->getJson('/api/workspace')->assertOk()->assertJsonPath('user.role', 'coordinator');
        $this->postJson('/logout')->assertOk()->assertJsonStructure(['csrf']);
        $expired = $this->get('/api/workspace')->assertUnauthorized()->assertJsonStructure(['message', 'csrf']);
        $this->assertStringContainsString('no-store', $expired->headers->get('Cache-Control'));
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

    public function test_pickup_and_dispatch_contact_details_are_scoped_to_the_responsible_roles(): void
    {
        $this->donor->organization->update(['address' => 'Market main office', 'contact_phone' => '+212 612 345 678']);
        $this->firstSite->organization->update(['address' => 'First depot', 'contact_phone' => '+212 612 345 679']);
        $this->secondSite->organization->update(['address' => 'Second depot', 'contact_phone' => '+212 612 345 680']);
        $id = $this->actingAs($this->donor)->postJson('/api/donations', $this->announcement())->assertCreated()->json('id');
        $path = "/api/donations/{$id}";
        $this->actingAs($this->coordinator)->getJson('/api/workspace')->assertOk()
            ->assertJsonPath('pickups.0.pickup_address', 'Fictional pickup point')
            ->assertJsonPath('pickups.0.donor_contact.contact_phone', '+212 612 345 678');
        $this->postJson($path.'/collect', ['quantity' => 40])->assertOk();
        $this->postJson($path.'/allocations', $this->allocation($this->firstSite, 25))->assertCreated();
        $this->postJson($path.'/allocations', $this->allocation($this->secondSite, 15))->assertCreated();
        $this->getJson('/api/workspace')->assertOk()->assertJsonCount(2, 'dispatches')
            ->assertJsonFragment(['address' => 'First depot'])->assertJsonFragment(['address' => 'Second depot']);

        $this->actingAs($this->donor)->getJson($path)->assertOk()
            ->assertJsonMissingPath('allocations')->assertJsonMissingPath('donor_contact');
        $this->actingAs($this->firstSite)->getJson($path)->assertOk()->assertJsonMissingPath('donor_contact')
            ->assertJsonCount(1, 'allocations')->assertJsonPath('allocations.0.receiver_contact.address', 'First depot')
            ->assertJsonMissingExact(['contact_phone' => '+212 612 345 680']);
        $this->getJson('/api/workspace')->assertOk()->assertJsonCount(0, 'dispatches')->assertJsonCount(0, 'pickups');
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
