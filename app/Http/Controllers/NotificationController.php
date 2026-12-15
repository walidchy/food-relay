<?php

namespace App\Http\Controllers;

use App\Models\Donation;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class NotificationController extends Controller
{
    private const PAGE_SIZE = 20;

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'before' => ['nullable', 'integer', 'min:1'],
            'unread' => ['nullable', 'boolean'],
        ]);
        $visible = $this->visible($request);
        $unreadCount = (clone $visible)->whereNull('reads.read_at')->count();
        $latestId = (clone $visible)->max('events.id');
        $rows = $visible
            ->when($filters['before'] ?? null, fn (Builder $query, $before) => $query->where('events.id', '<', $before))
            ->when($request->boolean('unread'), fn (Builder $query) => $query->whereNull('reads.read_at'))
            ->orderByDesc('events.id')->limit(self::PAGE_SIZE + 1)->get([
                'events.id', 'events.donation_id', 'events.action', 'events.details', 'events.created_at',
                'donations.product', 'donations.unit', 'allocations.quantity as allocated_quantity', 'reads.read_at',
            ]);
        $page = $rows->take(self::PAGE_SIZE);

        return response()->json([
            'notifications' => $page->map(fn ($row) => $this->present($row))->values(),
            'unread_count' => $unreadCount,
            'latest_id' => $latestId,
            'next_before' => $rows->count() > self::PAGE_SIZE ? $page->last()->id : null,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function unread(Request $request): JsonResponse
    {
        return response()->json([
            'unread_count' => $this->visible($request)->whereNull('reads.read_at')->count(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function read(Request $request, int $id): JsonResponse
    {
        abort_unless($this->visible($request)->where('events.id', $id)->exists(), 404);
        DB::table('notification_reads')->insertOrIgnore([
            'user_id' => $request->user()->id, 'event_id' => $id, 'read_at' => now(),
        ]);

        return $this->unread($request);
    }

    public function readAll(Request $request): JsonResponse
    {
        $through = $request->validate(['through' => ['required', 'integer', 'min:1']])['through'];
        $missing = $this->visible($request)->whereNull('reads.read_at')->where('events.id', '<=', $through)
            ->selectRaw('?, events.id, ?', [$request->user()->id, now()]);
        DB::table('notification_reads')->insertOrIgnoreUsing(['user_id', 'event_id', 'read_at'], $missing);

        return $this->unread($request);
    }

    private function visible(Request $request): Builder
    {
        $organization = $this->organization($request);
        $memberId = $request->user()->id;
        $events = DB::table('donation_events as events')
            ->join('donations', 'donations.id', '=', 'events.donation_id')
            ->leftJoin('allocations', 'allocations.id', '=', 'events.allocation_id')
            ->leftJoin('notification_reads as reads', function (JoinClause $join) use ($memberId) {
                $join->on('reads.event_id', '=', 'events.id')->where('reads.user_id', '=', $memberId);
            })
            ->where('events.user_id', '<>', $memberId)
            ->whereIn('events.donation_id', Donation::visibleTo($organization)->select('donations.id'));

        return match ($organization->kind) {
            'coordinator' => $events->whereIn('events.action', [
                'announced', 'donation_edited', 'pickup_scheduled', 'donation_cancelled', 'received', 'receipt_corrected',
                'collection_corrected', 'unallocated_accounted', 'resolution_recorded', 'resolved',
            ]),
            'donor' => $events->whereIn('events.action', ['donation_edited', 'pickup_scheduled', 'collected', 'collection_corrected', 'unallocated_accounted', 'donation_cancelled']),
            'receiver' => $events->whereIn('events.action', ['allocated', 'dispatched', 'receipt_corrected', 'resolution_recorded', 'resolved'])
                ->where('allocations.receiver_id', $organization->id)->whereNull('allocations.cancelled_at'),
            default => $events->whereRaw('1 = 0'),
        };
    }

    private function present(object $row): array
    {
        $details = json_decode($row->details, true);
        $quantity = $details['quantity'] ?? null;
        $shortage = $row->action === 'received' && $quantity !== null && $row->allocated_quantity > $quantity
            ? $row->allocated_quantity - $quantity
            : null;
        $plan = $details['plan'] ?? null;

        return [
            'id' => $row->id,
            'donation_id' => $row->donation_id,
            'action' => $shortage !== null ? 'receipt_shortage' : $row->action,
            'product' => $row->product,
            'unit' => $row->unit,
            'quantity' => $quantity,
            'shortage' => $shortage,
            'pickup' => $row->action === 'pickup_scheduled' && is_array($plan)
                ? array_intersect_key($plan, array_flip(['date', 'starts_at', 'ends_at']))
                : null,
            'occurred_at' => Carbon::parse($row->created_at)->toIso8601String(),
            'unread' => $row->read_at === null,
        ];
    }
}
