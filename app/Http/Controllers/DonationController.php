<?php

namespace App\Http\Controllers;

use App\Models\Allocation;
use App\Models\DiscrepancyResolution;
use App\Models\Donation;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DonationController extends Controller
{
    private const DONATION_RULES = [
        'product' => ['required', 'string', 'max:120'],
        'unit' => ['required', 'in:crates,kg,boxes,items'],
        'offered_quantity' => ['required', 'integer', 'between:1,1000000'],
        'pickup_date' => ['required', 'date_format:Y-m-d'],
        'best_before_date' => ['nullable', 'date_format:Y-m-d'],
        'pickup_address' => ['required', 'string', 'max:255'],
    ];

    public function workspace(Request $request): JsonResponse
    {
        $organization = $this->organization($request);
        $coordinator = $organization->kind === 'coordinator';
        $compact = $request->boolean('summary');
        $visible = Donation::visibleTo($organization);
        $donations = $compact && ! $coordinator ? new Collection : (clone $visible)
            ->when($compact, fn (Builder $query) => $query->withOpenWork())
            ->with(['donor', 'allocations.receiver'])->latest('id')->get();

        $partners = $coordinator
            ? Organization::where('network_id', $organization->network_id)
                ->whereIn('kind', ['donor', 'receiver'])->orderBy('name')->get(['id', 'name', 'kind'])
            : [];
        $clock = now(config('relay.pickup_timezone'));

        return response()->json([
            'user' => [
                'name' => $request->user()->name,
                'email' => $request->user()->email,
                'role' => $organization->kind,
                'organization' => $organization->name,
            ],
            'network' => DB::table('networks')->where('id', $organization->network_id)->value('name'),
            'partners' => $partners,
            'donations' => $compact ? [] : $donations->map(fn (Donation $donation) => $donation->summaryFor($organization)),
            ...($compact ? ['dashboard' => $this->dashboardTotals($visible, $organization)] : []),
            'dispatches' => $coordinator ? $this->dispatchQueue($donations, $clock) : [],
            'receipt_window_hours' => config('relay.receipt_window_hours'),
            'discrepancies' => $coordinator ? $this->discrepancyQueue($donations) : [],
            'pickup_timezone' => config('relay.pickup_timezone'),
            'pickup_today' => $clock->toDateString(),
            'pickups' => $coordinator ? $this->pickupQueue($donations, $clock) : [],
        ])->header('Cache-Control', 'private, no-store');
    }

    private function dashboardTotals(Builder $visible, Organization $organization): array
    {
        $totals = ['donations' => (clone $visible)->count()];
        if ($organization->kind === 'coordinator') {
            return $totals;
        }

        $receiver = $organization->kind === 'receiver';
        $deliveries = fn (Builder $query) => $query->when($receiver, fn (Builder $delivery) => $delivery->where('receiver_id', $organization->id));
        $dispatch = fn (Builder $query) => $deliveries($query)->awaitingDeparture();
        $unresolved = fn (Builder $query) => $deliveries($query)->withUnresolvedQuantity();
        $pending = fn (Builder $query) => $deliveries($query)->awaitingReceipt();
        $active = (clone $visible)->whereNull('cancelled_at');
        $closed = (clone $active)->whereNotNull('collected_quantity')
            ->whereDoesntHave('allocations', $dispatch)->whereDoesntHave('allocations', $pending)
            ->whereDoesntHave('allocations', $unresolved);
        if (! $receiver) {
            $closed->whereRaw('collected_quantity - unallocated_accounted <= coalesce((select sum(quantity) from allocations where donation_id = donations.id and cancelled_at is null), 0)');
        }

        return $totals + [
            'awaiting_pickup_or_dispatch' => $receiver
                ? (clone $active)->whereHas('allocations', $dispatch)->whereDoesntHave('allocations', $unresolved)->count()
                : (clone $active)->whereNull('collected_quantity')->count(),
            'awaiting_receipt' => (clone $active)->whereHas('allocations', $pending)->count(),
            'closed' => $closed->count(),
        ];
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $organization = $this->organization($request);
        $donation = Donation::visibleTo($organization)->with(['donor', 'allocations.receiver'])->findOrFail($id);
        if ($organization->kind !== 'donor') {
            $donation->loadMissing('allocations.resolutions');
        }
        $events = [];
        if ($organization->kind === 'coordinator') {
            $events = DB::table('donation_events as events')
                ->join('users', 'users.id', '=', 'events.user_id')
                ->where('events.donation_id', $id)->orderByDesc('events.id')
                ->get(['events.id', 'events.action', 'events.details', 'events.created_at', 'users.name'])
                ->map(function ($event) {
                    $details = json_decode($event->details, true);

                    return [
                        'id' => $event->id,
                        'action' => $event->action,
                        'name' => $event->name,
                        'quantity' => $details['quantity'] ?? null,
                        'previous_quantity' => $details['previous_quantity'] ?? null,
                        'outcome' => $event->action === 'unallocated_accounted' ? ($details['outcome'] ?? null) : null,
                        'reason' => in_array($event->action, ['receipt_corrected', 'collection_corrected', 'unallocated_accounted', 'receipt_followed_up'], true)
                            ? ($details['note'] ?? null) : null,
                        'receiver' => $event->action === 'receipt_followed_up' ? $details['receiver'] : null,
                        'next_check_at' => $event->action === 'receipt_followed_up' ? $details['next_check_at'] : null,
                        'edited_fields' => $event->action === 'donation_edited' ? array_keys($details['changes']) : null,
                        'pickup_reset' => $event->action === 'donation_edited' && $details['pickup_reset'],
                        'pickup' => $event->action === 'pickup_scheduled' ? ($details['plan'] ?? null) : null,
                        'created_at' => Carbon::parse($event->created_at)->toIso8601String(),
                    ];
                });
        }

        return response()->json($this->presentDetails($donation, $organization) + ['events' => $events])
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request): JsonResponse
    {
        $organization = $this->organization($request, ['donor', 'coordinator']);
        $fields = $request->validate(self::DONATION_RULES + [
            'request_id' => ['required', 'uuid'],
            'donor_id' => [Rule::requiredIf($organization->kind === 'coordinator'), 'nullable', 'integer',
                Rule::exists('organizations', 'id')->where('kind', 'donor')->where('network_id', $organization->network_id)],
        ]);

        $definition = $this->donationDefinition($fields);
        $donation = DB::transaction(function () use ($request, $fields, $definition, $organization) {
            $donorId = $organization->kind === 'donor' ? $organization->id : $fields['donor_id'];
            Organization::whereKey($donorId)->lockForUpdate()->firstOrFail();
            $donation = Donation::firstOrCreate([
                'donor_id' => $donorId,
                'request_id' => $fields['request_id'],
            ], [
                'network_id' => $organization->network_id,
            ] + $definition);
            if ($donation->wasRecentlyCreated) {
                $this->record($request, $donation, 'announced', ['quantity' => $donation->offered_quantity]);
            } else {
                abort_unless($this->originalAnnouncement($donation) === $definition, 409, __('relay.donation_conflict'));
            }

            return $donation;
        }, 3);

        return response()->json(['id' => $donation->id], $donation->wasRecentlyCreated ? 201 : 200);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $organization = $this->organization($request, ['donor', 'coordinator']);
        $data = $request->validate(self::DONATION_RULES + ['version' => ['required', 'integer', 'between:0,2147483646']]);
        $definition = $this->donationDefinition($data);

        DB::transaction(function () use ($request, $organization, $id, $data, $definition) {
            $donation = $this->lockDonation($organization, $id);
            abort_if($donation->collected_quantity !== null || $donation->cancelled_at !== null, 409, __('relay.donation_edit_unavailable'));
            $previous = $this->donationDefinition($donation->only(array_keys(self::DONATION_RULES)));
            if ($previous === $definition) {
                return;
            }

            abort_unless($donation->details_version === (int) $data['version'], 409, __('relay.donation_details_changed'));
            $changes = array_diff_assoc($definition, $previous);
            $pickupChanged = isset($changes['pickup_date']) || isset($changes['pickup_address']);
            $pickupReset = $pickupChanged && $donation->scheduled_pickup_date !== null;
            $update = $definition + ['details_version' => $donation->details_version + 1];
            if ($pickupChanged) {
                $update += [
                    'scheduled_pickup_date' => null,
                    'pickup_window_start' => null,
                    'pickup_window_end' => null,
                    'pickup_schedule_version' => $donation->pickup_schedule_version + 1,
                ];
            }

            $donation->update($update);
            $this->record($request, $donation, 'donation_edited', [
                'previous' => $previous, 'changes' => $changes, 'pickup_reset' => $pickupReset,
            ]);
        }, 3);

        return response()->json(['id' => $id]);
    }

    private function donationDefinition(array $fields): array
    {
        $fields['offered_quantity'] = (int) $fields['offered_quantity'];
        $fields['best_before_date'] = $fields['best_before_date'] ?? null;

        return array_replace(
            array_fill_keys(array_keys(self::DONATION_RULES), null),
            Arr::only($fields, array_keys(self::DONATION_RULES)),
        );
    }

    private function originalAnnouncement(Donation $donation): array
    {
        if ($donation->details_version > 0) {
            $firstEdit = DB::table('donation_events')->where('donation_id', $donation->id)
                ->where('action', 'donation_edited')->oldest('id')->value('details');

            $previous = json_decode($firstEdit, true, flags: JSON_THROW_ON_ERROR)['previous'];

            return $this->donationDefinition($previous);
        }

        return $this->donationDefinition($donation->only(array_keys(self::DONATION_RULES)));
    }

    public function schedulePickup(Request $request, int $id): JsonResponse
    {
        $organization = $this->organization($request, ['coordinator']);
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'starts_at' => ['nullable', 'required_with:ends_at', 'date_format:H:i'],
            'ends_at' => ['nullable', 'required_with:starts_at', 'date_format:H:i', 'after:starts_at'],
            'version' => ['required', 'integer', 'between:0,2147483647'],
        ]);

        DB::transaction(function () use ($request, $organization, $id, $data) {
            $donation = $this->lockDonation($organization, $id);
            abort_if($donation->cancelled_at !== null, 409, __('relay.donation_already_cancelled'));
            $previous = $donation->pickupPlan();
            $plan = [
                'date' => $data['date'],
                'starts_at' => $data['starts_at'] ?? null,
                'ends_at' => $data['ends_at'] ?? null,
            ];
            if ($previous['confirmed'] && array_intersect_key($previous, $plan) === $plan) {
                return;
            }
            abort_if($donation->collected_quantity !== null, 409, __('relay.pickup_collected'));
            abort_unless($previous['version'] === (int) $data['version'], 409, __('relay.pickup_changed'));

            $clock = now(config('relay.pickup_timezone'));
            $today = $clock->toDateString();
            if ($plan['date'] < $today) {
                throw ValidationException::withMessages(['date' => __('relay.pickup_past')]);
            }
            if ($plan['date'] === $today && $plan['ends_at'] !== null && $plan['ends_at'] <= $clock->format('H:i')) {
                throw ValidationException::withMessages(['ends_at' => __('relay.pickup_window_passed')]);
            }

            $donation->update([
                'scheduled_pickup_date' => $plan['date'],
                'pickup_window_start' => $plan['starts_at'],
                'pickup_window_end' => $plan['ends_at'],
                'pickup_schedule_version' => $previous['version'] + 1,
            ]);
            $this->record($request, $donation, 'pickup_scheduled', ['previous' => $previous, 'plan' => $plan]);
        }, 3);

        return response()->json(['id' => $id]);
    }

    public function collect(Request $request, int $id): JsonResponse
    {
        $organization = $this->organization($request, ['coordinator']);
        $data = $request->validate([
            'quantity' => ['required', 'integer', 'between:1,1000000'],
            'details_version' => ['required_with:pickup_version', 'integer', 'between:0,2147483647'],
            'pickup_version' => ['required_with:details_version', 'integer', 'between:0,2147483647'],
        ]);
        $quantity = (int) $data['quantity'];

        DB::transaction(function () use ($request, $id, $organization, $quantity, $data) {
            $donation = $this->lockDonation($organization, $id);
            abort_if($donation->cancelled_at !== null, 409, __('relay.donation_already_cancelled'));
            if ($donation->collected_quantity !== null) {
                abort_unless($donation->collected_quantity === $quantity, 409, __('relay.already_collected'));

                return;
            }

            if (isset($data['details_version'])) {
                abort_unless($donation->details_version === (int) $data['details_version']
                    && $donation->pickup_schedule_version === (int) $data['pickup_version'], 409, __('relay.collect_record_changed'));
            }

            $donation->update(['collected_quantity' => $quantity, 'collected_at' => now()]);
            $this->record($request, $donation, 'collected', ['quantity' => $quantity]);
        }, 3);

        return response()->json(['id' => $id]);
    }

    public function cancelDonation(Request $request, int $id): JsonResponse
    {
        $organization = $this->organization($request, ['donor', 'coordinator']);
        $note = $request->validate(['note' => ['required', 'string', 'max:500']])['note'];

        DB::transaction(function () use ($request, $id, $organization, $note) {
            $donation = $this->lockDonation($organization, $id);
            if ($donation->cancelled_at !== null) {
                abort_unless($donation->cancellation_note === $note, 409, __('relay.donation_already_cancelled'));

                return;
            }
            abort_if($donation->collected_quantity !== null, 409, __('relay.donation_cancel_after_collection'));
            $donation->update(['cancelled_at' => now(), 'cancellation_note' => $note]);
            $this->record($request, $donation, 'donation_cancelled', ['note' => $note]);
        }, 3);

        return response()->json(['id' => $id]);
    }

    public function correctCollection(Request $request, int $id): JsonResponse
    {
        $organization = $this->organization($request, ['coordinator']);
        [$quantity, $version, $note] = $this->correction($request, 1);

        DB::transaction(function () use ($request, $id, $organization, $quantity, $version, $note) {
            $donation = $this->lockDonation($organization, $id);
            $previous = $donation->collected_quantity;
            abort_if($previous === null, 409, __('relay.confirm_first'));
            if ($donation->collection_version === $version + 1 && $previous === $quantity && $donation->collection_correction_note === $note) {
                return;
            }
            $this->checkCorrection($donation->collection_version, $version, $previous, $quantity);
            $committed = $donation->allocations()->active()->sum('quantity') + $donation->unallocated_accounted;
            if ($quantity < $committed) {
                throw ValidationException::withMessages(['quantity' => __('relay.collection_committed', ['quantity' => $committed])]);
            }
            $donation->update([
                'collected_quantity' => $quantity,
                'collection_version' => $version + 1,
                'collection_correction_note' => $note,
            ]);
            $this->record($request, $donation, 'collection_corrected', [
                'quantity' => $quantity, 'previous_quantity' => $previous, 'note' => $note,
            ]);
        }, 3);

        return response()->json(['id' => $id]);
    }

    public function accountUnallocated(Request $request, int $id): JsonResponse
    {
        $organization = $this->organization($request, ['coordinator']);
        $data = $request->validate([
            'request_id' => ['required', 'uuid'],
            'quantity' => ['required', 'integer', 'between:1,1000000'],
            'outcome' => ['required', Rule::in(['returned', 'damaged', 'other'])],
            'note' => ['required', 'string', 'max:500'],
        ]);
        $data['quantity'] = (int) $data['quantity'];
        $data['request_id'] = strtolower($data['request_id']);

        DB::transaction(function () use ($request, $id, $organization, $data) {
            $donation = $this->lockDonation($organization, $id);
            abort_if($donation->collected_quantity === null, 409, __('relay.confirm_first'));
            $saved = DB::table('donation_events')->where('donation_id', $id)
                ->where('action', 'unallocated_accounted')->where('details->request_id', $data['request_id'])->value('details');
            if ($saved !== null) {
                $previous = json_decode($saved, true, flags: JSON_THROW_ON_ERROR);
                abort_unless(
                    $previous['quantity'] === $data['quantity'] && $previous['outcome'] === $data['outcome']
                        && $previous['note'] === $data['note'],
                    409,
                    __('relay.unallocated_conflict'),
                );

                return;
            }
            $this->validateAvailableQuantity($donation, $data['quantity']);
            $donation->increment('unallocated_accounted', $data['quantity']);
            $this->record($request, $donation, 'unallocated_accounted', $data);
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
            abort_if($donation->cancelled_at !== null, 409, __('relay.donation_already_cancelled'));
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
            $this->validateAvailableQuantity($donation, (int) $fields['quantity']);

            $allocation = $donation->allocations()->create($fields + ['dispatch_required' => true]);
            $this->record($request, $donation, 'allocated', $fields, $allocation);

            return $allocation;
        }, 3);

        return response()->json(['id' => $allocation->id], $allocation->wasRecentlyCreated ? 201 : 200);
    }

    public function dispatch(Request $request, int $id, int $allocationId): JsonResponse
    {
        $organization = $this->organization($request, ['coordinator']);
        $data = $request->validate([
            'note' => ['nullable', 'string', 'max:500'],
            'receipt_hours' => ['nullable', 'integer', 'between:1,720'],
        ]);
        $note = $data['note'] ?? null;
        $hours = isset($data['receipt_hours']) ? (int) $data['receipt_hours'] : null;

        DB::transaction(function () use ($request, $organization, $id, $allocationId, $note, $hours) {
            $donation = $this->lockDonation($organization, $id);
            $allocation = $donation->allocations()->findOrFail($allocationId);
            if ($allocation->dispatched_at !== null) {
                $expected = $hours === null ? null : $allocation->dispatched_at->copy()->utc()->addHours($hours);
                abort_unless(
                    $allocation->dispatch_note === $note && ($expected === null || $allocation->receiptDeadline()?->equalTo($expected)),
                    409,
                    __('relay.already_dispatched'),
                );

                return;
            }
            abort_unless($allocation->awaitingDispatch(), 409, __('relay.dispatch_unavailable'));

            $departure = now();
            $allocation->update([
                'dispatched_at' => $departure,
                'dispatch_note' => $note,
                'receipt_due_at' => $departure->copy()->utc()->addHours($hours ?? config('relay.receipt_window_hours')),
            ]);
            $this->record($request, $donation, 'dispatched', ['quantity' => $allocation->quantity, 'note' => $note], $allocation);
        }, 3);

        return response()->json(['id' => $allocationId]);
    }

    public function followUpReceipt(Request $request, int $id, int $allocationId): JsonResponse
    {
        $organization = $this->organization($request, ['coordinator']);
        $data = $request->validate([
            'request_id' => ['required', 'uuid'],
            'note' => ['required', 'string', 'max:500'],
            'check_in_hours' => ['nullable', 'integer', 'between:1,168'],
        ]);
        $data['request_id'] = strtolower($data['request_id']);
        $data['check_in_hours'] = isset($data['check_in_hours']) ? (int) $data['check_in_hours'] : null;

        DB::transaction(function () use ($request, $organization, $id, $allocationId, $data) {
            $donation = $this->lockDonation($organization, $id);
            $allocation = $donation->allocations()->findOrFail($allocationId);
            $saved = DB::table('donation_events')->where('allocation_id', $allocationId)
                ->where('action', 'receipt_followed_up')->where('details->request_id', $data['request_id'])->value('details');

            if ($saved !== null) {
                $previous = json_decode($saved, true, flags: JSON_THROW_ON_ERROR);
                abort_unless($previous['note'] === $data['note'] && $previous['check_in_hours'] === $data['check_in_hours'],
                    409, __('relay.follow_up_conflict'));

                return;
            }

            abort_unless($allocation->dispatched_at !== null && $allocation->received_quantity === null
                && $allocation->cancelled_at === null, 409, __('relay.follow_up_unavailable'));

            $this->record($request, $donation, 'receipt_followed_up', $data + [
                'receiver' => $allocation->receiver->name,
                'next_check_at' => $data['check_in_hours'] === null ? null : now('UTC')->addHours($data['check_in_hours'])->toJSON(),
            ], $allocation);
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

            $this->validateReceiptQuantity($donation, $allocation, $quantity);
            $allocation->update(['received_quantity' => $quantity, 'receipt_note' => $note, 'received_at' => now()]);
            $this->record($request, $donation, 'received', ['quantity' => $quantity, 'note' => $note], $allocation);
        }, 3);

        return response()->json(['id' => $allocationId]);
    }

    public function correctReceipt(Request $request, int $id, int $allocationId): JsonResponse
    {
        $organization = $this->organization($request, ['coordinator']);
        [$quantity, $version, $note] = $this->correction($request, 0);

        DB::transaction(function () use ($request, $id, $allocationId, $organization, $quantity, $version, $note) {
            $donation = $this->lockDonation($organization, $id);
            $allocation = $donation->allocations()->active()->findOrFail($allocationId);
            $previous = $allocation->received_quantity;
            if ($allocation->receipt_version === $version + 1 && $previous === $quantity && $allocation->receipt_correction_note === $note) {
                return;
            }
            abort_unless($allocation->canCorrectReceipt(), 409, __('relay.receipt_correction_unavailable'));
            $this->checkCorrection($allocation->receipt_version, $version, $previous, $quantity);
            $this->validateReceiptQuantity($donation, $allocation, $quantity);
            $allocation->update([
                'received_quantity' => $quantity,
                'receipt_version' => $version + 1,
                'receipt_correction_note' => $note,
            ]);
            $this->record($request, $donation, 'receipt_corrected', [
                'quantity' => $quantity, 'previous_quantity' => $previous, 'note' => $note,
            ], $allocation);
        }, 3);

        return response()->json(['id' => $allocationId]);
    }

    public function resolve(Request $request, int $id, int $allocationId): JsonResponse
    {
        $organization = $this->organization($request, ['coordinator']);
        $data = $request->validate([
            'resolution' => ['required', Rule::in(['returned', 'damaged', 'other'])],
            'note' => ['required', 'string', 'max:500'],
            'quantity' => ['required_with:request_id', 'integer', 'between:1,1000000'],
            'request_id' => ['required_with:quantity', 'uuid'],
        ]);

        DB::transaction(function () use ($request, $id, $allocationId, $organization, $data) {
            $donation = $this->lockDonation($organization, $id);
            $allocation = $donation->allocations()->active()->findOrFail($allocationId);
            $requestId = isset($data['request_id']) ? strtolower($data['request_id']) : null;
            if ($requestId !== null) {
                $saved = $allocation->resolutions()->where('request_id', $requestId)->first();
                if ($saved !== null) {
                    abort_unless(
                        $saved->quantity === (int) $data['quantity'] && $saved->outcome === $data['resolution']
                            && $saved->note === $data['note'],
                        409,
                        __('relay.resolution_conflict'),
                    );

                    return;
                }
            }

            if ($allocation->resolved_at !== null) {
                $legacy = $requestId === null
                    ? $allocation->resolutions()->whereNull('request_id')->first()
                    : null;
                abort_unless(
                    $requestId === null && ($legacy?->outcome ?? $allocation->resolution) === $data['resolution']
                        && ($legacy?->note ?? $allocation->resolution_note) === $data['note'],
                    409,
                    __('relay.already_resolved'),
                );

                return;
            }
            $remaining = $allocation->unresolvedQuantity();
            abort_if($remaining === 0, 409, __('relay.no_shortage'));
            $quantity = (int) ($data['quantity'] ?? $remaining);
            if ($quantity > $remaining) {
                throw ValidationException::withMessages(['quantity' => __('relay.resolution_limit', ['remaining' => $remaining])]);
            }

            $entry = $allocation->resolutions()->create([
                'user_id' => $request->user()->id,
                'request_id' => $requestId,
                'quantity' => $quantity,
                'outcome' => $data['resolution'],
                'note' => $data['note'],
            ]);
            $closed = $quantity === $remaining;
            $updates = ['resolved_quantity' => $allocation->resolved_quantity + $quantity];
            if ($closed) {
                $updates['resolved_at'] = $entry->created_at;
                if ($allocation->resolved_quantity === 0) {
                    $updates['resolution'] = $entry->outcome;
                    $updates['resolution_note'] = $entry->note;
                }
            }
            $allocation->update($updates);
            $this->record($request, $donation, $closed ? 'resolved' : 'resolution_recorded', [
                'quantity' => $quantity, 'resolution' => $entry->outcome, 'note' => $entry->note,
            ], $allocation);
        }, 3);

        return response()->json(['id' => $allocationId]);
    }

    private function lockDonation(Organization $organization, int $id): Donation
    {
        return Donation::visibleTo($organization)->lockForUpdate()->findOrFail($id);
    }

    private function correction(Request $request, int $minimum): array
    {
        $data = $request->validate([
            'quantity' => ['required', 'integer', "between:{$minimum},1000000"],
            'version' => ['required', 'integer', 'between:0,2147483646'],
            'note' => ['required', 'string', 'max:500'],
        ]);

        return [(int) $data['quantity'], (int) $data['version'], $data['note']];
    }

    private function checkCorrection(int $currentVersion, int $requestedVersion, int $previous, int $quantity): void
    {
        abort_unless($currentVersion === $requestedVersion, 409, __('relay.quantity_changed'));
        if ($previous === $quantity) {
            throw ValidationException::withMessages(['quantity' => __('relay.quantity_unchanged')]);
        }
    }

    private function validateAvailableQuantity(Donation $donation, int $quantity): void
    {
        $available = $donation->availableForAllocation((int) $donation->allocations()->active()->sum('quantity'));
        if ($quantity > $available) {
            throw ValidationException::withMessages(['quantity' => __('relay.available', [
                'quantity' => $available,
                'unit' => trans_choice('relay.units.'.$donation->unit, $available),
            ])]);
        }
    }

    private function validateReceiptQuantity(Donation $donation, Allocation $allocation, int $quantity): void
    {
        if ($quantity > $allocation->quantity) {
            throw ValidationException::withMessages(['quantity' => __('relay.received_max', [
                'quantity' => $allocation->quantity,
                'unit' => trans_choice('relay.units.'.$donation->unit, $allocation->quantity),
            ])]);
        }
    }

    private function presentDetails(Donation $donation, Organization $organization): array
    {
        $receiver = $organization->kind === 'receiver';
        $result = $donation->summaryFor($organization);
        $allocations = $receiver ? $donation->allocations->where('receiver_id', $organization->id)->whereNull('cancelled_at') : $donation->allocations;
        if (! $receiver) {
            $result['pickup_address'] = $donation->pickup_address;
            $result['requested_pickup_date'] = $donation->pickup_date;
            $result['pickup'] = $donation->pickupPlan();
            $result['cancelled_at'] = $donation->cancelled_at;
            $result['cancellation_note'] = $donation->cancellation_note;
            $result['collection_version'] = $donation->collection_version;
            $result['details_version'] = $donation->details_version;
            if ($organization->kind === 'coordinator') {
                $result['donor_contact'] = $donation->donor->contactDetails();
            }
        }

        if ($organization->kind !== 'donor') {
            $clock = now();
            $result['allocations'] = $allocations->values()->map(fn (Allocation $item) => $item->only([
                'id', 'receiver_id', 'quantity', 'received_quantity', 'receipt_note', 'received_at',
                'resolution', 'resolution_note', 'resolved_at', 'resolved_quantity', 'dispatched_at', 'dispatch_note',
                'cancelled_at', 'cancellation_note', 'receipt_version', 'receipt_correction_note',
            ]) + [
                'receiver' => $item->receiver->name,
                'receiver_contact' => $item->receiver->contactDetails(),
                'awaiting_dispatch' => $item->awaitingDispatch(),
                'can_correct_receipt' => $item->canCorrectReceipt(),
                'unresolved_quantity' => $item->unresolvedQuantity(),
                'resolutions' => $item->resolutions->map(fn (DiscrepancyResolution $entry) => $entry->only([
                    'id', 'quantity', 'outcome', 'note', 'created_at',
                ])),
            ] + $item->receiptSchedule($clock));
        }

        return $result;
    }

    private function pickupQueue(Collection $donations, Carbon $clock): array
    {
        $today = $clock->toDateString();
        $time = $clock->format('H:i');

        return $donations->whereNull('collected_quantity')->whereNull('cancelled_at')->map(function (Donation $donation) use ($today, $time) {
            $pickup = $donation->pickupPlan();
            $phase = match (true) {
                $pickup['date'] < $today => 'overdue',
                $pickup['date'] > $today => 'upcoming',
                $pickup['ends_at'] !== null && $time >= $pickup['ends_at'] => 'overdue',
                default => 'today',
            };

            return $donation->only(['id', 'product', 'unit', 'offered_quantity', 'pickup_address']) + [
                'donor' => $donation->donor->name,
                'donor_contact' => $donation->donor->contactDetails(),
                'pickup' => $pickup,
                'phase' => $phase,
            ];
        })->sortBy(fn ($item) => $item['pickup']['date'].' '.($item['pickup']['starts_at'] ?? '23:59'))->values()->all();
    }

    private function dispatchQueue(Collection $donations, Carbon $clock): array
    {
        $deliveries = $donations->flatMap(fn (Donation $donation) => $donation->allocations
            ->whereNull('received_quantity')->whereNull('cancelled_at')
            ->map(fn (Allocation $item) => [
                'id' => $item->id,
                'donation_id' => $donation->id,
                'product' => $donation->product,
                'receiver' => $item->receiver->name,
                'receiver_contact' => $item->receiver->contactDetails(),
                'quantity' => $item->quantity,
                'unit' => $donation->unit,
                'awaiting_dispatch' => $item->awaitingDispatch(),
                'dispatched_at' => $item->dispatched_at,
            ] + $item->receiptSchedule($clock)))
            ->sortBy(fn ($delivery) => $delivery['receipt_due_at']?->getTimestamp() ?? PHP_INT_MAX)->values();
        $inTransit = $deliveries->whereNotNull('dispatched_at')->pluck('id')->all();
        $latestIds = DB::table('donation_events')->whereIntegerInRaw('allocation_id', $inTransit)
            ->where('action', 'receipt_followed_up')->groupBy('allocation_id')->selectRaw('max(id)');
        $followUps = DB::table('donation_events as events')->join('users', 'users.id', '=', 'events.user_id')
            ->whereIn('events.id', $latestIds)->get(['events.allocation_id', 'events.details', 'events.created_at', 'users.name'])
            ->keyBy('allocation_id');

        return $deliveries->map(function ($delivery) use ($clock, $followUps) {
            $followUp = $followUps->get($delivery['id']);
            if ($followUp === null) {
                return $delivery + ['follow_up' => null];
            }

            $details = json_decode($followUp->details, true, flags: JSON_THROW_ON_ERROR);
            $nextCheck = $details['next_check_at'];

            return $delivery + ['follow_up' => [
                'note' => $details['note'],
                'name' => $followUp->name,
                'created_at' => Carbon::parse($followUp->created_at)->toIso8601String(),
                'next_check_at' => $nextCheck,
                'due' => $nextCheck !== null && Carbon::parse($nextCheck)->lte($clock),
            ]];
        })->all();
    }

    private function discrepancyQueue(Collection $donations): array
    {
        return $donations->flatMap(fn (Donation $donation) => $donation->allocations
            ->filter(fn (Allocation $item) => $item->unresolvedQuantity() > 0)
            ->map(fn (Allocation $item) => [
                'id' => $item->id,
                'donation_id' => $donation->id,
                'product' => $donation->product,
                'receiver' => $item->receiver->name,
                'unit' => $donation->unit,
                'quantity' => $item->quantity,
                'received_quantity' => $item->received_quantity,
                'received_at' => $item->received_at,
                'resolved_quantity' => $item->resolved_quantity,
                'unresolved_quantity' => $item->unresolvedQuantity(),
            ]))->sortBy([['received_at', 'asc'], ['id', 'asc']])->values()->all();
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

}
