<?php

namespace App\Http\Controllers;

use App\Models\Allocation;
use App\Models\Donation;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $organization = $this->organization($request, ['coordinator']);
        $dates = $this->dates($request, true);
        $clock = now(config('relay.pickup_timezone'));
        $today = $clock->copy()->startOfDay();
        $from = $dates['from'] ?? $today->copy()->subDays(29)->toDateString();
        $to = $dates['to'] ?? $today->toDateString();
        $byWeek = Carbon::parse($from)->diffInDays(Carbon::parse($to)) < 90;

        $counts = [
            'donations' => 0, 'closed' => 0, 'cancelled' => 0, 'awaiting_pickup' => 0,
            'awaiting_dispatch' => 0, 'awaiting_receipt' => 0, 'open_discrepancies' => 0,
        ];
        $units = [];
        $buckets = [];
        $sites = [];

        $this->donations($organization, ['from' => $from, 'to' => $to])->with('allocations.receiver:id,name')
            ->chunkById(200, function (Collection $donations) use (&$counts, &$units, &$buckets, &$sites, $byWeek, $clock) {
                foreach ($donations as $donation) {
                    $counts['donations']++;
                    if ($donation->cancelled_at !== null) {
                        $counts['cancelled']++;

                        continue;
                    }

                    $totals = $donation->totals();
                    $counts['closed'] += (int) ($totals['status'] === 'closed');
                    $counts['awaiting_pickup'] += (int) ($donation->collected_quantity === null);
                    $counts['awaiting_dispatch'] += $totals['awaiting_dispatch'];
                    $counts['awaiting_receipt'] += $totals['pending'];
                    $counts['open_discrepancies'] += (int) ($totals['shortage'] > 0);

                    $unit = $donation->unit;
                    $collected = $donation->collected_quantity ?? 0;
                    $units[$unit] ??= [
                        'unit' => $unit, 'offered' => 0, 'collected' => 0, 'received' => 0,
                        'unresolved' => 0, 'unallocated_accounted' => 0,
                    ];
                    $units[$unit]['offered'] += $donation->offered_quantity;
                    $units[$unit]['collected'] += $collected;
                    $units[$unit]['received'] += $totals['received'];
                    $units[$unit]['unresolved'] += $totals['shortage'];
                    $units[$unit]['unallocated_accounted'] += $donation->unallocated_accounted;

                    $pickup = Carbon::parse($donation->pickupPlan()['date']);
                    $bucket = ($byWeek ? $pickup->startOfWeek(Carbon::MONDAY) : $pickup->startOfMonth())->toDateString();
                    $buckets[$unit][$bucket] ??= ['date' => $bucket, 'collected' => 0, 'received' => 0];
                    $buckets[$unit][$bucket]['collected'] += $collected;
                    $buckets[$unit][$bucket]['received'] += $totals['received'];

                    foreach ($donation->allocations->whereNull('cancelled_at') as $allocation) {
                        $this->addDelivery($sites, $allocation, $unit, $clock);
                    }
                }
            });

        ksort($units);
        foreach ($buckets as &$periods) {
            ksort($periods);
            $periods = array_values($periods);
        }
        unset($periods);
        usort($sites, fn ($a, $b) => strnatcasecmp($a['site'], $b['site']) ?: strcmp($a['unit'], $b['unit']));
        $counts['overdue_receipts'] = array_sum(array_column($sites, 'overdue_receipts'));
        $counts['late_receipts'] = array_sum(array_column($sites, 'late_receipts'));

        return response()->json([
            'period' => ['from' => $from, 'to' => $to, 'interval' => $byWeek ? 'week' : 'month'],
            'counts' => $counts,
            'units' => array_values($units),
            'trend' => $buckets,
            'sites' => $sites,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function export(Request $request): StreamedResponse
    {
        $organization = $this->organization($request, ['coordinator']);
        $query = $this->donations($organization, $this->dates($request))->with(['donor', 'allocations']);

        return response()->streamDownload(function () use ($query) {
            $output = fopen('php://output', 'w');
            fputcsv($output, [
                'Donation ID', 'Product', 'Donor', 'Pickup date', 'Unit', 'Offered', 'Collected',
                'Allocated', 'Received', 'Pending receipts', 'Unresolved quantity', 'Status', 'Awaiting dispatch',
                'Unallocated quantity accounted for',
            ], escape: '');
            $query->chunkById(200, function (Collection $donations) use ($output) {
                foreach ($donations as $donation) {
                    $totals = $donation->totals();
                    fputcsv($output, [
                        $donation->id, $this->csvText($donation->product), $this->csvText($donation->donor->name), $donation->pickupPlan()['date'],
                        $donation->unit, $donation->offered_quantity, $donation->collected_quantity,
                        $totals['assigned'], $totals['received'], $totals['pending'], $totals['shortage'], $totals['status'],
                        $totals['awaiting_dispatch'], $donation->unallocated_accounted,
                    ], escape: '');
                }
            });
            fclose($output);
        }, 'food-relay-donations.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    private function dates(Request $request, bool $paired = false): array
    {
        return $request->validate([
            'from' => ['nullable', ...($paired ? ['required_with:to'] : []), 'date_format:Y-m-d'],
            'to' => ['nullable', ...($paired ? ['required_with:from'] : []), 'date_format:Y-m-d',
                ...($request->filled('from') ? ['after_or_equal:from'] : [])],
        ]);
    }

    private function donations(Organization $organization, array $dates): Builder
    {
        return Donation::visibleTo($organization)
            ->when($dates['from'] ?? null, fn ($query, $date) => $query->whereRaw('coalesce(scheduled_pickup_date, pickup_date) >= ?', [$date]))
            ->when($dates['to'] ?? null, fn ($query, $date) => $query->whereRaw('coalesce(scheduled_pickup_date, pickup_date) <= ?', [$date]));
    }

    private function addDelivery(array &$sites, Allocation $allocation, string $unit, Carbon $clock): void
    {
        $key = $allocation->receiver_id.':'.$unit;
        $sites[$key] ??= [
            'id' => $allocation->receiver_id, 'site' => $allocation->receiver->name, 'unit' => $unit,
            'received' => 0, 'receipts' => 0, 'pending' => 0, 'unresolved' => 0,
            'overdue_receipts' => 0, 'late_receipts' => 0,
        ];
        $sites[$key]['received'] += $allocation->received_quantity ?? 0;
        $sites[$key]['receipts'] += (int) ($allocation->received_quantity !== null);
        $sites[$key]['pending'] += (int) ($allocation->received_quantity === null && ! $allocation->awaitingDispatch());
        $sites[$key]['unresolved'] += $allocation->unresolvedQuantity();
        $schedule = $allocation->receiptSchedule($clock);
        $sites[$key]['overdue_receipts'] += (int) $schedule['receipt_overdue'];
        $deadline = $schedule['receipt_due_at'];
        $sites[$key]['late_receipts'] += (int) ($deadline !== null && $allocation->received_at?->gt($deadline));
    }

    private function csvText(string $value): string
    {
        return preg_match('/^[\s\p{C}]*[=+\-@]/u', $value) ? "'".$value : $value;
    }
}
