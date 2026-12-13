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
        'pickup_address', 'pickup_date', 'collected_at',
    ];

    protected function casts(): array
    {
        return [
            'donor_id' => 'integer',
            'offered_quantity' => 'integer',
            'collected_quantity' => 'integer',
            'collected_at' => 'datetime',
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

    public function scopeVisibleTo(Builder $query, Organization $organization): Builder
    {
        $query->where('network_id', $organization->network_id);

        return match ($organization->kind) {
            'coordinator' => $query,
            'donor' => $query->where('donor_id', $organization->id),
            'receiver' => $query->whereHas('allocations', fn (Builder $allocations) => $allocations->where('receiver_id', $organization->id)),
            default => $query->whereRaw('1 = 0'),
        };
    }

    public function totals(): array
    {
        $assigned = $this->allocations->sum('quantity');
        $unassigned = $this->collected_quantity === null ? null : $this->collected_quantity - $assigned;
        $received = $this->allocations->sum('received_quantity');
        $pending = $this->allocations->whereNull('received_quantity')->count();
        $shortage = $this->allocations
            ->whereNotNull('received_quantity')
            ->whereNull('resolved_at')
            ->sum(fn (Allocation $allocation) => $allocation->quantity - $allocation->received_quantity);

        $status = match (true) {
            $this->collected_quantity === null => 'announced',
            $shortage > 0 => 'shortage',
            $unassigned > 0 => 'ready',
            $pending > 0 => 'in_transit',
            default => 'closed',
        };

        return compact('assigned', 'unassigned', 'received', 'pending', 'shortage', 'status');
    }
}
