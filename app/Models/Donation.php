<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Donation extends Model
{
    protected $fillable = [
        'network_id', 'donor_id', 'request_id', 'product', 'unit', 'offered_quantity', 'collected_quantity',
        'pickup_address', 'pickup_date', 'best_before_date', 'collected_at',
        'scheduled_pickup_date', 'pickup_window_start', 'pickup_window_end', 'pickup_schedule_version',
        'cancelled_at', 'cancellation_note',
        'unallocated_accounted', 'collection_version', 'collection_correction_note', 'details_version',
    ];

    protected function casts(): array
    {
        return [
            'donor_id' => 'integer',
            'offered_quantity' => 'integer',
            'collected_quantity' => 'integer',
            'best_before_date' => 'date:Y-m-d',
            'collected_at' => 'datetime',
            'pickup_schedule_version' => 'integer',
            'cancelled_at' => 'datetime',
            'unallocated_accounted' => 'integer',
            'collection_version' => 'integer',
            'details_version' => 'integer',
        ];
    }

    public function donor(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(Allocation::class);
    }

    public function pickupPlan(): array
    {
        return [
            'date' => $this->scheduled_pickup_date ?? $this->pickup_date,
            'starts_at' => $this->pickup_window_start === null ? null : substr($this->pickup_window_start, 0, 5),
            'ends_at' => $this->pickup_window_end === null ? null : substr($this->pickup_window_end, 0, 5),
            'version' => $this->pickup_schedule_version,
            'confirmed' => $this->scheduled_pickup_date !== null,
        ];
    }

    public function scopeVisibleTo(Builder $query, Organization $organization): Builder
    {
        $query->where('network_id', $organization->network_id);

        return match ($organization->kind) {
            'coordinator' => $query,
            'donor' => $query->where('donor_id', $organization->id),
            'receiver' => $query->whereHas('allocations', fn (Builder $allocations) => $allocations->active()->where('receiver_id', $organization->id)),
            default => $query->whereRaw('1 = 0'),
        };
    }

    public function scopeWithOpenWork(Builder $query): Builder
    {
        return $query->whereNull('cancelled_at')->where(fn (Builder $donation) => $donation
            ->whereNull('collected_quantity')
            ->orWhereHas('allocations', fn (Builder $delivery) => $delivery->active()->whereNull('received_quantity'))
            ->orWhereHas('allocations', fn (Builder $delivery) => $delivery->withUnresolvedQuantity()));
    }

    public function summaryFor(Organization $organization): array
    {
        $receiver = $organization->kind === 'receiver';
        $totals = $this->totals($receiver ? $organization->id : null);
        $result = $this->only(['id', 'product', 'unit', 'offered_quantity', 'collected_quantity']) + [
            'pickup_date' => $this->pickupPlan()['date'],
            'donor' => $this->donor->name,
        ];

        if ($receiver) {
            unset($result['offered_quantity'], $result['collected_quantity'], $totals['unassigned']);
        } else {
            $result['unallocated_accounted'] = $this->unallocated_accounted;
        }

        return $result + $totals;
    }

    public function totals(?int $receiverId = null): array
    {
        $allocations = $this->allocations->whereNull('cancelled_at');
        if ($receiverId !== null) {
            $allocations = $allocations->where('receiver_id', $receiverId);
        }

        $assigned = $allocations->sum('quantity');
        $unassigned = $receiverId !== null || $this->collected_quantity === null ? null : $this->availableForAllocation($assigned);
        $received = $allocations->sum('received_quantity');
        $awaitingDispatch = $allocations->filter(fn (Allocation $allocation) => $allocation->awaitingDispatch())->count();
        $pending = $allocations->whereNull('received_quantity')->count() - $awaitingDispatch;
        $shortage = $allocations->sum(fn (Allocation $allocation) => $allocation->unresolvedQuantity());

        $status = match (true) {
            $this->cancelled_at !== null => 'cancelled',
            $this->collected_quantity === null => 'announced',
            $shortage > 0 => 'shortage',
            $unassigned > 0 => 'ready',
            $awaitingDispatch > 0 => 'ready_dispatch',
            $pending > 0 => 'in_transit',
            default => 'closed',
        };

        return compact('assigned', 'unassigned', 'received', 'pending', 'shortage', 'status')
            + ['awaiting_dispatch' => $awaitingDispatch];
    }

    public function availableForAllocation(int $assigned): int
    {
        return $this->collected_quantity - $assigned - $this->unallocated_accounted;
    }
}
