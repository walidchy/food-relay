<?php

namespace Database\Seeders;

use App\Models\Donation;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->isLocal() || ! config('relay.demo')) {
            throw new RuntimeException('Demo seeding requires APP_ENV=local and FOOD_RELAY_DEMO=true.');
        }
        $password = config('relay.demo_password');
        if (! is_string($password) || strlen($password) < 12 || strlen($password) > 72) {
            throw new RuntimeException('Set FOOD_RELAY_DEMO_PASSWORD to a password between 12 and 72 bytes.');
        }

        DB::transaction(function () use ($password) {
            if (DB::table('networks')->where('name', 'Casablanca Demo Network')->exists()) {
                return;
            }

            $network = DB::table('networks')->insertGetId(['name' => 'Casablanca Demo Network']);
            $createOrg = fn ($name, $kind) => Organization::create(['network_id' => $network, 'name' => $name, 'kind' => $kind]);
            $coordinator = $createOrg('Food Relay Coordination', 'coordinator');
            $donor = $createOrg('Marché Atlas', 'donor');
            $secondDonor = $createOrg('Boulangerie du Parc', 'donor');
            $firstSite = $createOrg('Maison Solidaire', 'receiver');
            $secondSite = $createOrg('Centre Al Amal', 'receiver');
            $createUser = fn ($name, $email, $organization) => User::create([
                'name' => $name, 'email' => $email, 'password' => $password, 'organization_id' => $organization->id,
            ]);
            $owner = $createUser('Samira Amrani', 'coordinator@example.test', $coordinator);
            $seller = $createUser('Youssef Amrani', 'donor@example.test', $donor);
            $receiverOne = $createUser('Nadia Salmi', 'receiver@example.test', $firstSite);
            $receiverTwo = $createUser('Ilyas Benomar', 'receiver-two@example.test', $secondSite);
            $createDonation = fn ($org, $product, $unit, $quantity, $days, $collected = null) => Donation::create([
                'request_id' => Str::uuid()->toString(),
                'network_id' => $network, 'donor_id' => $org->id,
                'product' => $product, 'unit' => $unit, 'offered_quantity' => $quantity,
                'pickup_date' => today(config('relay.pickup_timezone'))->addDays($days)->toDateString(),
                'pickup_address' => 'Demo pickup point, Casablanca',
                'collected_quantity' => $collected, 'collected_at' => $collected ? now()->subHour() : null,
            ]);

            $closed = $createDonation($secondDonor, 'Bagged bread', 'boxes', 12, -3, 12);
            $closed->allocations()->create([
                'request_id' => Str::uuid()->toString(), 'receiver_id' => $firstSite->id,
                'quantity' => 12, 'dispatch_required' => true, 'dispatched_at' => now()->subDays(3)->subHour(),
                'received_quantity' => 12, 'received_at' => now()->subDays(3),
            ]);
            $ready = $createDonation($donor, 'Carrots', 'kg', 30, 0, 28);
            $ready->allocations()->create([
                'request_id' => Str::uuid()->toString(), 'receiver_id' => $secondSite->id,
                'quantity' => 10, 'dispatch_required' => true,
            ]);
            $transit = $createDonation($secondDonor, 'Baguettes', 'boxes', 14, -1, 14);
            $transit->update(['collected_at' => now()->subHours(27)]);
            $overdue = $transit->allocations()->create([
                'request_id' => Str::uuid()->toString(), 'receiver_id' => $firstSite->id,
                'quantity' => 14, 'dispatch_required' => true, 'dispatched_at' => now()->subHours(26),
                'receipt_due_at' => now()->subHours(2),
            ]);
            $example = $createDonation($donor, 'Seasonal vegetables', 'crates', 40, 0, 40);
            $planned = $createDonation($donor, 'Apples', 'crates', 16, 1);
            $today = $createDonation($donor, 'Fresh oranges', 'crates', 8, 0);

            foreach ([$closed, $ready, $transit, $example, $planned, $today] as $donation) {
                $this->event($donation, $donation->donor_id === $donor->id ? $seller : $owner, 'announced', $donation->offered_quantity);
                if ($donation->collected_quantity) {
                    $this->event($donation, $owner, 'collected', $donation->collected_quantity);
                }
                foreach ($donation->allocations as $allocation) {
                    $this->event($donation, $owner, 'allocated', $allocation->quantity, $allocation->id);
                    if ($allocation->dispatched_at !== null) {
                        $this->event($donation, $owner, 'dispatched', $allocation->quantity, $allocation->id);
                    }
                    if ($allocation->received_quantity !== null) {
                        $this->event($donation, $receiverOne, 'received', $allocation->received_quantity, $allocation->id);
                    }
                }
            }

            DB::table('donation_events')->insert([
                'donation_id' => $transit->id, 'user_id' => $owner->id, 'allocation_id' => $overdue->id,
                'action' => 'receipt_followed_up', 'created_at' => now()->subHours(3),
                'details' => json_encode([
                    'request_id' => Str::uuid()->toString(), 'note' => 'The site asked us to call back after the afternoon handoff.',
                    'check_in_hours' => 2, 'receiver' => $firstSite->name, 'next_check_at' => now('UTC')->subHour()->toJSON(),
                ], JSON_THROW_ON_ERROR),
            ]);

            foreach ([[$firstSite, $receiverOne, 25, 25], [$secondSite, $receiverTwo, 15, 13]] as [$site, $receiver, $allocated, $received]) {
                $allocation = $example->allocations()->create([
                    'request_id' => Str::uuid()->toString(), 'receiver_id' => $site->id, 'quantity' => $allocated,
                    'dispatch_required' => true, 'dispatched_at' => now()->subMinutes(40),
                ]);
                $this->event($example, $owner, 'allocated', $allocated, $allocation->id);
                $this->event($example, $owner, 'dispatched', $allocated, $allocation->id);
                $allocation->update([
                    'received_quantity' => $received,
                    'received_at' => now()->subMinutes(20),
                    'receipt_note' => $received < $allocated ? 'Two crates were missing at handoff.' : null,
                ]);
                $this->event($example, $receiver, 'received', $received, $allocation->id);
            }
        });
    }

    private function event(Donation $donation, User $actor, string $action, int $quantity, ?int $allocationId = null): void
    {
        DB::table('donation_events')->insert([
            'donation_id' => $donation->id, 'user_id' => $actor->id, 'allocation_id' => $allocationId,
            'action' => $action, 'details' => json_encode(['quantity' => $quantity]), 'created_at' => now(),
        ]);
    }
}
