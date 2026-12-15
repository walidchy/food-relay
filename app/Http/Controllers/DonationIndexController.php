<?php

namespace App\Http\Controllers;

use App\Models\Donation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Normalizer;

class DonationIndexController extends Controller
{
    private const PAGE_SIZE = 10;

    public function __invoke(Request $request): JsonResponse
    {
        $organization = $this->organization($request);
        $input = $request->validate([
            'q' => ['nullable', 'string', 'max:160'],
            'status' => ['nullable', 'in:announced,ready,ready_dispatch,in_transit,shortage,closed,cancelled,pending'],
            'page' => ['nullable', 'integer', 'between:1,1000000'],
        ]);
        $page = (int) ($input['page'] ?? 1);
        $term = $this->normalize($input['q'] ?? '');
        $terms = $term === '' ? [] : preg_split('/\s+/u', $term);
        $status = $input['status'] ?? '';
        $visible = Donation::visibleTo($organization)->with(['donor:id,name', 'allocations']);
        $total = (clone $visible)->count();

        if ($terms === [] && $status === '') {
            $matched = $total;
            $page = min($page, max(1, (int) ceil($matched / self::PAGE_SIZE)));
            $items = $visible->latest('id')->forPage($page, self::PAGE_SIZE)->get()
                ->map(fn (Donation $donation) => $donation->summaryFor($organization))->all();
        } else {
            $visible = match ($status) {
                'announced' => $visible->whereNull('cancelled_at')->whereNull('collected_quantity'),
                'cancelled' => $visible->whereNotNull('cancelled_at'),
                'pending' => $visible->whereHas('allocations', fn (Builder $query) => $query->awaitingReceipt()
                    ->when($organization->kind === 'receiver', fn (Builder $delivery) => $delivery->where('receiver_id', $organization->id))),
                '' => $visible,
                default => $visible->whereNull('cancelled_at')->whereNotNull('collected_quantity'),
            };
            $matched = 0;
            $items = [];
            $lastPage = [];
            foreach ($visible->lazyByIdDesc(200) as $donation) {
                $summary = $donation->summaryFor($organization);
                if (! $this->matches($summary, $status, $terms)) {
                    continue;
                }

                $matched++;
                $currentPage = intdiv($matched - 1, self::PAGE_SIZE) + 1;
                if (($matched - 1) % self::PAGE_SIZE === 0) {
                    $lastPage = [];
                }
                $lastPage[] = $summary;
                if ($page === $currentPage) {
                    $items[] = $summary;
                }
            }

            $pages = max(1, (int) ceil($matched / self::PAGE_SIZE));
            if ($page > $pages) {
                $page = $pages;
                $items = $lastPage;
            }
        }

        return response()->json([
            'donations' => $items,
            'total' => $total,
            'matched' => $matched,
            'page' => $page,
            'pages' => max(1, (int) ceil($matched / self::PAGE_SIZE)),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function matches(array $donation, string $status, array $terms): bool
    {
        if ($status !== '' && ($status === 'pending' ? $donation['pending'] === 0 : $donation['status'] !== $status)) {
            return false;
        }

        if ($terms === []) {
            return true;
        }

        $reference = 'FR-'.str_pad((string) $donation['id'], 4, '0', STR_PAD_LEFT);
        $description = $this->normalize(implode(' ', [$donation['product'], $donation['donor'], $donation['id'], $reference]));

        return Str::containsAll($description, $terms);
    }

    private function normalize(string $value): string
    {
        $normalized = Normalizer::normalize(Str::lower(mb_scrub($value, 'UTF-8')), Normalizer::FORM_D);

        return trim(preg_replace('/\p{Diacritic}/u', '', $normalized ?: ''));
    }
}
