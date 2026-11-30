<?php

namespace App\Modules\History;

use App\Modules\Requests\ItemRequest;
use App\Modules\Turnovers\Turnover;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * One timeline of item requests (RIS) and turnovers (PRS).
 * Personnel see their own; admins see everyone's and can filter by person.
 */
class HistoryController
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'user_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $userId = Gate::allows('admin') ? $request->user_id : $request->user()->id;

        $scope = fn ($q) => $q
            ->when($userId, fn ($q, $id) => $q->where('user_id', $id))
            ->when($request->from, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
            ->when($request->to, fn ($q, $d) => $q->whereDate('created_at', '<=', $d));

        // One newest-first page across both tables, then load only that page's records.
        $page = ItemRequest::query()->tap($scope)->selectRaw("'request' as kind, id, created_at")
            ->unionAll(Turnover::query()->tap($scope)->selectRaw("'turnover' as kind, id, created_at"))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(25);

        $kinds = collect($page->items())->groupBy('kind');
        $requests = ItemRequest::with(['user:id,name,office', 'lines.item:id,name,unit'])
            ->findMany($kinds->get('request', collect())->pluck('id'))->keyBy('id');
        $turnovers = Turnover::with(['user:id,name,office', 'line.item:id,name,unit'])
            ->findMany($kinds->get('turnover', collect())->pluck('id'))->keyBy('id');

        return response()->json($page->through(fn ($row) => $row->kind === 'request'
            ? $this->requestEntry($requests[$row->id])
            : $this->turnoverEntry($turnovers[$row->id])));
    }

    private function requestEntry(ItemRequest $r): array
    {
        return [
            'kind' => 'request',
            'id' => $r->id,
            'number' => $r->request_no,
            'status' => $r->status,
            'user' => $r->requester_name ? ['name' => "{$r->requester_name} (walk-in)", 'office' => $r->office] : $r->user,
            'summary' => $r->purpose,
            'items' => $r->lines->map(fn ($l) => [
                'name' => $l->item->name,
                'unit' => $l->item->unit,
                'quantity' => $l->quantity_issued ?: ($l->quantity_approved ?: $l->quantity_requested),
            ]),
            'created_at' => $r->created_at,
            'decided_at' => $r->decided_at,
            'issued_at' => $r->issued_at,
        ];
    }

    private function turnoverEntry(Turnover $t): array
    {
        return [
            'kind' => 'turnover',
            'id' => $t->id,
            'number' => $t->turnover_no,
            'status' => $t->status,
            'user' => $t->user,
            'summary' => $t->reason,
            'items' => [[
                'name' => $t->line->item->name,
                'unit' => $t->line->item->unit,
                'quantity' => $t->quantity,
            ]],
            'created_at' => $t->created_at,
            'decided_at' => $t->decided_at,
            'issued_at' => null,
        ];
    }
}
