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

class ReportingTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_and_export_use_the_same_scoped_pickup_period_and_keep_units_separate(): void
    {
        $this->travelTo(Carbon::parse('2026-12-13 13:00', 'Africa/Casablanca'));
        $network = DB::table('networks')->insertGetId(['name' => 'Pilot network']);
        $outside = DB::table('networks')->insertGetId(['name' => 'Outside network']);
        $office = $this->organization($network, 'Coordination', 'coordinator');
        $donor = $this->organization($network, 'Market', 'donor');
        $receiver = $this->organization($network, 'Pilot site', 'receiver');
        $outsider = $this->organization($outside, 'Outside market', 'donor');
        $coordinator = User::factory()->create(['organization_id' => $office->id]);
        $member = User::factory()->create(['organization_id' => $donor->id]);
        $siteMember = User::factory()->create(['organization_id' => $receiver->id]);

        $crates = $this->donation($donor, [
            'product' => 'Rescheduled crates', 'pickup_date' => '2026-12-15', 'scheduled_pickup_date' => '2026-12-11',
            'offered_quantity' => 40, 'collected_quantity' => 40,
        ]);
        $this->delivery($crates, $receiver, ['quantity' => 25, 'received_quantity' => 25]);
        $this->delivery($crates, $receiver, ['quantity' => 15, 'received_quantity' => 13]);

        $kilograms = $this->donation($donor, [
            'product' => 'Local kilograms', 'unit' => 'kg', 'offered_quantity' => 80, 'collected_quantity' => 75,
        ]);
        $this->delivery($kilograms, $receiver, ['quantity' => 40, 'dispatch_required' => true]);
        $this->delivery($kilograms, $receiver, ['quantity' => 20, 'dispatch_required' => true, 'dispatched_at' => now()]);
        $this->delivery($kilograms, $receiver, ['quantity' => 10, 'dispatch_required' => true, 'cancelled_at' => now()]);
        $this->donation($donor, ['product' => 'Canceled crates', 'offered_quantity' => 500, 'cancelled_at' => now()]);
        $this->donation($donor, ['product' => 'Pending boxes', 'unit' => 'boxes', 'offered_quantity' => 12]);
        $this->donation($donor, ['product' => 'Outside range', 'pickup_date' => '2026-12-14']);
        $this->donation($outsider, ['product' => 'Outside workspace']);

        $path = '/api/donations/report?from=2026-12-10&to=2026-12-13';
        $this->getJson($path)->assertUnauthorized();
        $this->actingAs($member)->getJson($path)->assertForbidden();
        $this->actingAs($siteMember)->getJson($path)->assertForbidden();
        $report = $this->actingAs($coordinator)->getJson($path)->assertOk()->assertJsonStructure(['period', 'counts', 'units', 'trend', 'sites']);
        $report->assertJsonPath('period.interval', 'week')
            ->assertJsonPath('counts.donations', 4)->assertJsonPath('counts.cancelled', 1)
            ->assertJsonPath('counts.awaiting_pickup', 1)->assertJsonPath('counts.awaiting_dispatch', 1)
            ->assertJsonPath('counts.awaiting_receipt', 1)->assertJsonPath('counts.open_discrepancies', 1);
        $report->assertJsonPath('units.0.unit', 'boxes')->assertJsonPath('units.0.offered', 12)
            ->assertJsonPath('units.1.unit', 'crates')->assertJsonPath('units.1.offered', 40)
            ->assertJsonPath('units.1.collected', 40)->assertJsonPath('units.1.received', 38)->assertJsonPath('units.1.unresolved', 2)
            ->assertJsonPath('units.2.unit', 'kg')->assertJsonPath('units.2.collected', 75);
        $report->assertJsonPath('trend.crates.0.date', '2026-12-07')->assertJsonPath('trend.crates.0.received', 38)
            ->assertJsonPath('sites.0.site', 'Pilot site')->assertJsonPath('sites.0.unit', 'crates')
            ->assertJsonPath('sites.0.receipts', 2)->assertJsonPath('sites.0.unresolved', 2)
            ->assertJsonPath('sites.1.unit', 'kg')->assertJsonPath('sites.1.pending', 1);

        $csv = $this->get('/api/donations/export?from=2026-12-10&to=2026-12-13')->assertOk()->streamedContent();
        $this->assertStringContainsString('Rescheduled crates', $csv);
        $this->assertStringContainsString('Canceled crates', $csv);
        $this->assertStringNotContainsString('Outside range', $csv);
        $this->assertStringNotContainsString('Outside workspace', $csv);

        $this->getJson('/api/donations/report')->assertOk()
            ->assertJsonPath('period.from', '2026-11-14')->assertJsonPath('period.to', '2026-12-13');
        $this->getJson('/api/donations/report?from=2026-08-01&to=2026-12-13')->assertOk()
            ->assertJsonPath('period.interval', 'month')->assertJsonPath('trend.crates.0.date', '2026-12-01');
        $this->getJson('/api/donations/report?from=2026-12-13')->assertUnprocessable()->assertJsonValidationErrors('to');
        $this->getJson('/api/donations/report?from=2026-12-15&to=2026-12-13')->assertUnprocessable()->assertJsonValidationErrors('to');
        $this->getJson('/api/donations/report?from=2026-11-01&to=2026-11-02')->assertOk()
            ->assertJsonPath('counts.donations', 0)->assertJsonCount(0, 'units')->assertJsonCount(0, 'sites');
        $this->travelBack();
    }

    public function test_reports_distinguish_open_overdue_deliveries_and_late_receipts(): void
    {
        $clock = Carbon::parse('2026-12-15 12:00:00', 'UTC');
        $this->travelTo($clock);
        config(['relay.receipt_window_hours' => 2]);
        $network = DB::table('networks')->insertGetId(['name' => 'Receipt network']);
        $office = $this->organization($network, 'Coordination', 'coordinator');
        $coordinator = User::factory()->create(['organization_id' => $office->id]);
        $donor = $this->organization($network, 'Market', 'donor');
        $receiver = $this->organization($network, 'Warehouse', 'receiver');
        $donation = $this->donation($donor, ['product' => 'Vegetables', 'collected_quantity' => 20]);
        $dispatched = ['quantity' => 4, 'dispatched_at' => $clock->copy()->subHours(2), 'dispatch_required' => true];
        $this->delivery($donation, $receiver, ['receipt_due_at' => $clock] + $dispatched);
        $this->delivery($donation, $receiver, ['receipt_due_at' => $clock->copy()->subHour(),
            'received_at' => $clock, 'received_quantity' => 4] + $dispatched);
        $this->delivery($donation, $receiver, ['received_at' => $clock, 'received_quantity' => 4] + $dispatched);
        $this->delivery($donation, $receiver, ['receipt_due_at' => $clock->copy()->subHour(), 'cancelled_at' => $clock] + $dispatched);
        $this->delivery($donation, $receiver, ['quantity' => 4]);

        $this->actingAs($coordinator)->getJson('/api/donations/report?from=2026-12-12&to=2026-12-12')->assertOk()
            ->assertJsonPath('counts.overdue_receipts', 1)->assertJsonPath('counts.late_receipts', 1)
            ->assertJsonPath('sites.0.overdue_receipts', 1)->assertJsonPath('sites.0.late_receipts', 1)
            ->assertJsonPath('sites.0.receipts', 2);
    }

    private function organization(int $network, string $name, string $kind): Organization
    {
        return Organization::create(['network_id' => $network, 'name' => $name, 'kind' => $kind]);
    }

    private function donation(Organization $donor, array $fields): Donation
    {
        return Donation::create($fields + [
            'network_id' => $donor->network_id, 'donor_id' => $donor->id,
            'request_id' => Str::uuid()->toString(), 'unit' => 'crates', 'offered_quantity' => 20,
            'pickup_address' => 'Fictional pickup point', 'pickup_date' => '2026-12-12',
        ]);
    }

    private function delivery(Donation $donation, Organization $receiver, array $fields): void
    {
        $donation->allocations()->create($fields + ['receiver_id' => $receiver->id, 'request_id' => Str::uuid()->toString()]);
    }
}
