<?php

namespace App\Modules\Dashboard;

use App\Models\User;
use App\Modules\Accounts\AccountStatus;
use App\Modules\Inspections\Inspection;
use App\Modules\Inspections\InspectionStatus;
use App\Modules\Procurement\Inquiry;
use App\Modules\Procurement\InquiryStatus;
use App\Modules\Procurement\PurchaseRequest;
use App\Modules\Requests\ItemRequest;
use App\Modules\Requests\RequestStatus;
use App\Modules\Stocks\Item;
use App\Modules\Stocks\StockMovement;
use App\Modules\Turnovers\Turnover;
use App\Modules\Turnovers\TurnoverStatus;
use Illuminate\Http\JsonResponse;

class DashboardController
{
    public function index(): JsonResponse
    {
        return response()->json([
            'counts' => [
                'items' => Item::count(),
                'low_stock' => Item::lowStock()->where('quantity', '>', 0)->count(),
                'out_of_stock' => Item::where('quantity', 0)->count(),
                'pending_requests' => ItemRequest::where('status', RequestStatus::Pending)->count(),
                'to_issue' => ItemRequest::where('status', RequestStatus::Approved)->count(),
                'pending_turnovers' => Turnover::where('status', TurnoverStatus::Pending)->count(),
                'pending_accounts' => User::where('status', AccountStatus::Pending)->count(),
                'open_inspections' => self::openInspections()->count(),
                'pending_inquiries' => Inquiry::where('status', InquiryStatus::Pending)->count(),
                'prs_to_act' => PurchaseRequest::waitingForSupply()->count(),
            ],
            // When the oldest item in each queue started waiting, so the dashboard can show its age.
            'oldest' => [
                'pending_requests' => ItemRequest::where('status', RequestStatus::Pending)->min('created_at'),
                'to_issue' => ItemRequest::where('status', RequestStatus::Approved)->min('decided_at'),
                'pending_turnovers' => Turnover::where('status', TurnoverStatus::Pending)->min('created_at'),
                'pending_accounts' => User::where('status', AccountStatus::Pending)->min('created_at'),
                'open_inspections' => self::openInspections()->min('updated_at'),
                'pending_inquiries' => Inquiry::where('status', InquiryStatus::Pending)->min('created_at'),
                'prs_to_act' => PurchaseRequest::waitingForSupply()->min('updated_at'),
            ],
            'low_stock_items' => Item::lowStock()->orderBy('quantity')->limit(10)
                ->get(['id', 'stock_no', 'name', 'unit', 'quantity', 'reorder_level']),
            'recent_movements' => StockMovement::with(['item:id,name,unit', 'user:id,name'])->latest('id')->limit(10)->get(),
            'weekly' => self::weekly(),
        ]);
    }

    /** Units in and out per day for the last 7 days, oldest first, for the dashboard chart. */
    public static function weekly(): array
    {
        $days = StockMovement::where('created_at', '>=', today()->subDays(6))->get(['quantity', 'created_at'])
            ->groupBy(fn (StockMovement $m) => $m->created_at->toDateString());

        return collect(range(6, 0))->map(function (int $ago) use ($days) {
            $date = today()->subDays($ago)->toDateString();
            $moves = $days->get($date, collect());

            return [
                'date' => $date,
                'in' => (int) $moves->where('quantity', '>', 0)->sum('quantity'),
                'out' => (int) -$moves->where('quantity', '<', 0)->sum('quantity'),
            ];
        })->all();
    }

    /** Requested (needs a date) or scheduled (needs the report). */
    public static function openInspections()
    {
        return Inspection::whereIn('status', [InspectionStatus::Requested, InspectionStatus::Scheduled]);
    }
}
