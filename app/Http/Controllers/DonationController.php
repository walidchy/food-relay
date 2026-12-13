<?php

namespace App\Http\Controllers;

use App\Models\Allocation;
use App\Models\Donation;
use App\Models\Organization;
use Illuminate\Support\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DonationController extends Controller
{
    public function workspace(Request $request): JsonResponse
    {
        $organization = $this->organization($request);
        $donations = Donation::visibleTo($organization)
            ->with(['donor', 'allocations.receiver'])
            ->latest('id')->get();

        $partners = $organization->kind === 'coordinator'
            ? Organization::where('network_id', $organization->network_id)
                ->whereIn('kind', ['donor', 'receiver'])->orderBy('name')->get(['id', 'name', 'kind'])
            : [];

        return response()->json([
            'user' => ['name' => $request->user()->name, 'role' => $organization->kind, 'organization' => $organization->name],
            'network' => DB::table('networks')->where('id', $organization->network_id)->value('name'),
            'partners' => $partners,
            'donations' => $donations->map(fn (Donation $donation) => $this->present($donation, $organization)),
            'dispatches' => $organization->kind === 'coordinator' ? $this->dispatchQueue($donations) : [],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $organization = $this->organization($request);
        $donation = Donation::visibleTo($organization)->with(['donor', 'allocations.receiver'])->findOrFail($id);
        $events = [];
        if ($organization->kind === 'coordinator') {
            $events = DB::table('donation_events as events')
                ->join('users', 'users.id', '=', 'events.user_id')
                ->where('events.donation_id', $id)->orderByDesc('events.id')
                ->get(['events.id', 'events.action', 'events.details', 'events.created_at', 'users.name'])
                ->map(fn ($event) => [
                    'id' => $event->id,
                    'action' => $event->action,
                    'name' => $event->name,
                    'quantity' => json_decode($event->details, true)['quantity'] ?? null,
                    'created_at' => Carbon::parse($event->created_at)->toIso8601String(),
                ]);
        }

        return response()->json($this->present($donation, $organization, true) + ['events' => $events])
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request): JsonResponse
    {
        $organization = $this->organization($request, ['donor', 'coordinator']);
        $fields = $request->validate([
            'request_id' => ['required', 'uuid'],
            'product' => ['required', 'string', 'max:120'],
            'unit' => ['required', Rule::in(['crates', 'kg', 'boxes', 'items'])],
            'offered_quantity' => ['required', 'integer', 'between:1,1000000'],
            'pickup_date' => ['required', 'date_format:Y-m-d'],
            'pickup_address' => ['required', 'string', 'max:255'],
            'donor_id' => [Rule::requiredIf($organization->kind === 'coordinator'), 'nullable', 'integer',
                Rule::exists('organizations', 'id')->where('kind', 'donor')->where('network_id', $organization->network_id)],
        ]);

        $donation = DB::transaction(function () use ($request, $fields, $organization) {
            $donorId = $organization->kind === 'donor' ? $organization->id : $fields['donor_id'];
            Organization::whereKey($donorId)->lockForUpdate()->firstOrFail();
            $donation = Donation::firstOrCreate([
                'donor_id' => $donorId,
                'request_id' => $fields['request_id'],
            ], [
                'network_id' => $organization->network_id,
                'product' => $fields['product'],
                'unit' => $fields['unit'],
                'offered_quantity' => $fields['offered_quantity'],
                'pickup_date' => $fields['pickup_date'],
                'pickup_address' => $fields['pickup_address'],
            ]);
            if ($donation->wasRecentlyCreated) {
                $this->record($request, $donation, 'announced', ['quantity' => $donation->offered_quantity]);
            } elseif (
                $donation->product !== $fields['product']
                || $donation->unit !== $fields['unit']
                || $donation->offered_quantity !== (int) $fields['offered_quantity']
                || $donation->pickup_date !== $fields['pickup_date']
                || $donation->pickup_address !== $fields['pickup_address']
            ) {
                abort(409, __('relay.donation_conflict'));
            }

            return $donation;
        }, 3);

        return response()->json(['id' => $donation->id], $donation->wasRecentlyCreated ? 201 : 200);
    }

    public function collect(Request $request, int $id): JsonResponse
    {
        $organization = $this->organization($request, ['coordinator']);
        $quantity = (int) $request->validate(['quantity' => ['required', 'integer', 'between:1,1000000']])['quantity'];

        DB::transaction(function () use ($request, $id, $organization, $quantity) {
            $donation = $this->lockDonation($organization, $id);
            if ($donation->collected_quantity !== null) {
                abort_unless($donation->collected_quantity === $quantity, 409, __('relay.already_collected'));

                return;
            }
            $donation->update(['collected_quantity' => $quantity, 'collected_at' => now()]);
            $this->record($request, $donation, 'collected', ['quantity' => $quantity]);
        }, 3);

        return response()->json(['id' => $id]);
    }

    public function allocate(Request $request, int $id): JsonResponse
    {
        $organization = $this->organization($request, ['coordinator']);
        $fields = $request->validate([
            'receiver_id' => ['required', 'integer',
                Rule::exists('organizations', 'id')->where('kind', 'receiver')->where('network_id', $organization->network_id)],
            'quantity' => ['required', 'integer', 'between:1,1000000'],
            'request_id' => ['required', 'uuid'],
        ]);

        $allocation = DB::transaction(function () use ($request, $id, $organization, $fields) {
            $donation = $this->lockDonation($organization, $id);
            $existing = $donation->allocations()->where('request_id', $fields['request_id'])->first();
            if ($existing) {
                abort_unless(
                    $existing->receiver_id === (int) $fields['receiver_id'] && $existing->quantity === (int) $fields['quantity'],
                    409,
                    __('relay.allocation_conflict'),
                );

                return $existing;
            }

            abort_if($donation->collected_quantity === null, 409, __('relay.confirm_first'));
            $available = $donation->collected_quantity - $donation->allocations()->active()->sum('quantity');
            if ($fields['quantity'] > $available) {
                throw ValidationException::withMessages(['quantity' => __('relay.available', [
                    'quantity' => $available,
                    'unit' => trans_choice('relay.units.'.$donation->unit, $available),
                ])]);
            }

            $allocation = $donation->allocations()->create($fields + ['dispatch_required' => true]);
            $this->record($request, $donation, 'allocated', $fields, $allocation);

            return $allocation;
        }, 3);

        return response()->json(['id' => $allocation->id], $allocation->wasRecentlyCreated ? 201 : 200);
    }

    public function dispatch(Request $request, int $id, int $allocationId): JsonResponse
    {
        $organization = $this->organization($request, ['coordinator']);
        $note = $request->validate(['note' => ['nullable', 'string', 'max:500']])['note'] ?? null;

        DB::transaction(function () use ($request, $organization, $id, $allocationId, $note) {
            $donation = $this->lockDonation($organization, $id);
            $allocation = $donation->allocations()->findOrFail($allocationId);
            if ($allocation->dispatched_at !== null) {
                abort_unless($allocation->dispatch_note === $note, 409, __('relay.already_dispatched'));

                return;
            }
            abort_unless($allocation->awaitingDispatch(), 409, __('relay.dispatch_unavailable'));

            $allocation->update(['dispatched_at' => now(), 'dispatch_note' => $note]);
            $this->record($request, $donation, 'dispatched', ['quantity' => $allocation->quantity, 'note' => $note], $allocation);
        }, 3);

        return response()->json(['id' => $allocationId]);
    }

    public function cancelAllocation(Request $request, int $id, int $allocationId): JsonResponse
    {
        $organization = $this->organization($request, ['coordinator']);
        $note = $request->validate(['note' => ['required', 'string', 'max:500']])['note'];

        DB::transaction(function () use ($request, $organization, $id, $allocationId, $note) {
            $donation = $this->lockDonation($organization, $id);
            $allocation = $donation->allocations()->findOrFail($allocationId);
            if ($allocation->cancelled_at !== null) {
                abort_unless($allocation->cancellation_note === $note, 409, __('relay.already_cancelled'));

                return;
            }
            abort_unless($allocation->awaitingDispatch(), 409, __('relay.cancel_unavailable'));

            $allocation->update(['cancelled_at' => now(), 'cancellation_note' => $note]);
            $this->record($request, $donation, 'cancelled', ['quantity' => $allocation->quantity, 'note' => $note], $allocation);
        }, 3);

        return response()->json(['id' => $allocationId]);
    }

    public function receive(Request $request, int $id, int $allocationId): JsonResponse
    {
        $organization = $this->organization($request, ['receiver', 'coordinator']);
        $data = $request->validate([
            'quantity' => ['required', 'integer', 'between:0,1000000'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $quantity = (int) $data['quantity'];
        $note = $data['note'] ?? null;

        DB::transaction(function () use ($request, $id, $allocationId, $organization, $quantity, $note) {
            $donation = $this->lockDonation($organization, $id);
            $allocation = $donation->allocations()->active()
                ->when($organization->kind === 'receiver', fn ($query) => $query->where('receiver_id', $organization->id))
                ->findOrFail($allocationId);
            if ($allocation->received_quantity !== null) {
                abort_unless($allocation->received_quantity === $quantity && $allocation->receipt_note === $note, 409, __('relay.already_received'));

                return;
            }
            abort_if($allocation->awaitingDispatch(), 409, __('relay.dispatch_first'));

            if ($quantity > $allocation->quantity) {
                throw ValidationException::withMessages(['quantity' => __('relay.received_max', [
                    'quantity' => $allocation->quantity,
                    'unit' => trans_choice('relay.units.'.$donation->unit, $allocation->quantity),
                ])]);
            }

            $allocation->update(['received_quantity' => $quantity, 'receipt_note' => $note, 'received_at' => now()]);
            $this->record($request, $donation, 'received', ['quantity' => $quantity, 'note' => $note], $allocation);
        }, 3);

        return response()->json(['id' => $allocationId]);
    }

    public function resolve(Request $request, int $id, int $allocationId): JsonResponse
    {
        $organization = $this->organization($request, ['coordinator']);
        $data = $request->validate([
            'resolution' => ['required', Rule::in(['returned', 'damaged', 'other'])],
            'note' => ['required', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($request, $id, $allocationId, $organization, $data) {
            $donation = $this->lockDonation($organization, $id);
            $allocation = $donation->allocations()->active()->findOrFail($allocationId);
            if ($allocation->resolved_at !== null) {
                abort_unless(
                    $allocation->resolution === $data['resolution'] && $allocation->resolution_note === $data['note'],
                    409,
                    __('relay.already_resolved'),
                );

                return;
            }
            abort_if(
                $allocation->received_quantity === null || $allocation->received_quantity === $allocation->quantity,
                409,
                __('relay.no_shortage'),
            );

            $allocation->update(['resolution' => $data['resolution'], 'resolution_note' => $data['note'], 'resolved_at' => now()]);
            $this->record($request, $donation, 'resolved', $data + [
                'quantity' => $allocation->quantity - $allocation->received_quantity,
            ], $allocation);
        }, 3);

        return response()->json(['id' => $allocationId]);
    }

    public function export(Request $request): StreamedResponse
    {
        $organization = $this->organization($request, ['coordinator']);
        $dates = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('from') ? ['after_or_equal:from'] : [])],
        ]);
        $query = Donation::visibleTo($organization)->with(['donor', 'allocations'])
            ->when($dates['from'] ?? null, fn ($query, $date) => $query->where('pickup_date', '>=', $date))
            ->when($dates['to'] ?? null, fn ($query, $date) => $query->where('pickup_date', '<=', $date));

        return response()->streamDownload(function () use ($query) {
            $output = fopen('php://output', 'w');
            fputcsv($output, [
                'Donation ID', 'Product', 'Donor', 'Pickup date', 'Unit', 'Offered', 'Collected',
                'Allocated', 'Received', 'Pending receipts', 'Unresolved quantity', 'Status', 'Awaiting dispatch',
            ], escape: '');
            $query->chunkById(200, function (Collection $donations) use ($output) {
                foreach ($donations as $donation) {
                    $totals = $donation->totals();
                    fputcsv($output, [
                        $donation->id, $this->csvText($donation->product), $this->csvText($donation->donor->name), $donation->pickup_date,
                        $donation->unit, $donation->offered_quantity, $donation->collected_quantity,
                        $totals['assigned'], $totals['received'], $totals['pending'], $totals['shortage'], $totals['status'],
                        $totals['awaiting_dispatch'],
                    ], escape: '');
                }
            });
            fclose($output);
        }, 'food-relay-donations.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    private function organization(Request $request, array $roles = []): Organization
    {
        $organization = $request->user()->organization;
        abort_unless($organization && ($roles === [] || in_array($organization->kind, $roles, true)), 403);

        return $organization;
    }

    private function lockDonation(Organization $organization, int $id): Donation
    {
        return Donation::visibleTo($organization)->lockForUpdate()->findOrFail($id);
    }

    private function present(Donation $donation, Organization $organization, bool $detail = false): array
    {
        $receiver = $organization->kind === 'receiver';
        $totals = $donation->totals($receiver ? $organization->id : null);
        $result = $donation->only(['id', 'product', 'unit', 'pickup_date', 'offered_quantity', 'collected_quantity']);
        $result['donor'] = $donation->donor->name;

        if ($receiver) {
            $allocations = $donation->allocations->where('receiver_id', $organization->id)->whereNull('cancelled_at');
            unset($result['offered_quantity'], $result['collected_quantity'], $totals['unassigned']);
        } else {
            $allocations = $donation->allocations;
            if ($detail) {
                $result['pickup_address'] = $donation->pickup_address;
            }
        }

        if ($detail && $organization->kind !== 'donor') {
            $result['allocations'] = $allocations->values()->map(fn (Allocation $item) => $item->only([
                'id', 'receiver_id', 'quantity', 'received_quantity', 'receipt_note', 'received_at',
                'resolution', 'resolution_note', 'resolved_at', 'dispatched_at', 'dispatch_note',
                'cancelled_at', 'cancellation_note',
            ]) + ['receiver' => $item->receiver->name, 'awaiting_dispatch' => $item->awaitingDispatch()]);
        }

        return $result + $totals;
    }

    private function dispatchQueue(Collection $donations): array
    {
        return $donations->flatMap(fn (Donation $donation) => $donation->allocations
            ->whereNull('received_quantity')->whereNull('cancelled_at')
            ->map(fn (Allocation $item) => [
                'id' => $item->id,
                'donation_id' => $donation->id,
                'product' => $donation->product,
                'receiver' => $item->receiver->name,
                'quantity' => $item->quantity,
                'unit' => $donation->unit,
                'awaiting_dispatch' => $item->awaitingDispatch(),
                'dispatched_at' => $item->dispatched_at,
            ]))->values()->all();
    }

    private function record(Request $request, Donation $donation, string $action, array $details, ?Allocation $allocation = null): void
    {
        DB::table('donation_events')->insert([
            'donation_id' => $donation->id,
            'user_id' => $request->user()->id,
            'allocation_id' => $allocation?->id,
            'action' => $action,
            'details' => json_encode($details, JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
    }

    private function csvText(string $value): string
    {
        return preg_match('/^[\s\p{C}]*[=+\-@]/u', $value) ? "'".$value : $value;
    }
}
