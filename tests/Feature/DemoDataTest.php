<?php

namespace Tests\Feature;

use App\Models\Donation;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DemoDataTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_the_demo_shows_every_stop_of_the_relay_and_is_filled_once(): void
    {
        Carbon::setTestNow('2026-12-16 10:20:00');
        $this->app['env'] = 'local';
        config(['relay.demo' => true, 'relay.demo_password' => 'demo-fixture-password']);

        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(26, Donation::count());
        $this->actingAs(User::where('email', 'coordinator@example.test')->sole());
        $workspace = $this->getJson('/api/workspace?summary=1')->assertOk()->json();
        $this->assertEqualsCanonicalizing(['overdue', 'today', 'today', 'upcoming', 'upcoming', 'upcoming'], array_column($workspace['pickups'], 'phase'));
        $this->assertCount(4, $workspace['dispatches']);
        $this->assertSame(['Baguettes'], array_values(array_column(array_filter($workspace['dispatches'], fn ($item) => $item['receipt_overdue']), 'product')));
        $this->assertSame(['Seasonal vegetables'], array_column($workspace['discrepancies'], 'product'));

        $this->getJson('/api/donations/report')->assertOk()->assertJsonPath('counts.closed', 15);
        $this->assertLessThan(40, $this->getJson('/api/notifications/unread')->json('unread_count'));
    }

    public function test_demo_records_never_reach_a_real_workspace(): void
    {
        config(['relay.demo' => true, 'relay.demo_password' => 'demo-fixture-password']);

        $this->expectExceptionMessage('Demo seeding requires APP_ENV=local');
        $this->seed(DatabaseSeeder::class);
    }
}
