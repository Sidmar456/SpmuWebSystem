<?php

namespace Tests\Feature;

use App\Modules\Inspections\Inspection;
use App\Modules\Procurement\Inquiry;
use App\Modules\Procurement\PurchaseRequest;
use App\Modules\Requests\ItemRequest;
use App\Modules\Stocks\Item;
use App\Modules\Turnovers\Iirup;
use App\Modules\Turnovers\Turnover;
use Database\Seeders\DemoFlowsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class DemoFlowsSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_data_covers_every_state_and_runs_once(): void
    {
        Notification::fake();
        $this->seed(DemoFlowsSeeder::class);

        $statuses = fn (string $model) => $model::query()->distinct()->orderBy('status')->pluck('status')->map(fn ($s) => $s->value ?? $s)->all();

        $this->assertSame(['approved', 'cancelled', 'issued', 'pending', 'rejected'], $statuses(ItemRequest::class));
        $this->assertSame(['pending', 'received', 'rejected'], $statuses(Turnover::class));
        $this->assertSame(['inspected', 'requested', 'scheduled'], $statuses(Inspection::class));
        $this->assertSame(['disposed', 'submitted'], $statuses(Iirup::class));
        $this->assertSame(['answered', 'pending'], $statuses(Inquiry::class));
        $this->assertSame(['delivered', 'issued', 'returned', 'submitted'], $statuses(PurchaseRequest::class));
        $this->assertNotNull(PurchaseRequest::where('status', 'issued')->value('ics_no'));

        // Ledger rule still holds for every item.
        foreach (Item::all() as $item) {
            $this->assertSame($item->quantity, (int) $item->movements()->sum('quantity'), $item->stock_no);
        }

        $this->seed(DemoFlowsSeeder::class);
        $this->assertSame(1, Item::where('stock_no', 'DM-EQ-001')->count(), 'second run adds nothing');
    }
}
