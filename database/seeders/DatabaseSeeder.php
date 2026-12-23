<?php

namespace Database\Seeders;

use App\Models\Allocation;
use App\Models\Donation;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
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
            $createOrg = fn (string $name, string $kind, array $contact = []) => Organization::create(['network_id' => $network, 'name' => $name, 'kind' => $kind] + $contact);
            $coordinator = $createOrg('Food Relay Coordination', 'coordinator');
            $market = $createOrg('Marché Atlas', 'donor', [
                'address' => 'Demo market hall, gate 2, Casablanca', 'contact_name' => 'Youssef Amrani', 'contact_phone' => '+212 600 000 001',
            ]);
            $bakery = $createOrg('Boulangerie du Parc', 'donor', [
                'address' => 'Demo bakery, side door, Casablanca', 'contact_name' => 'Hind Alaoui', 'contact_phone' => '+212 600 000 002',
            ]);
            $dairy = $createOrg('Laiterie des Prés', 'donor', [
                'address' => 'Demo dairy, loading bay, Casablanca', 'contact_name' => 'Omar Tazi', 'contact_phone' => '+212 600 000 003',
            ]);
            $grocer = $createOrg('Épicerie du Coin', 'donor', [
                'address' => 'Demo grocery, back entrance, Casablanca', 'contact_name' => 'Salma Idrissi', 'contact_phone' => '+212 600 000 004',
            ]);
            $firstSite = $createOrg('Maison Solidaire', 'receiver', [
                'address' => 'Demo kitchen 1, Casablanca', 'contact_name' => 'Nadia Salmi', 'contact_phone' => '+212 600 000 011',
                'handoff_instructions' => 'Ring at the blue door. Bread goes to the first floor.',
            ]);
            $secondSite = $createOrg('Centre Al Amal', 'receiver', [
                'address' => 'Demo kitchen 2, Casablanca', 'contact_name' => 'Ilyas Benomar', 'contact_phone' => '+212 600 000 012',
                'handoff_instructions' => 'Weigh vegetables at the entrance.',
            ]);
            $thirdSite = $createOrg('Cantine des Écoles', 'receiver', [
                'address' => 'Demo kitchen 3, Casablanca', 'contact_name' => 'Karim Fassi', 'contact_phone' => '+212 600 000 013',
                'handoff_instructions' => 'Cold food first. The fridge is on the left.',
            ]);
            $createUser = fn ($name, $email, $organization) => User::create([
                'name' => $name, 'email' => $email, 'password' => $password, 'organization_id' => $organization->id,
            ]);
            $owner = $createUser('Samira Amrani', 'coordinator@example.test', $coordinator);
            $seller = $createUser('Youssef Amrani', 'donor@example.test', $market);
            $staff = [
                $firstSite->id => $createUser('Nadia Salmi', 'receiver@example.test', $firstSite),
                $secondSite->id => $createUser('Ilyas Benomar', 'receiver-two@example.test', $secondSite),
                $thirdSite->id => $createUser('Karim Fassi', 'receiver-three@example.test', $thirdSite),
            ];
            $today = today(config('relay.pickup_timezone'));

            $announce = function (Organization $donor, string $product, string $unit, int $quantity, int $days, array $more = []) use ($network, $owner, $seller, $market, $today) {
                $donation = Donation::create([
                    'request_id' => Str::uuid()->toString(), 'network_id' => $network, 'donor_id' => $donor->id,
                    'product' => $product, 'unit' => $unit, 'offered_quantity' => $quantity,
                    'pickup_date' => $today->copy()->addDays($days)->toDateString(), 'pickup_address' => $donor->address,
                ] + $more);
                $this->event($donation, $donor->is($market) ? $seller : $owner, 'announced', $quantity, at: min(now(), $today->copy()->addDays($days - 1)->setTime(9, 20)));

                return $donation;
            };
            $collect = function (Donation $donation, int $quantity, Carbon $at) use ($owner) {
                $donation->update(['collected_quantity' => $quantity, 'collected_at' => $at]);
                $this->event($donation, $owner, 'collected', $quantity, at: $at);
            };
            $allocate = function (Donation $donation, Organization $site, int $quantity, Carbon $at) use ($owner) {
                $allocation = $donation->allocations()->create([
                    'request_id' => Str::uuid()->toString(), 'receiver_id' => $site->id, 'quantity' => $quantity, 'dispatch_required' => true,
                ]);
                $this->event($donation, $owner, 'allocated', $quantity, $allocation->id, $at);

                return $allocation;
            };
            $dispatch = function (Donation $donation, Allocation $allocation, Carbon $at, int $hours = 24) use ($owner) {
                $allocation->update(['dispatched_at' => $at, 'receipt_due_at' => $at->copy()->addHours($hours)]);
                $this->event($donation, $owner, 'dispatched', $allocation->quantity, $allocation->id, $at);
            };
            $receive = function (Donation $donation, Allocation $allocation, int $quantity, Carbon $at, ?string $note = null) use ($staff) {
                $allocation->update(['received_quantity' => $quantity, 'received_at' => $at, 'receipt_note' => $note]);
                $this->event($donation, $staff[$allocation->receiver_id], 'received', $quantity, $allocation->id, $at);
            };

            // Four weeks of finished deliveries, so the reports have something to say.
            foreach ([
                [-27, $bakery, 'Bagged bread', 'boxes', 18, 18, [[$firstSite, 10], [$secondSite, 8]]],
                [-26, $market, 'Tomatoes', 'crates', 24, 24, [[$thirdSite, 24]]],
                [-24, $dairy, 'Milk', 'crates', 20, 20, [[$thirdSite, 12], [$firstSite, 8]]],
                [-22, $market, 'Potatoes', 'crates', 30, 28, [[$secondSite, 28]]],
                [-20, $grocer, 'Rice and lentils', 'boxes', 22, 22, [[$firstSite, 12], [$thirdSite, 10]]],
                [-19, $bakery, 'Baguettes', 'boxes', 16, 16, [[$thirdSite, 16]]],
                [-17, $market, 'Bananas', 'crates', 18, 18, [[$secondSite, 10], [$thirdSite, 8]]],
                [-15, $dairy, 'Yoghurt', 'crates', 14, 14, [[$firstSite, 14]]],
                [-13, $market, 'Mixed salad', 'crates', 26, 25, [[$secondSite, 15], [$firstSite, 10]]],
                [-12, $grocer, 'Eggs', 'boxes', 12, 12, [[$thirdSite, 12]]],
                [-10, $bakery, 'Pastries', 'boxes', 15, 15, [[$firstSite, 8], [$secondSite, 7]]],
                [-8, $market, 'Oranges', 'crates', 36, 36, [[$thirdSite, 20], [$secondSite, 16]]],
                [-6, $dairy, 'Cheese', 'boxes', 9, 9, [[$thirdSite, 9]]],
                [-5, $market, 'Courgettes', 'crates', 22, 22, [[$firstSite, 22]]],
                [-3, $bakery, 'Bagged bread', 'boxes', 12, 12, [[$firstSite, 12]]],
            ] as [$days, $donor, $product, $unit, $offered, $collected, $sites]) {
                $morning = $today->copy()->addDays($days)->setTime(9, 40);
                $donation = $announce($donor, $product, $unit, $offered, $days);
                $collect($donation, $collected, $morning);
                foreach ($sites as $index => [$site, $quantity]) {
                    $delivery = $allocate($donation, $site, $quantity, $morning->copy()->addMinutes(25 + $index));
                    $dispatch($donation, $delivery, $morning->copy()->addMinutes(50 + $index * 5));
                    $receive($donation, $delivery, $quantity, $morning->copy()->addMinutes(110 + $index * 35));
                }
            }
            $finished = DB::table('donation_events')->max('id');

            // Open work. The guide in docs/workspace.md follows these records.
            $ready = $announce($market, 'Carrots', 'kg', 30, 0);
            $collect($ready, 28, now()->subHour());
            $allocate($ready, $secondSite, 10, now()->subMinutes(45));

            $transit = $announce($bakery, 'Baguettes', 'boxes', 14, -1);
            $collect($transit, 14, now()->subHours(27));
            $overdue = $allocate($transit, $firstSite, 14, now()->subHours(27));
            $dispatch($transit, $overdue, now()->subHours(26));

            $example = $announce($market, 'Seasonal vegetables', 'crates', 40, 0);
            $collect($example, 40, now()->subMinutes(100));
            foreach ([[$firstSite, 25, 25, null], [$secondSite, 15, 13, 'Two crates were missing at handoff.']] as [$site, $quantity, $received, $note]) {
                $delivery = $allocate($example, $site, $quantity, now()->subMinutes(80));
                $dispatch($example, $delivery, now()->subMinutes(70));
                $receive($example, $delivery, $received, now()->subMinutes(20), $note);
            }

            $milk = $announce($dairy, 'Milk', 'crates', 16, 0);
            $collect($milk, 16, now()->subMinutes(95));
            $dispatch($milk, $allocate($milk, $thirdSite, 16, now()->subMinutes(75)), now()->subMinutes(55), 3);

            $rice = $announce($grocer, 'Rice', 'boxes', 10, 0);
            $collect($rice, 10, now()->subMinutes(50));
            $allocate($rice, $firstSite, 10, now()->subMinutes(30));

            $announce($bakery, 'Pastries', 'boxes', 9, -1);
            $schedule = fn (int $days, string $from, string $to) => [
                'scheduled_pickup_date' => $today->copy()->addDays($days)->toDateString(),
                'pickup_window_start' => $from, 'pickup_window_end' => $to, 'pickup_schedule_version' => 1,
            ];
            $announce($market, 'Apples', 'crates', 16, 1);
            $announce($market, 'Potatoes', 'crates', 24, 1, $schedule(1, '09:00', '10:30'));
            $announce($dairy, 'Yoghurt', 'crates', 12, 2, ['best_before_date' => $today->copy()->addDays(9)->toDateString()]);
            // The two pickups of today are still ahead, unless the demo is filled just before midnight.
            $hour = min(now(config('relay.pickup_timezone'))->hour + 1, 22);
            $announce($grocer, 'Eggs', 'boxes', 10, 0, $schedule(0, sprintf('%02d:15', $hour), sprintf('%02d:45', $hour)));
            $announce($market, 'Fresh oranges', 'crates', 8, 0, $schedule(0, sprintf('%02d:00', $hour + 1), sprintf('%02d:45', $hour + 1)));

            DB::table('donation_events')->insert([
                'donation_id' => $transit->id, 'user_id' => $owner->id, 'allocation_id' => $overdue->id,
                'action' => 'receipt_followed_up', 'created_at' => now()->subHours(3),
                'details' => json_encode([
                    'request_id' => Str::uuid()->toString(), 'note' => 'The site asked us to call back after the afternoon handoff.',
                    'check_in_hours' => 2, 'receiver' => $firstSite->name, 'next_check_at' => now('UTC')->subHour()->toJSON(),
                ], JSON_THROW_ON_ERROR),
            ]);

            // Nobody has old news waiting in the inbox.
            foreach (User::pluck('id') as $user) {
                DB::table('notification_reads')->insert(DB::table('donation_events')->where('id', '<=', $finished)->pluck('id')
                    ->map(fn ($event) => ['user_id' => $user, 'event_id' => $event, 'read_at' => now()])->all());
            }
        });
    }

    private function event(Donation $donation, User $actor, string $action, int $quantity, ?int $allocationId = null, ?Carbon $at = null): void
    {
        DB::table('donation_events')->insert([
            'donation_id' => $donation->id, 'user_id' => $actor->id, 'allocation_id' => $allocationId,
            'action' => $action, 'details' => json_encode(['quantity' => $quantity]), 'created_at' => $at ?? now(),
        ]);
    }
}
