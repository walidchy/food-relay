<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Allocation extends Model
{
    protected $fillable = [
        'receiver_id', 'request_id', 'quantity', 'received_quantity', 'receipt_note', 'received_at',
        'resolution', 'resolution_note', 'resolved_at', 'resolved_quantity',
        'dispatch_required', 'dispatched_at', 'dispatch_note', 'cancelled_at', 'cancellation_note',
        'receipt_version', 'receipt_correction_note', 'receipt_due_at',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'receiver_id' => 'integer',
            'received_quantity' => 'integer',
            'received_at' => 'datetime',
            'resolved_at' => 'datetime',
            'resolved_quantity' => 'integer',
            'dispatch_required' => 'boolean',
            'dispatched_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'receipt_version' => 'integer',
            'receipt_due_at' => 'datetime',
        ];
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'receiver_id');
    }

    public function resolutions(): HasMany
    {
        return $this->hasMany(DiscrepancyResolution::class)->orderBy('id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('cancelled_at');
    }

    public function scopeAwaitingDeparture(Builder $query): Builder
    {
        return $query->active()->whereNull('received_quantity')->where('dispatch_required', true)->whereNull('dispatched_at');
    }

    public function scopeAwaitingReceipt(Builder $query): Builder
    {
        return $query->active()->whereNull('received_quantity')->where(fn (Builder $delivery) => $delivery
            ->where('dispatch_required', false)->orWhereNotNull('dispatched_at'));
    }

    public function scopeWithUnresolvedQuantity(Builder $query): Builder
    {
        return $query->active()->whereNull('resolved_at')->whereRaw('received_quantity + resolved_quantity < quantity');
    }

    public function awaitingDispatch(): bool
    {
        return $this->dispatch_required && $this->dispatched_at === null
            && $this->cancelled_at === null && $this->received_quantity === null;
    }

    public function receiptDeadline(): ?Carbon
    {
        return $this->receipt_due_at ?? $this->dispatched_at?->copy()->utc()->addHours(config('relay.receipt_window_hours'));
    }

    public function receiptSchedule(Carbon $clock): array
    {
        $due = $this->receiptDeadline();

        return [
            'receipt_due_at' => $due,
            'receipt_overdue' => $due !== null && $due->lte($clock)
                && $this->received_quantity === null && $this->cancelled_at === null,
        ];
    }

    public function unresolvedQuantity(): int
    {
        return $this->received_quantity !== null && $this->resolved_at === null && $this->cancelled_at === null
            ? $this->quantity - $this->received_quantity - $this->resolved_quantity
            : 0;
    }

    public function canCorrectReceipt(): bool
    {
        return $this->received_quantity !== null && $this->cancelled_at === null
            && $this->resolved_quantity === 0 && $this->resolved_at === null;
    }
}
